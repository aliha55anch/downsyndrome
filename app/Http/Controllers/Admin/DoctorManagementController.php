<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\DoctorVerificationDocument;
use App\Models\User;
use App\Notifications\DoctorVerificationNotification;
use App\Support\SafeMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class DoctorManagementController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $specialty = trim((string) $request->query('specialty', ''));
        $city = trim((string) $request->query('city', ''));
        if (! in_array($status, DoctorProfile::STATUSES, true)) $status = '';

        $profiles = DoctorProfile::query()->with(['user', 'specialties'])
            ->when($request->boolean('deletion'), fn ($query) => $query->whereNotNull('deletion_requested_at'))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->whereHas('user', fn ($users) => $users->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->when($specialty !== '', fn ($query) => $query->where(function ($matches) use ($specialty): void {
                $matches->where('specialty', 'like', "%{$specialty}%")
                    ->orWhereHas('specialties', fn ($selected) => $selected->where('medical_specialties.name', 'like', "%{$specialty}%"));
            }))
            ->when($city !== '', fn ($query) => $query->where('city', 'like', "%{$city}%"))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'under_review' THEN 1 ELSE 2 END")
            ->latest('submitted_at')->paginate(20)->withQueryString();

        $deletionRequests = DoctorProfile::whereNotNull('deletion_requested_at')->count();

        return view('admin.doctors.index', compact('profiles', 'search', 'status', 'specialty', 'city', 'deletionRequests'));
    }

    public function show(DoctorProfile $doctorProfile): View
    {
        return view('admin.doctors.show', [
            'profile' => $doctorProfile->load(['user', 'documents.reviewer', 'reviewer', 'history.actor', 'specialties', 'qualifications', 'consultationOptions', 'availabilityPeriods.breaks', 'unavailablePeriods']),
            'approvalChecklist' => $this->approvalChecklist($doctorProfile),
        ]);
    }

    public function updateStatus(Request $request, DoctorProfile $doctorProfile): RedirectResponse
    {
        abort_if($doctorProfile->user?->closed_at !== null, 409, 'This account has been deleted.');
        $data = $request->validate([
            'status' => ['required', 'in:under_review,approved,rejected,suspended'],
            'reason' => ['nullable', 'string', 'max:2000', 'required_if:status,rejected,suspended'],
            'publish' => ['nullable', 'boolean'],
        ], ['reason.required_if' => 'Write a reason. The doctor sees it and needs it to know what to do next.']);
        $publish = $data['status'] === DoctorProfile::STATUS_APPROVED && $request->boolean('publish');
        $target = $data['status'];
        $wasReinstated = false;
        $profile = DB::transaction(function () use ($request, $doctorProfile, $data, $target, $publish, &$wasReinstated): DoctorProfile {
            $profile = DoctorProfile::whereKey($doctorProfile->id)->lockForUpdate()->firstOrFail();
            $from = $profile->status;

            abort_if($from === DoctorProfile::STATUS_PENDING && ! $profile->isSubmitted(), 409, 'This doctor has not submitted the application for review yet.');
            if ($target === DoctorProfile::STATUS_UNDER_REVIEW) {
                abort_unless(in_array($from, [DoctorProfile::STATUS_PENDING, DoctorProfile::STATUS_UNDER_REVIEW], true), 409, 'Only pending applications can be moved into review.');
                abort_unless($this->hasRequiredCurrentDocuments($profile), 422, 'The application is missing a current license or qualification document.');
            }
            if ($target === DoctorProfile::STATUS_APPROVED) {
                abort_unless(in_array($from, [DoctorProfile::STATUS_PENDING, DoctorProfile::STATUS_UNDER_REVIEW, DoctorProfile::STATUS_REJECTED, DoctorProfile::STATUS_SUSPENDED], true), 409, 'This doctor is already approved.');
                // The document checklist comes first; approving the doctor never approves a document on its own.
                $open = collect($this->approvalChecklist($profile))->where('done', false)->pluck('todo');
                abort_if($open->isNotEmpty(), 422, 'This doctor cannot be approved yet. '.$open->implode(' '));
                $wasReinstated = $from === DoctorProfile::STATUS_SUSPENDED;
            }
            if ($target === DoctorProfile::STATUS_REJECTED) {
                abort_unless(in_array($from, [DoctorProfile::STATUS_PENDING, DoctorProfile::STATUS_UNDER_REVIEW], true), 409, 'Approved doctors must be suspended instead of rejected.');
            }
            if ($target === DoctorProfile::STATUS_SUSPENDED) {
                abort_unless($from === DoctorProfile::STATUS_APPROVED, 409, 'Only approved doctors can be suspended.');
            }

            $profile->status = $target;
            // Only an approved doctor can be listed, and only when the administrator chooses to publish.
            $profile->is_public = $publish;
            $profile->reviewed_by = $request->user()->id;
            $profile->reviewed_at = now();
            $profile->rejection_reason = $target === DoctorProfile::STATUS_REJECTED ? $data['reason'] : null;
            $profile->suspension_reason = $target === DoctorProfile::STATUS_SUSPENDED ? $data['reason'] : null;
            $profile->save();
            $profile->user()->firstOrFail()->forceFill([
                'role' => $target === DoctorProfile::STATUS_APPROVED ? User::ROLE_APPROVED_DOCTOR : User::ROLE_PENDING_DOCTOR,
            ])->save();
            $profile->history()->create([
                'actor_id' => $request->user()->id,
                'event_type' => $target === DoctorProfile::STATUS_APPROVED && $from === DoctorProfile::STATUS_SUSPENDED ? 'doctor_reinstated' : 'status_changed',
                'from_status' => $from,
                'to_status' => $target,
                'reason' => $data['reason'] ?? null,
                'details' => ['is_public' => $profile->is_public],
                'created_at' => now(),
            ]);

            return $profile->load('user');
        });

        $messages = [
            'under_review' => 'Your doctor application is now being reviewed.',
            'approved' => $publish
                ? 'Your doctor verification was approved and your profile is now published. Add your consultation options and times so families can book you.'
                : 'Your doctor verification was approved. Your profile will be visible to families as soon as an administrator publishes it.',
            'rejected' => 'Your doctor application was rejected. Review the reason and replace any documents that need attention.',
            'suspended' => 'Your approved doctor profile has been suspended. Contact the platform administrator for help.',
        ];
        $emailed = SafeMail::send(fn () => $profile->user->notify(new DoctorVerificationNotification(
            $wasReinstated ? 'Doctor access reinstated' : 'Doctor verification: '.ucwords(str_replace('_', ' ', $target)),
            $wasReinstated ? 'Your suspension has been lifted and your verified doctor profile is active again.' : $messages[$target],
            route('doctor.dashboard'),
        )));

        return back()->with('status', match (true) {
            $publish => 'The doctor was approved and the profile is now published.',
            $target === DoctorProfile::STATUS_APPROVED => 'The doctor was approved. The profile is still hidden; publish it when you are ready.',
            default => 'Doctor application status updated to '.str_replace('_', ' ', $target).'.',
        }.($emailed ? '' : ' The notification email could not be sent, but the doctor sees the decision in their portal.'));
    }

    /** The single "Approve documents" button: approves every current file that is still waiting. */
    public function approveDocuments(Request $request, DoctorProfile $doctorProfile): RedirectResponse
    {
        abort_if($doctorProfile->user?->closed_at !== null, 409, 'This account has been deleted.');
        $count = DB::transaction(function () use ($request, $doctorProfile): int {
            $profile = DoctorProfile::whereKey($doctorProfile->id)->lockForUpdate()->firstOrFail();

            return $this->approveCurrentDocuments($request, $profile, 'approve_all_documents');
        });

        return back()->with('status', $count ? $count.' '.($count === 1 ? 'document was' : 'documents were').' approved.' : 'There are no documents waiting for approval.');
    }

    private function approveCurrentDocuments(Request $request, DoctorProfile $profile, string $via): int
    {
        $approved = 0;
        $profile->documents()->where('is_current', true)->where('status', 'pending')->get()->each(function ($document) use ($request, $profile, $via, &$approved): void {
            if (! Storage::disk('local')->exists($document->storage_path)) {
                return;
            }
            $document->update(['status' => 'approved', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'rejection_reason' => null]);
            $profile->history()->create([
                'actor_id' => $request->user()->id, 'event_type' => 'document_approved',
                'from_status' => $profile->status, 'to_status' => $profile->status,
                'details' => ['document_id' => $document->id, 'document_type' => $document->document_type, 'version' => $document->version, 'via' => $via],
                'created_at' => now(),
            ]);
            $approved++;
        });

        return $approved;
    }

    public function reviewDocument(Request $request, DoctorProfile $doctorProfile, DoctorVerificationDocument $document): RedirectResponse
    {
        abort_if($doctorProfile->user?->closed_at !== null, 409, 'This account has been deleted.');
        abort_unless($document->doctor_profile_id === $doctorProfile->id && $document->is_current, 404);
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'reason' => ['nullable', 'string', 'max:2000', 'required_if:status,rejected'],
        ], ['reason.required_if' => 'Write what is wrong with the document, so the doctor knows what to replace.']);

        if ($data['status'] === 'approved') {
            abort_unless(Storage::disk('local')->exists($document->storage_path), 422, 'This document file is missing from private storage.');
        }

        DB::transaction(function () use ($request, $document, $doctorProfile, $data): void {
            $lockedProfile = DoctorProfile::whereKey($doctorProfile->id)->lockForUpdate()->firstOrFail();
            $from = $lockedProfile->status;
            $document->update([
                'status' => $data['status'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $data['status'] === 'rejected' ? $data['reason'] : null,
            ]);
            $lockedProfile->history()->create([
                'actor_id' => $request->user()->id,
                'event_type' => 'document_'.$data['status'],
                'from_status' => $lockedProfile->status,
                'to_status' => $lockedProfile->status,
                'reason' => $data['reason'] ?? null,
                'details' => ['document_id' => $document->id, 'document_type' => $document->document_type, 'version' => $document->version],
                'created_at' => now(),
            ]);

            if ($data['status'] === 'rejected' && $from === DoctorProfile::STATUS_APPROVED) {
                $lockedProfile->update([
                    'status' => DoctorProfile::STATUS_SUSPENDED,
                    'is_public' => false,
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                    'suspension_reason' => $data['reason'],
                ]);
                $lockedProfile->user()->firstOrFail()->forceFill(['role' => User::ROLE_PENDING_DOCTOR])->save();
                $lockedProfile->history()->create([
                    'actor_id' => $request->user()->id,
                    'event_type' => 'doctor_suspended_document_review',
                    'from_status' => $from,
                    'to_status' => DoctorProfile::STATUS_SUSPENDED,
                    'reason' => $data['reason'],
                    'created_at' => now(),
                ]);
            }
        });

        SafeMail::send(fn () => $doctorProfile->refresh()->user->notify(new DoctorVerificationNotification(
            $data['status'] === 'approved' ? 'Document approved' : 'Document replacement required',
            $data['status'] === 'approved' ? 'One of your submitted verification documents has been approved.' : 'One verification document was not accepted. Open your dashboard for the reviewer feedback and upload a replacement.',
            route('doctor.dashboard'),
        )));

        return back()->with('status', $data['status'] === 'approved'
            ? 'The document was approved.'
            : 'The document was rejected and the doctor was asked for a replacement.');
    }

    /**
     * Everything that has to be true before a doctor can be approved, in the order it is checked.
     *
     * @return list<array{label: string, done: bool, todo: string}>
     */
    private function approvalChecklist(DoctorProfile $profile): array
    {
        $current = $profile->documents()->where('is_current', true)->get()->keyBy('document_type');
        $items = [];
        foreach (DoctorProfile::DOCUMENT_LABELS as $type => $label) {
            $document = $current->get($type);
            $required = array_key_exists($type, DoctorProfile::REQUIRED_DOCUMENTS);
            if (! $required && ! $document) continue;
            $available = $document && Storage::disk('local')->exists($document->storage_path);
            $items[] = [
                'label' => $label.' approved',
                // A rejected optional certificate does not hold up the application.
                'done' => $available && ($document->status === 'approved' || (! $required && $document->status === 'rejected')),
                'todo' => match (true) {
                    ! $document => $label.' has not been uploaded.',
                    ! $available => 'The file for '.$label.' is missing from storage; ask for a new upload.',
                    $document->status === 'rejected' => $label.' was rejected; wait for the replacement.',
                    default => $label.' still needs your decision.',
                },
            ];
        }
        $items[] = ['label' => 'Email address verified', 'done' => (bool) $profile->user()->first()?->hasVerifiedEmail(), 'todo' => 'The doctor must verify their email address.'];
        $items[] = ['label' => 'License has not expired', 'done' => ! $profile->license_expires_at?->isPast(), 'todo' => 'The license has expired; the doctor must update it.'];

        return $items;
    }

    private function hasRequiredCurrentDocuments(DoctorProfile $profile): bool
    {
        return $profile->documents()->where('is_current', true)->whereIn('document_type', ['license', 'qualification'])
            ->whereIn('status', ['pending', 'approved'])->distinct()->count('document_type') === 2;
    }
}
