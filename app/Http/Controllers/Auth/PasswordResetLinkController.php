<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SafeMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        SafeMail::send(fn () => Password::sendResetLink($request->only('email')));

        return back()->withInput()->with('status', 'If an account matches that email address, a password reset link has been sent. It can take a minute to arrive; check the spam folder too.');
    }
}
