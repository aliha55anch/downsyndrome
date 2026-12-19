@extends('layouts.admin')

@section('title', 'Send notification')

@section('content')
<div class="page-title admin-dashboard-heading admin-notification-heading">
    <div>
        <span class="eyebrow">In-app delivery</span>
        <h1>Send a notification</h1>
        <p>Send a message to patients, approved doctors, or selected accounts. Notifications appear in the recipient's notification bell; no email is sent.</p>
    </div>
</div>

<form method="POST" action="{{ route('admin.notifications.store') }}" data-autosave class="admin-panel notification-composer" id="admin-notification-form">
    @csrf
    <input type="hidden" name="send_key" value="{{ $sendKey }}">

    <fieldset class="notification-audience">
        <legend><span class="eyebrow">1</span> Choose recipients</legend>
        <div class="notification-audience-fields">
            <div>
                <label for="audience">Audience</label>
                <select id="audience" name="audience" required>
                    <option value="patients" @selected(old('audience') === 'patients')>Patients</option>
                    <option value="doctors" @selected(old('audience') === 'doctors')>Approved doctors</option>
                    <option value="all" @selected(old('audience') === 'all')>Patients and approved doctors</option>
                </select>
            </div>
            <div>
                <label for="internal_url">Optional internal destination</label>
                <input id="internal_url" name="internal_url" value="{{ old('internal_url') }}" placeholder="/appointments" inputmode="url">
                <small>Use a site path beginning with /. External links are not accepted.</small>
            </div>
        </div>

        <div class="notification-recipient-heading">
            <div><label for="recipient-search">Specific recipients <span class="hint">Optional</span></label><p>Leave all unchecked to send to the entire audience.</p></div>
            <input id="recipient-search" type="search" placeholder="Search by name or email" aria-label="Filter recipients by name or email">
        </div>
        <div class="recipient-picker" aria-label="Recipient list">
            @foreach($recipients as $recipient)
                <label class="recipient-option" data-role="{{ $recipient->role }}">
                    <input type="checkbox" name="user_ids[]" value="{{ $recipient->id }}" @checked(in_array($recipient->id, old('user_ids', [])))>
                    <span>{{ $recipient->name }} <small>{{ $recipient->email }} <span aria-hidden="true">·</span> {{ $recipient->role === 'parent' ? 'Patient' : 'Doctor' }}</small></span>
                </label>
            @endforeach
        </div>
        <small class="notification-recipient-note">The list shows up to 250 eligible accounts.</small>
    </fieldset>

    <fieldset class="notification-message-fields">
        <legend><span class="eyebrow">2</span> Write your message</legend>
        <div>
            <label for="title">Title</label>
            <input id="title" name="title" maxlength="160" value="{{ old('title') }}" required>
        </div>
        <div>
            <label for="message">Message</label>
            <textarea id="message" name="message" rows="5" maxlength="3000" required>{{ old('message') }}</textarea>
        </div>
        <div class="notification-preview" aria-live="polite">
            <span class="eyebrow">Preview</span>
            <h2 data-preview-title>{{ old('title') ?: 'Notification title' }}</h2>
            <p data-preview-message>{{ old('message') ?: 'Your message will appear here.' }}</p>
        </div>
    </fieldset>

    <div class="notification-submit-row">
        <p>This send will be recorded for audit.</p>
        <button class="btn btn-blue" type="submit">Review notification</button>
    </div>
    <section class="notification-send-confirmation" id="send-confirmation" aria-labelledby="send-confirmation-title" tabindex="-1" hidden>
        <h2 id="send-confirmation-title">Confirm notification</h2>
        <p data-confirmation-summary></p>
        <div class="btn-row"><button class="btn btn-blue" type="submit" id="confirm-send">Send notification now</button><button class="btn btn-outline" type="button" id="edit-notification">Back to edit</button></div>
    </section>
</form>

<script>
(() => {
    const form = document.getElementById('admin-notification-form');
    const audience = document.getElementById('audience');
    const search = document.getElementById('recipient-search');
    const filterRecipients = () => document.querySelectorAll('.recipient-option').forEach((row) => {
        const role = row.dataset.role;
        const roleMatches = audience.value === 'all' || (audience.value === 'patients' && role === 'parent') || (audience.value === 'doctors' && role === 'approved_doctor');
        row.hidden = !(roleMatches && row.textContent.toLowerCase().includes(search.value.toLowerCase()));
    });
    audience.addEventListener('change', filterRecipients);
    search.addEventListener('input', filterRecipients);
    filterRecipients();

    document.getElementById('title').addEventListener('input', (event) => {
        document.querySelector('[data-preview-title]').textContent = event.target.value || 'Notification title';
    });
    document.getElementById('message').addEventListener('input', (event) => {
        document.querySelector('[data-preview-message]').textContent = event.target.value || 'Your message will appear here.';
    });

    const confirmation = document.getElementById('send-confirmation');
    form.addEventListener('submit', (event) => {
        if (form.dataset.confirmed === 'yes') return;
        event.preventDefault();
        const checked = [...form.querySelectorAll('input[name="user_ids[]"]:checked')];
        const audienceLabel = audience.options[audience.selectedIndex].text;
        const choice = checked.length
            ? `${checked.length} selected account(s): ${checked.map((input) => input.parentElement.textContent.trim()).join('; ')}`
            : `all eligible ${audienceLabel.toLowerCase()}`;
        confirmation.querySelector('[data-confirmation-summary]').textContent = `Send “${document.getElementById('title').value}” to ${choice}? This creates in-app notifications only.`;
        confirmation.hidden = false;
        confirmation.focus();
        document.getElementById('confirm-send').focus();
    });
    document.getElementById('confirm-send').addEventListener('click', () => { form.dataset.confirmed = 'yes'; });
    document.getElementById('edit-notification').addEventListener('click', () => {
        confirmation.hidden = true;
        form.dataset.confirmed = '';
        document.getElementById('title').focus();
    });
})();
</script>
@endsection
