<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\User;
use App\Notifications\DoctorVerificationNotification;
use App\Services\DoctorApplicationReviewers;
use App\Support\SafeMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Doctor registration workflow:
 *  1. The doctor creates an account and verifies their email address; they cannot sign in before that.
 *  2. They complete their professional profile and upload verification documents in the doctor portal.
 *  3. They submit the application, an administrator reviews it, and only approved doctors are listed publicly.
 *
 * Professional details and documents may optionally be sent with the registration form; when everything
 * required is present the application is submitted for review straight away.
 */
class DoctorRegistrationController extends Controller
{
    public function create(): View { return view('auth.doctor-register'); }

    public function store(Request $request): RedirectResponse
    {
        $file = ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:10240'];
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', 'string', 'min:8'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[+0-9() .-]{7,30}$/'],
            'professional_title' => ['nullable', 'string', 'max:120'],
            'specialty' => ['nullable', 'string', 'max:120'],
            'qualification' => ['nullable', 'string', 'max:180'],
            'institution' => ['nullable', 'string', 'max:180'],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:70'],
            'workplace' => ['nullable', 'string', 'max:180'],
            'city' => ['nullable', 'string', 'max:120'],
            'biography' => ['nullable', 'string', 'max:2000'],
            'license_number' => ['nullable', 'string', 'max:120', 'unique:doctor_profiles,license_number'],
            'issuing_authority' => ['nullable', 'string', 'max:180'],
            'license_expires_at' => ['nullable', 'date', 'after:today'],
            'license_document' => $file,
            'qualification_document' => $file,
        ]);

        $stored = [];
        $submitted = false;
        try {
            $user = DB::transaction(function () use ($request, $validated, &$stored, &$submitted): User {
                $user = User::create([
                    'first_name' => $validated['first_name'],
                    'last_name' => $validated['last_name'],
                    'name' => $validated['first_name'].' '.$validated['last_name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                ]);
                $user->forceFill(['role' => User::ROLE_PENDING_DOCTOR])->save();

                $profile = $user->doctorProfile()->create([
                    ...collect($validated)->only([
                        'phone', 'professional_title', 'specialty', 'qualification', 'institution',
                        'years_experience', 'workplace', 'city', 'biography', 'license_number',
                        'issuing_authority', 'license_expires_at',
                    ])->all(),
                    'status' => DoctorProfile::STATUS_PENDING,
                    'submitted_at' => null,
                ]);

                foreach (['license' => 'license_document', 'qualification' => 'qualification_document'] as $type => $field) {
                    $upload = $request->file($field);
                    if (! $upload) {
                        continue;
                    }
                    $path = $upload->store('doctor-verification/'.$profile->id, 'local');
                    if (! $path) {
                        throw new \RuntimeException('The document could not be stored.');
                    }
                    $stored[] = $path;
                    $profile->documents()->create([
                        'document_type' => $type,
                        'original_name' => basename($upload->getClientOriginalName()),
                        'storage_path' => $path,
                        'mime_type' => $upload->getMimeType(),
                        'size_bytes' => $upload->getSize(),
                        'version' => 1,
                        'status' => 'pending',
                        'is_current' => true,
                    ]);
                }

                $profile->history()->create([
                    'actor_id' => $user->id,
                    'event_type' => 'account_registered',
                    'to_status' => DoctorProfile::STATUS_PENDING,
                    'reason' => 'Doctor account created.',
                    'created_at' => now(),
                ]);

                // Everything required was supplied up front: submit the application for review now.
                if ($profile->missingRequirements() === []) {
                    $profile->forceFill(['submitted_at' => now()])->save();
                    $profile->history()->create([
                        'actor_id' => $user->id,
                        'event_type' => 'application_submitted',
                        'to_status' => DoctorProfile::STATUS_PENDING,
                        'reason' => 'Doctor verification application submitted.',
                        'created_at' => now(),
                    ]);
                    $submitted = true;
                }

                return $user;
            });
        } catch (\Throwable $exception) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        $sent = SafeMail::send(fn () => $user->sendEmailVerificationNotification());
        SafeMail::send(fn () => $user->notify(new DoctorVerificationNotification(
            $submitted ? 'Application submitted' : 'Welcome to Little Steps',
            $submitted
                ? 'Your doctor verification application is pending review. Verify your email address to sign in and follow its status.'
                : 'Verify your email address first, using the separate verification email. Then sign in to complete your professional profile, upload your documents and submit them for review.',
            route('doctor.dashboard'),
        )));
        if ($submitted) {
            app(DoctorApplicationReviewers::class)->notifySubmitted($user->doctorProfile()->firstOrFail());
        }

        $request->session()->put(EmailVerificationController::PENDING_EMAIL, $user->email);

        return $sent
            ? redirect()->route('verification.notice')->with('status', 'Your doctor account was created. Verify your email address, then sign in to continue your application.')
            : redirect()->route('verification.notice')->withErrors(['access' => EmailVerificationController::SEND_FAILED]);
    }
}
