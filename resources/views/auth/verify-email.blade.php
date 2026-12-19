@extends('layouts.auth')

@section('title', 'Verify email')
@section('shell_class', 'auth-shell--simple')

@section('role_label', 'One quick step')
@section('form_heading', 'Verify your email address')
@section('form_subheading', 'Confirm your email so we can keep your Little Steps account secure and send important updates.')

@section('content')
<div class="auth-verify-content">
<div class="auth-verify-icon" aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="m4 7 8 6 8-6"/><path d="m15.5 16.5 1.5 1.5 3-3"/></svg>
</div>

@if($email)
<p class="auth-verify-text">We sent a verification link to <strong>{{ $email }}</strong>. Open the link in that email to activate your account{{ auth()->check() ? '' : ', then sign in' }}.</p>
@else
<p class="auth-verify-text">Enter the email address you registered with and we will send you a new verification link.</p>
@endif

@auth
<form method="POST" action="{{ route('verification.send') }}" class="auth-form">
    @csrf
    <button class="btn btn-blue auth-submit" type="submit">Send verification email again</button>
</form>
@else
<form method="POST" action="{{ route('verification.resend') }}" class="auth-form">
    @csrf
    <div class="auth-field">
        <label for="email">Email address</label>
        <input type="email" id="email" name="email" value="{{ old('email', $email) }}" placeholder="you@example.com" autocomplete="email" required>
    </div>
    <button class="btn btn-blue auth-submit" type="submit">Send a new verification link</button>
</form>
<p class="auth-verify-text">Already verified? <a href="{{ route('login') }}">Family sign in</a> &nbsp;·&nbsp; <a href="{{ route('doctor.login') }}">Doctor sign in</a></p>
@endauth

@auth
<div class="auth-divider"><span>Wrong account?</span></div>

<form method="POST" action="{{ route('logout') }}" class="auth-verify-logout">
    @csrf
    <button class="btn btn-outline auth-submit" type="submit">Log out and use another account</button>
</form>
@endauth

<div class="auth-note">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8h.01"/></svg>
    <span>Didn’t receive the email? Check your spam folder, then request a new link above. Links expire for your security.</span>
</div>
</div>
@endsection
