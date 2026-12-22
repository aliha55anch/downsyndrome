@extends('layouts.dashboard')

@section('heading', 'Account settings')

@section('dashboard-content')
<section class="dashboard-panel account-settings-panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Security</span><h2>Password</h2><p>Update your password to help keep your account secure.</p></div>
    </div>
    <a class="btn btn-outline" href="{{ route('password.change') }}">Change password</a>
</section>

<section class="dashboard-panel account-settings-panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Email</span><h2>Change email address</h2><p>A confirmation link will be sent to your new address. Your current email stays active until you confirm the change.</p></div>
    </div>
    <form method="POST" action="{{ route('dashboard.settings.email') }}" class="account-email-form">
        @csrf
        <div><label for="new-email">New email address</label><input id="new-email" type="email" name="email" value="{{ old('email') }}" placeholder="name@example.com" autocomplete="email" required></div>
        <div><label for="email-password">Current password</label><input id="email-password" type="password" name="password" autocomplete="current-password" required></div>
        <button class="btn btn-blue" type="submit">Send confirmation</button>
    </form>
</section>

<section class="dashboard-panel danger-zone account-settings-panel">
    <span class="eyebrow">Permanent</span>
    <h2>Delete account</h2>
    <p>This cannot be undone. We will email a confirmation link before deleting your account and its family data.</p>
    <form class="account-delete-form" method="POST" action="{{ route('dashboard.settings.delete') }}">
        @csrf
        <div><label for="delete-account-password">Current password</label><input id="delete-account-password" type="password" name="password" autocomplete="current-password" required></div>
        <button class="btn btn-red" type="submit">Request account deletion</button>
    </form>
</section>
@endsection
