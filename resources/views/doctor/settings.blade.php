@extends('layouts.doctor')
@section('title', 'Settings')
@section('heading', 'Settings')
@section('doctor-content')
<section class="doctor-panel doctor-settings-panel">
    <div class="panel-heading"><div><h2>Sign-in and security</h2><p class="muted">{{ auth()->user()->email }}</p></div><a class="btn btn-outline btn-small" href="{{ route('password.change') }}">Change password</a></div>
</section>

<section class="doctor-panel doctor-settings-panel danger-zone">
    <h2>Delete account</h2>
    @if($profile->deletion_requested_at)
        <p><strong>Waiting for administrator approval</strong>, requested {{ $profile->deletion_requested_at->format('d M Y') }}. Your profile is hidden from new bookings while the request is open.</p>
        @if($profile->deletion_reason)<p class="muted">Your reason: {{ $profile->deletion_reason }}</p>@endif
        <form method="POST" action="{{ route('doctor.settings.deletion.withdraw') }}">@csrf @method('DELETE')<button class="btn btn-outline" type="submit">Withdraw request</button></form>
    @else
        @if($profile->deletion_response)<p><strong>Your last request was not approved:</strong> {{ $profile->deletion_response }}</p>@endif
        <p>An administrator reviews every request. When approved, your sign-in, contact details, documents and public profile are removed. Appointment, payment and prescription records stay, because patients need them. Upcoming appointments must be finished or cancelled first.</p>
        <form method="POST" action="{{ route('doctor.settings.deletion') }}" class="doctor-settings-form">
            @csrf
            <label for="reason">Reason (optional)</label>
            <textarea id="reason" name="reason" maxlength="2000">{{ old('reason') }}</textarea>
            <label for="password">Current password</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required>
            <button class="btn btn-red" type="submit">Request account deletion</button>
        </form>
    @endif
</section>
@endsection
