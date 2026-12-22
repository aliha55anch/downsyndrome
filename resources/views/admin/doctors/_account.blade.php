{{-- Account deletion: administrators only. Staff can see that a request exists but cannot act on it. --}}
<section class="doctor-panel doctor-account-panel" id="account">
    <div class="doctor-review-panel-heading"><div><span class="eyebrow">Account</span><h2>Account deletion</h2></div></div>
    @if($profile->deletion_requested_at)
        <p class="doctor-account-alert"><strong>This doctor asked for the account to be deleted</strong> on {{ $profile->deletion_requested_at->format('d M Y') }}.@if($profile->deletion_reason) Reason: {{ $profile->deletion_reason }}@endif</p>
    @endif
    @if(auth()->user()->isAdmin())
        @php($blockers = app(\App\Services\DoctorAccountService::class)->blockers($profile))
        @foreach($blockers as $blocker)<p class="doctor-account-alert">{{ $blocker }}</p>@endforeach
        @if($profile->deletion_requested_at)
            <div class="doctor-account-forms">
                <form method="POST" action="{{ route('admin.doctors.deletion', $profile) }}" onsubmit="return confirm('Delete this doctor account permanently?')">
                    @csrf<input type="hidden" name="decision" value="approve">
                    <label for="approve-password">Your password</label><input id="approve-password" type="password" name="password" autocomplete="current-password" required>
                    <button class="btn btn-red" type="submit" @disabled($blockers !== [])>Approve and delete account</button>
                </form>
                <form method="POST" action="{{ route('admin.doctors.deletion', $profile) }}">
                    @csrf<input type="hidden" name="decision" value="reject">
                    <label for="deletion-response">Why it is not approved</label><textarea id="deletion-response" name="response" maxlength="2000" required></textarea>
                    <button class="btn btn-outline" type="submit">Reject request</button>
                </form>
            </div>
        @else
            <details class="doctor-decision-more">
                <summary>Delete this doctor account</summary>
                <p>Removes sign-in, contact details, documents and the public profile. Appointment, payment and prescription records are kept. This cannot be undone.</p>
                <form method="POST" action="{{ route('admin.doctors.destroy', $profile) }}" class="doctor-account-forms" onsubmit="return confirm('Delete this doctor account permanently?')">
                    @csrf @method('DELETE')
                    <div><label for="delete-password">Your password</label><input id="delete-password" type="password" name="password" autocomplete="current-password" required></div>
                    <button class="btn btn-red" type="submit" @disabled($blockers !== [])>Delete account</button>
                </form>
            </details>
        @endif
    @else
        <p class="muted">Only an administrator can delete doctor accounts.</p>
    @endif
</section>
