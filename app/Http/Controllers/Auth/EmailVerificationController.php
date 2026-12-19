<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\IntendedRedirect;
use App\Support\SafeMail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    /** Session key holding the address of a visitor who just registered or signed in without verifying. */
    public const PENDING_EMAIL = 'verification.pending_email';

    public const SEND_FAILED = 'Your account is saved, but the verification email could not be sent just now. Wait a minute, then request a new link below.';

    /** Open to guests too: people who are not allowed to sign in yet still need a way to get a new link. */
    public function notice(): View|RedirectResponse
    {
        if (! request()->user()) {
            return view('auth.verify-email', ['email' => request()->session()->get(self::PENDING_EMAIL)]);
        }

        if (request()->user()->hasVerifiedEmail()) {
            $user = request()->user();
            $fallback = match (true) {
                $user->isAdmin(), $user->canAccessAdminPortal() => route('admin.dashboard'),
                $user->hasRole(User::ROLE_APPROVED_DOCTOR) => route('doctor.appointments.index'),
                $user->hasRole(User::ROLE_PENDING_DOCTOR) => route('doctor.dashboard'),
                default => '/',
            };
            return $user->isAdmin()
                ? IntendedRedirect::administrator(request(), $fallback)
                : ($user->hasRole(User::ROLE_PARENT)
                    ? IntendedRedirect::parent(request(), $fallback)
                    : redirect()->to($fallback));
        }

        return view('auth.verify-email', ['email' => request()->user()->email]);
    }

    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $user = User::findOrFail($id);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail()) {
            if ($user->markEmailAsVerified()) {
                event(new Verified($user));
            }

            if (Auth::check() && Auth::id() === $user->id) {
                $fallback = match (true) {
                    $user->isAdmin(), $user->canAccessAdminPortal() => route('admin.dashboard'),
                    $user->hasRole(User::ROLE_APPROVED_DOCTOR) => route('doctor.appointments.index'),
                    $user->hasRole(User::ROLE_PENDING_DOCTOR) => route('doctor.dashboard'),
                    default => '/',
                };

                $response = $user->isAdmin()
                    ? IntendedRedirect::administrator($request, $fallback)
                    : ($user->hasRole(User::ROLE_PARENT)
                        ? IntendedRedirect::parent($request, $fallback)
                        : redirect()->to($fallback));

                return $response
                    ->with('status', 'Your email address has been verified.');
            }

            $request->session()->forget(self::PENDING_EMAIL);

            return redirect()->route($this->loginRoute($user))->with('status', 'Your email address has been verified. You can now log in.');
        }

        return redirect()->route($this->loginRoute($user))->with('status', 'Your email address is already verified. You can now log in.');
    }

    public function send(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect('/');
        }

        return SafeMail::send(fn () => $request->user()->sendEmailVerificationNotification())
            ? back()->with('status', 'A new verification link has been sent to your email address.')
            : back()->withErrors(['access' => 'The verification email could not be sent just now. Wait a minute, then try again.']);
    }

    /** Sends a new link to someone who is not signed in. The reply never reveals whether an account exists. */
    public function resend(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $user = User::where('email', $data['email'])->first();
        if ($user && ! $user->hasVerifiedEmail()) {
            SafeMail::send(fn () => $user->sendEmailVerificationNotification());
        }

        return redirect()->route('verification.notice')->withInput()->with('status',
            'If this address belongs to an account that still needs verification, a new link has been sent. It can take a minute to arrive; check the spam folder too.');
    }

    private function loginRoute(User $user): string
    {
        return match (true) {
            $user->hasRole(User::ROLE_PENDING_DOCTOR, User::ROLE_APPROVED_DOCTOR) => 'doctor.login',
            $user->hasRole(User::ROLE_ADMIN, User::ROLE_STAFF) => 'admin.login',
            default => 'login',
        };
    }
}
