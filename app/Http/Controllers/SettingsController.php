<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\ConfirmAccountDeletionNotification;
use App\Notifications\VerifyNewEmailNotification;
use App\Support\SafeMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Request $request): View { return view('dashboard.settings', ['user' => $request->user()]); }

    public function requestEmailChange(Request $request): RedirectResponse
    {
        // The password stops someone at an unattended screen from moving the account to their own address.
        $data = $request->validate(['email' => ['required', 'email', 'max:255', 'unique:users,email'], 'password' => ['required', 'current_password']]);
        $user = $request->user();
        $token = Str::random(64);
        $user->forceFill(['pending_email' => $data['email'], 'email_change_token_hash' => Hash::make($token), 'email_change_token_expires_at' => now()->addHour()])->save();
        $url = URL::temporarySignedRoute('settings.email.verify', now()->addHour(), ['id' => $user->id, 'token' => $token]);
        // The link goes to the new address: it has to prove that the new address belongs to this person.
        if (! SafeMail::send(fn () => Notification::route('mail', $data['email'])->notify(new VerifyNewEmailNotification($url)))) {
            return back()->withInput()->withErrors(['email' => 'The confirmation email could not be sent just now. Your current email is unchanged; try again in a minute.']);
        }
        return back()->with('status', 'A confirmation link was sent to the new email address.');
    }

    public function verifyEmail(Request $request, int $id, string $token): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403);
        $user = User::findOrFail($id);
        abort_unless($user->email_change_token_expires_at?->isFuture() && Hash::check($token, $user->email_change_token_hash ?? ''), 403);
        // The target address may have been registered since the link was issued.
        validator(['email' => $user->pending_email], ['email' => ['required', 'email', 'unique:users,email,'.$user->id]])->validate();
        $user->forceFill(['email' => $user->pending_email, 'pending_email' => null, 'email_change_token_hash' => null, 'email_change_token_expires_at' => null, 'email_verified_at' => now()])->save();
        return redirect()->route('login')->with('status', 'Email updated. Please log in with your new email.');
    }

    public function requestDeletion(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $user = $request->user();
        abort_if($user->hasRole(User::ROLE_PENDING_DOCTOR, User::ROLE_APPROVED_DOCTOR), 403, 'Doctor accounts are deleted only after an administrator approves a request.');
        $token = Str::random(64);
        $user->forceFill(['deletion_token_hash' => Hash::make($token), 'deletion_token_expires_at' => now()->addHour()])->save();
        $url = URL::temporarySignedRoute('settings.delete.confirm', now()->addHour(), ['id' => $user->id, 'token' => $token]);
        if (! SafeMail::send(fn () => $user->notify(new ConfirmAccountDeletionNotification($url)))) {
            return back()->withErrors(['password' => 'The confirmation email could not be sent just now. Your account is unchanged; try again in a minute.']);
        }
        return back()->with('status', 'A deletion confirmation link was sent to your email.');
    }

    public function deletionConfirmation(Request $request, int $id, string $token): View
    {
        abort_unless($request->hasValidSignature(), 403);
        $user = User::findOrFail($id);
        abort_unless($user->deletion_token_expires_at?->isFuture() && Hash::check($token, $user->deletion_token_hash ?? ''), 403);
        return view('auth.confirm-deletion', ['confirmationUrl' => $request->fullUrl()]);
    }

    public function confirmDeletion(Request $request, int $id, string $token): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403);
        $user = User::findOrFail($id);
        abort_unless($user->deletion_token_expires_at?->isFuture() && Hash::check($token, $user->deletion_token_hash ?? ''), 403);
        if ($user->isAdmin() && User::where('role', User::ROLE_ADMIN)->count() <= 1) return redirect('/')->withErrors(['account' => 'The last administrator cannot be deleted.']);
        if ($user->patientAppointments()->exists() || $user->sentAppointmentPayments()->exists()) {
            return redirect('/')->withErrors(['account' => 'This account has appointment or payment history that must be retained. Contact an administrator for account privacy options.']);
        }
        if ($user->hasRole(User::ROLE_PENDING_DOCTOR, User::ROLE_APPROVED_DOCTOR, User::ROLE_CLOSED) || $user->doctorProfile()->exists() || $user->doctorVerificationEvents()->exists() || $user->reviewedDoctorProfiles()->exists() || $user->reviewedDoctorDocuments()->exists()) {
            return redirect('/')->withErrors(['account' => 'Doctor and verification records must be retained. Contact an administrator.']);
        }
        if (Auth::id() === $user->id) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        $user->delete();
        return redirect()->route('login')->with('status', 'Your account was permanently deleted.');
    }
}
