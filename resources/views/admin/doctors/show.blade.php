@extends('layouts.admin')

@section('title', 'Review doctor application')

@section('content')
<div class="page-title admin-dashboard-heading doctor-review-heading">
    <div>
        <a class="doctor-review-back-link" href="{{ route('admin.doctors.index') }}"><span aria-hidden="true">←</span> Doctor Management</a>
        <span class="eyebrow">Professional application review</span>
        <h1>{{ $profile->user->name }}</h1>
        <p>{{ $profile->user->email }} <span aria-hidden="true">·</span> Submitted {{ $profile->submitted_at?->format('M j, Y') }}</p>
    </div>
    <div class="doctor-review-heading-status"><span class="doctor-status status-{{ $profile->verificationState() }}">{{ $profile->verificationLabel() }}</span><span class="doctor-visibility-status {{ $profile->is_public ? 'is-public' : 'is-hidden' }}">{{ $profile->is_public ? 'Public profile' : 'Hidden profile' }}</span></div>
</div>

@php
    $state = $profile->verificationState();
    $currentDocuments = $profile->documents->where('is_current', true)->keyBy('document_type');
    $oldDocuments = $profile->documents->where('is_current', false)->sortByDesc('created_at');
    $openItems = collect($approvalChecklist)->where('done', false);
    $documentsDone = $openItems->filter(fn ($item) => str_ends_with($item['label'], ' approved'))->isEmpty();
    $isApproved = $profile->status === 'approved' && $profile->user->role === 'approved_doctor';
    $canDecide = $state !== 'not_submitted' && ! $isApproved;
    $waitingDocuments = $currentDocuments->where('status', 'pending')->count();
@endphp
<ol class="application-steps" aria-label="Review steps">
    <li class="{{ $state === 'not_submitted' ? 'is-todo' : 'is-done' }}"><span aria-hidden="true">{{ $state === 'not_submitted' ? '1' : '✓' }}</span><div><strong>Details</strong><small>{{ $state === 'not_submitted' ? 'Not submitted yet' : 'Submitted' }}</small></div></li>
    <li class="{{ $documentsDone ? 'is-done' : ($canDecide ? 'is-current' : 'is-todo') }}"><span aria-hidden="true">{{ $documentsDone ? '✓' : '2' }}</span><div><strong>Document checklist</strong><small>{{ $documentsDone ? 'Completed' : ($waitingDocuments ? $waitingDocuments.' waiting for you' : 'Waiting for the doctor') }}</small></div></li>
    <li class="{{ $isApproved ? 'is-done' : ($canDecide && $documentsDone ? 'is-current' : 'is-todo') }}"><span aria-hidden="true">{{ $isApproved ? '✓' : '3' }}</span><div><strong>Approve</strong><small>{{ $isApproved ? 'Approved' : 'After the checklist' }}</small></div></li>
    <li class="{{ $profile->isPubliclyBookable() ? 'is-done' : ($isApproved ? 'is-current' : 'is-todo') }}"><span aria-hidden="true">{{ $profile->isPubliclyBookable() ? '✓' : '4' }}</span><div><strong>Publish</strong><small>{{ $profile->isPubliclyBookable() ? 'Visible to families' : 'Final step' }}</small></div></li>
</ol>

<div class="doctor-admin-review-grid doctor-review-primary-grid">
    <section class="doctor-panel doctor-review-profile-panel">
        <div class="doctor-review-panel-heading"><div><span class="eyebrow">Step 1</span><h2>Check the details</h2></div></div>
        <dl class="doctor-detail-grid">
            <div><dt>Phone</dt><dd>{{ $profile->phone ?: 'Not provided' }}</dd></div>
            <div><dt>Title / specialty</dt><dd>{{ $profile->professional_title }} · {{ $profile->specialty }}</dd></div>
            <div><dt>Selected specialties</dt><dd>{{ $profile->specialties->pluck('name')->join(', ') ?: 'None selected' }}</dd></div>
            <div><dt>Qualification</dt><dd>{{ $profile->qualification }}</dd></div>
            <div><dt>Institution</dt><dd>{{ $profile->institution }}</dd></div>
            <div><dt>Experience</dt><dd>{{ $profile->years_experience }} years</dd></div>
            <div><dt>Consultation fee</dt><dd>@if($profile->consultation_fee !== null){{ config('app.currency', 'PKR') }} {{ number_format((float)$profile->consultation_fee, 2) }}@else Not set @endif</dd></div>
            <div><dt>Workplace</dt><dd>{{ $profile->workplace ?: 'Not provided' }}</dd></div>
            <div><dt>City</dt><dd>{{ $profile->city }}</dd></div>
            <div><dt>License</dt><dd>{{ $profile->license_number }} · {{ $profile->issuing_authority }}</dd></div>
            <div><dt>License expiry</dt><dd>{{ $profile->license_expires_at?->format('M j, Y') ?? 'Not provided' }}</dd></div>
            <div><dt>Email verification</dt><dd><span class="doctor-email-verification {{ $profile->user->hasVerifiedEmail() ? 'is-verified' : 'is-unverified' }}">{{ $profile->user->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</span></dd></div>
        </dl>
        @if($profile->qualifications->isNotEmpty())
            <div class="doctor-review-subsection"><h3>Profile qualifications</h3><ul>@foreach($profile->qualifications as $qualification)<li>{{ $qualification->degree }} — {{ $qualification->institution }}@if($qualification->completion_year), {{ $qualification->completion_year }}@endif</li>@endforeach</ul></div>
        @endif
        @if($profile->biography)
            <div class="doctor-review-subsection"><h3>Introduction</h3><p>{{ $profile->biography }}</p></div>
        @endif
    </section>

    <section class="doctor-panel doctor-review-documents-panel" id="document-checklist">
        <div class="doctor-review-panel-heading"><div><span class="eyebrow">Step 2</span><h2>Document checklist</h2><p>Open each file, then approve it or ask for a replacement.</p></div></div>
        <ul class="document-list">
            @foreach(\App\Models\DoctorProfile::DOCUMENT_LABELS as $type => $label)
                @php
                    $document = $currentDocuments->get($type);
                    $required = array_key_exists($type, \App\Models\DoctorProfile::REQUIRED_DOCUMENTS);
                @endphp
                <li class="document-item {{ $document ? 'is-'.$document->status : '' }}">
                    <div class="document-item__info">
                        <strong>{{ $label }}</strong> <span class="document-tag {{ $required ? 'is-required' : '' }}">{{ $required ? 'Required' : 'Optional' }}</span>
                        @if($document)
                            <p>{{ $document->original_name }} · {{ max(1, (int) round($document->size_bytes / 1024)) }} KB · {{ $document->created_at->format('M j, Y') }}@if($document->version > 1) · version {{ $document->version }}@endif</p>
                            @if($document->rejection_reason)<p class="field-error">Asked for a replacement: {{ $document->rejection_reason }}</p>@endif
                        @else
                            <p>The doctor has not uploaded this document.</p>
                        @endif
                    </div>
                    <span class="doctor-status status-{{ $document->status ?? 'missing' }}">{{ $document ? ucfirst($document->status) : ($required ? 'Missing' : 'Not added') }}</span>
                    @if($document)
                        <div class="document-item__actions">
                            <a class="btn btn-outline btn-small" href="{{ route('doctor.documents.download', $document) }}">Download</a>
                            @if($state !== 'not_submitted' && $document->status !== 'approved')
                                <form method="POST" action="{{ route('admin.doctors.documents.review', [$profile, $document]) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="approved"><button class="btn btn-blue btn-small" type="submit">Approve</button></form>
                            @endif
                            @if($state !== 'not_submitted' && $document->status !== 'rejected')
                                <details class="document-reject" @if(old('review_document') == $document->id) open @endif>
                                    <summary>Ask for a replacement</summary>
                                    <form method="POST" action="{{ route('admin.doctors.documents.review', [$profile, $document]) }}" @if($isApproved) onsubmit="return confirm('This doctor is approved. Rejecting the document suspends the doctor and hides the profile. Continue?')" @endif>@csrf @method('PATCH')<input type="hidden" name="status" value="rejected"><input type="hidden" name="review_document" value="{{ $document->id }}">
                                        <label for="reject-{{ $document->id }}">What is wrong with this document?</label>
                                        <textarea id="reject-{{ $document->id }}" name="reason" rows="3" maxlength="2000" required>{{ old('review_document') == $document->id ? old('reason') : '' }}</textarea>
                                        <button class="btn btn-outline btn-small" type="submit">Send to doctor</button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        @if($waitingDocuments > 1 && $state !== 'not_submitted')
            <form method="POST" action="{{ route('admin.doctors.documents.approve-all', $profile) }}" class="doctor-approve-documents">@csrf @method('PATCH')
                <button class="btn btn-outline" type="submit" onclick="return confirm('Approve all {{ $waitingDocuments }} waiting documents?')">Approve all waiting documents</button>
                <span class="hint">{{ $waitingDocuments }} waiting for your decision.</span>
            </form>
        @endif
        @if($oldDocuments->isNotEmpty())
            <details class="doctor-decision-more">
                <summary>Earlier versions ({{ $oldDocuments->count() }})</summary>
                <ul class="document-history">@foreach($oldDocuments as $document)<li>{{ \App\Models\DoctorProfile::DOCUMENT_LABELS[$document->document_type] ?? ucfirst($document->document_type) }}, version {{ $document->version }} · {{ $document->created_at->format('M j, Y') }} · <a href="{{ route('doctor.documents.download', $document) }}">Download</a></li>@endforeach</ul>
            </details>
        @endif
    </section>
</div>
<section class="doctor-panel doctor-review-actions doctor-admin-decision-panel" id="application-decision">
    <div class="doctor-review-panel-heading"><div><span class="eyebrow">{{ $isApproved ? 'Step 4' : 'Steps 3 and 4' }}</span><h2>{{ $isApproved ? 'Publish the profile' : 'Approve and publish' }}</h2><p>Every decision is recorded with the administrator and time.</p></div><span class="doctor-visibility-status {{ $profile->is_public ? 'is-public' : 'is-hidden' }}">{{ $profile->is_public ? 'Published' : 'Hidden' }}</span></div>
    @if($state === 'not_submitted')
        <p class="doctor-admin-not-submitted">This doctor has registered but has not submitted the application yet. Decisions become available after they submit their profile and documents.</p>
    @elseif($isApproved)
        <p>{{ $profile->is_public ? 'Families can find this doctor and book the times the doctor publishes.' : 'The doctor is approved. Publish the profile to make it visible to families.' }}</p>
        <div class="doctor-decision-bar">
            <form method="POST" action="{{ route('admin.doctors.visibility', $profile) }}">@csrf @method('PATCH')<input type="hidden" name="is_public" value="{{ $profile->is_public ? 0 : 1 }}"><button class="btn {{ $profile->is_public ? 'btn-outline' : 'btn-blue' }}" type="submit">{{ $profile->is_public ? 'Hide public profile' : 'Publish profile' }}</button></form>
            @if($profile->is_public)<a class="btn btn-outline" href="{{ route('doctors.show', $profile) }}" target="_blank" rel="noopener">Open public profile</a>@endif
        </div>
        <details class="doctor-decision-more">
            <summary>Suspend verified access</summary>
            <form method="POST" action="{{ route('admin.doctors.status', $profile) }}" onsubmit="return confirm('Suspend verified doctor access?')">@csrf @method('PATCH')<input type="hidden" name="status" value="suspended">
                <label for="suspension-reason">Reason for suspension</label>
                <textarea id="suspension-reason" name="reason" required maxlength="2000">{{ old('status') === 'suspended' ? old('reason') : '' }}</textarea>
                <button class="btn btn-outline" type="submit">Suspend doctor</button>
            </form>
        </details>
    @else
        <ul class="doctor-checklist" aria-label="Approval requirements">
            @foreach($approvalChecklist as $item)
                <li class="{{ $item['done'] ? 'is-ok' : 'is-missing' }}"><span aria-hidden="true">{{ $item['done'] ? '✓' : '✕' }}</span> <div>{{ $item['label'] }}@unless($item['done'])<small>{{ $item['todo'] }}</small>@endunless</div></li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('admin.doctors.status', $profile) }}" class="doctor-decision-bar"
            @if($openItems->isNotEmpty()) data-blocked-title="Finish the checklist first" data-blocked-text="The doctor can be approved and published when every item is complete." data-blocked-items='@json($openItems->pluck('todo')->values())' data-blocked-href="#document-checklist" data-blocked-action="Go to the checklist" @endif>@csrf @method('PATCH')<input type="hidden" name="status" value="approved">
            <button class="btn btn-blue" type="submit" name="publish" value="1">{{ $profile->status === 'suspended' ? 'Reinstate and publish profile' : 'Approve and publish profile' }}</button>
            <button class="btn btn-outline" type="submit" name="publish" value="0">{{ $profile->status === 'suspended' ? 'Reinstate doctor only' : 'Approve doctor only' }}</button>
        </form>
        <p class="hint">“Only” gives the doctor access but keeps the profile hidden, so you can publish it later.</p>

        @if(in_array($profile->status, ['pending', 'under_review'], true))
            @if($profile->status === 'pending')
                <form method="POST" action="{{ route('admin.doctors.status', $profile) }}" class="doctor-decision-more">@csrf @method('PATCH')<input type="hidden" name="status" value="under_review"><button class="btn btn-outline btn-small" type="submit">Mark as under review</button> <span class="hint">Optional. Tells the doctor that someone has started.</span></form>
            @endif
            <details class="doctor-decision-more" @if(old('status') === 'rejected' && ! old('review_document')) open @endif>
                <summary>Reject application</summary>
                <form method="POST" action="{{ route('admin.doctors.status', $profile) }}" onsubmit="return confirm('Reject this doctor application?')">@csrf @method('PATCH')<input type="hidden" name="status" value="rejected">
                    <label for="rejection-reason">Reason for rejection <span class="hint">Shown to the doctor so they can fix it and resubmit.</span></label>
                    <textarea id="rejection-reason" name="reason" required maxlength="2000">{{ old('status') === 'rejected' && ! old('review_document') ? old('reason') : '' }}</textarea>
                    <button class="btn btn-outline" type="submit">Reject application</button>
                </form>
            </details>
        @endif
    @endif
</section>

@if($profile->user->closed_at)
    <section class="doctor-panel doctor-account-panel"><p class="doctor-account-alert"><strong>This account was deleted</strong> on {{ $profile->user->closed_at->format('d M Y') }}. The record is kept for patients’ appointment and prescription history.</p></section>
@else
    @include('admin.doctors._account')
@endif

    <section class="doctor-panel doctor-review-availability-panel">
        <div class="doctor-review-panel-heading"><div><span class="eyebrow">Consultation setup</span><h2>Consultation fee & availability</h2></div></div>
        <p class="doctor-review-timezone">Time zone: <strong>{{ $profile->timezone }}</strong></p>
        <form method="POST" action="{{ route('admin.doctors.consultation-fee', $profile) }}" class="doctor-form doctor-fee-form">
            @csrf
            @method('PATCH')
            <label for="consultation_fee">Consultation fee ({{ config('app.currency', 'PKR') }})</label>
            <input id="consultation_fee" type="number" name="consultation_fee" value="{{ old('consultation_fee', $profile->consultation_fee) }}" min="0" step="0.01" max="99999999.99" placeholder="e.g. 2500.00">
            <button class="btn btn-blue btn-small" type="submit">Update consultation fee</button>
        </form>
        <p><a class="btn btn-outline btn-small" href="{{ route('admin.consultations.index', ['doctor_profile_id' => $profile->id]) }}">View consultation requests for this doctor</a></p>
        <div class="doctor-review-schedule-grid">
            <div><h3>Consultation options</h3><ul>@forelse($profile->consultationOptions as $option)<li>{{ ucfirst(str_replace('_', ' ', $option->type)) }} · {{ $option->duration_minutes }} min · {{ config('app.currency', 'PKR') }} {{ number_format((float)$option->fee, 2) }} · {{ $option->is_active ? 'Active' : 'Inactive' }}</li>@empty<li>Not configured</li>@endforelse</ul></div>
            <div><h3>Weekly hours</h3><ul>@forelse($profile->availabilityPeriods as $period)<li>{{ ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'][$period->day_of_week] }}: {{ \Carbon\CarbonImmutable::parse($period->starts_at)->format('g:i A') }}–{{ \Carbon\CarbonImmutable::parse($period->ends_at)->format('g:i A') }} ({{ $period->breaks->count() }} break(s))</li>@empty<li>Not configured</li>@endforelse</ul></div>
        </div>
        <p class="hint">{{ $profile->unavailablePeriods->where('ends_at', '>=', now())->count() }} future unavailable period(s).</p>
    </section>

<section class="doctor-panel doctor-review-history-panel">
    <div class="doctor-review-panel-heading"><div><span class="eyebrow">Audit trail</span><h2>Verification history</h2><p>Recorded application and document decisions.</p></div></div>
    @forelse($profile->history as $event)
        <article class="doctor-history-row"><div><strong>{{ ucwords(str_replace('_', ' ', $event->event_type)) }}@if($event->from_status || $event->to_status) · {{ $event->from_status ?: 'new' }} → {{ $event->to_status }}@endif</strong><p>{{ $event->reason ?: 'No additional notes.' }}</p><small>{{ $event->created_at?->format('M j, Y g:i A') }} · {{ $event->actor?->name ?? 'System' }}</small></div></article>
    @empty
        <p class="muted">No actions have been recorded.</p>
    @endforelse
</section>
@endsection
