<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\DoctorVerificationDocument;
use App\Models\User;
use App\Notifications\DoctorVerificationNotification;
use App\Services\DoctorApplicationReviewers;
use App\Support\SafeMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    /** Saves the files chosen in the document list without submitting the application. */
    public function store(Request $request): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        [$saved, $errors] = $this->saveDocuments($request, $profile);
        if ($saved === [] && $errors === []) {
            $errors = ['documents' => 'Choose at least one file from the document list first.'];
        }

        $response = redirect()->to(route('doctor.dashboard').'#documents');
        if ($errors !== []) $response->withErrors($errors);

        return $saved === [] ? $response : $response->with('status', implode(' and ', $saved).' uploaded securely. '
            .($profile->fresh()->verificationState() === 'not_submitted' ? 'Your files are saved; submit the application when everything is ready.' : 'The current status is shown below.'));
    }

    /**
     * Validates and stores every chosen file on its own, so one wrong file never discards the others.
     *
     * @return array{0: list<string>, 1: array<string, string>} labels saved, and errors keyed by field
     */
    private function saveDocuments(Request $request, DoctorProfile $profile): array
    {
        $files = (array) $request->file('documents', []);
        // Single upload with a separate type field.
        if ($request->hasFile('document') || $request->has('document_type')) {
            $request->validate(['document_type' => ['required', 'in:'.implode(',', array_keys(DoctorProfile::DOCUMENT_LABELS))], 'document' => ['required', 'file']]);
            $files = [$request->input('document_type') => $request->file('document')];
        }

        $saved = $errors = [];
        foreach (DoctorProfile::DOCUMENT_LABELS as $type => $label) {
            if (! isset($files[$type])) continue;
            $validator = Validator::make(['file' => $files[$type]], [
                'file' => ['file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:10240'],
            ], [
                'file.max' => $label.': the file is larger than 10 MB. Choose a smaller one.',
                'file.uploaded' => $label.': the upload did not complete. The file may be too large; try again.',
                '*' => $label.': use a PDF, JPG or PNG file.',
            ]);
            if ($validator->fails()) {
                $errors['documents.'.$type] = $validator->errors()->first();
                continue;
            }
            $this->storeDocument($request, $profile, $type, $files[$type]);
            $saved[] = $label;
        }

        // A file added after the application was submitted needs the reviewers' attention again.
        if ($saved !== [] && $profile->refresh()->isSubmitted() && $profile->status === DoctorProfile::STATUS_PENDING) {
            app(DoctorApplicationReviewers::class)->notifySubmitted($profile);
        }

        return [$saved, $errors];
    }

    private function storeDocument(Request $request, DoctorProfile $profile, string $type, UploadedFile $file): void
    {
        $path = $file->store('doctor-verification/'.$profile->id, 'local');
        abort_if(! $path, 500, 'The document could not be stored.');

        try {
            DB::transaction(function () use ($type, $file, $profile, $path, $request): void {
                $profile = DoctorProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
                $previous = $profile->documents()->where('document_type', $type)->where('is_current', true)->lockForUpdate()->get();
                $version = ((int) $profile->documents()->where('document_type', $type)->max('version')) + 1;
                foreach ($previous as $document) {
                    $document->update(['is_current' => false, 'status' => 'replaced']);
                }
                $profile->documents()->create([
                    'document_type' => $type,
                    'original_name' => basename($file->getClientOriginalName()),
                    'storage_path' => $path,
                    'mime_type' => $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                    'version' => $version,
                    'status' => 'pending',
                    'is_current' => true,
                ]);
                $from = $profile->status;
                if ($profile->status === DoctorProfile::STATUS_APPROVED || $profile->status === DoctorProfile::STATUS_UNDER_REVIEW) {
                    $profile->update([
                        'status' => DoctorProfile::STATUS_PENDING,
                        'is_public' => false,
                        'reviewed_by' => null,
                        'reviewed_at' => null,
                        'rejection_reason' => null,
                    ]);
                    $request->user()->forceFill(['role' => User::ROLE_PENDING_DOCTOR])->save();
                }
                $profile->history()->create([
                    'actor_id' => $request->user()->id,
                    'event_type' => $previous->isEmpty() ? 'document_uploaded' : 'document_replaced',
                    'from_status' => $from,
                    'to_status' => $profile->fresh()->status,
                    'reason' => 'A verification document was uploaded or replaced.',
                    'details' => ['document_type' => $type, 'version' => $version],
                    'created_at' => now(),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }
    public function download(Request $request, DoctorVerificationDocument $document): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('doctors') || $document->doctorProfile()->where('user_id', $user->id)->exists(), 404);
        abort_unless(Storage::disk('local')->exists($document->storage_path), 404);

        return Storage::disk('local')->download($document->storage_path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Submit the application for administrator review: the first submission of a new account,
     * or a resubmission after the administrator rejected it.
     */
    public function resubmit(Request $request): RedirectResponse
    {
        $profile = $request->user()->doctorProfile()->firstOrFail();
        $isFirstSubmission = $profile->status === DoctorProfile::STATUS_PENDING && ! $profile->isSubmitted();
        abort_unless($isFirstSubmission || $profile->status === DoctorProfile::STATUS_REJECTED, 409, 'This application is already with the review team. Its status is shown on this page.');

        // This last step carries the chosen files with it. Valid files are kept even when something else is still missing.
        [$saved, $errors] = $this->saveDocuments($request, $profile);
        $missing = $profile->fresh()->missingRequirements();
        if ($missing !== [] || $errors !== []) {
            if ($missing !== []) {
                $errors = ['documents' => 'Not submitted yet. Still needed: '.implode(', ', $missing).'.'] + $errors;
            }
            $response = redirect()->to(route('doctor.dashboard').'#documents')->withErrors($errors);

            return $saved === [] ? $response : $response->with('status', implode(' and ', $saved).' uploaded and saved.');
        }

        DB::transaction(function () use ($profile, $request, $isFirstSubmission): void {
            $from = $profile->status;
            $profile->update(['status' => DoctorProfile::STATUS_PENDING, 'submitted_at' => now(), 'reviewed_at' => null, 'reviewed_by' => null, 'rejection_reason' => null]);
            $request->user()->forceFill(['role' => User::ROLE_PENDING_DOCTOR])->save();
            $profile->history()->create([
                'actor_id' => $request->user()->id,
                'event_type' => $isFirstSubmission ? 'application_submitted' : 'application_resubmitted',
                'from_status' => $from,
                'to_status' => DoctorProfile::STATUS_PENDING,
                'reason' => $isFirstSubmission
                    ? 'Doctor verification application submitted.'
                    : 'Doctor resubmitted the application after updating requirements.',
                'created_at' => now(),
            ]);
        });

        SafeMail::send(fn () => $request->user()->notify(new DoctorVerificationNotification(
            $isFirstSubmission ? 'Application submitted' : 'Application resubmitted',
            'Your application is pending review. We will notify you when an administrator has reviewed it.',
            route('doctor.dashboard'),
        )));
        app(DoctorApplicationReviewers::class)->notifySubmitted($profile);

        return redirect()->route('doctor.dashboard')->with('status', $isFirstSubmission
            ? 'Your application was submitted for review. Its status is shown on this page.'
            : 'Your updated application was resubmitted for review.');
    }
}
