@extends('layouts.doctor')
@section('title', 'Doctor profile')
@section('heading', 'Doctor profile')
@section('doctor-content')
@php
    $documentLabels = ['license' => 'License document', 'qualification' => 'Qualification certificate', 'additional' => 'Additional certificate'];
    $stateCopy = [
        'not_submitted' => ['Application not submitted', 'Complete your profile and upload the required documents, then submit them for review. Your profile is not visible to families yet.'],
        'pending' => ['Application pending', 'Your application is waiting for an administrator. Your profile becomes visible to families after approval.'],
        'under_review' => ['Application under review', 'An administrator is reviewing your information and documents.'],
        'approved' => ['Verified doctor', 'Your verification is approved. Families can find your profile and book the consultation slots you publish.'],
        'rejected' => ['Changes requested', $profile->rejection_reason ?: 'Review the document feedback below, update your application and submit it again.'],
        'suspended' => ['Verified access is suspended', $profile->suspension_reason ?: 'Contact the platform administrator for more information.'],
    ];
    [$stateTitle, $stateText] = $stateCopy[$state] ?? [$profile->verificationLabel(), ''];
@endphp

<div class="doctor-page">
    <section class="doctor-panel doctor-status-panel is-{{ $state }}" aria-labelledby="verification-status-title">
        <div class="doctor-status-panel__copy">
            <span class="doctor-status status-{{ $state }}">{{ $profile->verificationLabel() }}</span>
            <h2 id="verification-status-title">{{ $stateTitle }}</h2>
            <p>{{ $stateText }}</p>
            @if($profile->submitted_at)
                <p class="muted">Submitted {{ $profile->submitted_at->format('M j, Y') }}@if($profile->reviewed_at) · Last reviewed {{ $profile->reviewed_at->format('M j, Y') }}@endif</p>
            @endif
        </div>
        @if($isApproved)
            <div class="doctor-status-panel__actions">
                <a class="btn btn-outline btn-small" href="{{ route('doctor.appointments.index') }}">Booked consultations{{ $upcomingCount ? ' ('.$upcomingCount.')' : '' }}</a>
            </div>
        @endif
    </section>

    @unless($user->hasVerifiedEmail())
        <section class="doctor-panel doctor-callout" aria-label="Email verification">
            <div>
                <h2>Verify your email address</h2>
                <p>We sent a verification link to <strong>{{ $user->email }}</strong>. You can keep working on your profile, but an administrator can only approve accounts with a verified email.</p>
            </div>
            <form method="POST" action="{{ route('verification.send') }}">@csrf<button class="btn btn-outline btn-small" type="submit">Resend verification email</button></form>
        </section>
    @endunless

    @if(in_array($state, ['not_submitted', 'rejected'], true))
        <section class="doctor-panel" aria-labelledby="verification-steps-title">
            <div class="panel-heading"><div><h2 id="verification-steps-title">Complete your verification</h2></div></div>
            <ol class="doctor-steps">
                <li class="{{ $profileComplete ? 'is-done' : '' }}">
                    <div><strong>Complete your professional profile</strong><p>{{ $profileComplete ? 'All required details are filled in.' : 'Add your professional title, specialty, qualification and registration details.' }}</p></div>
                    <a class="btn btn-outline btn-small" href="{{ route('doctor.profile.edit') }}">{{ $profileComplete ? 'Review profile' : 'Complete profile' }}</a>
                </li>
                <li class="{{ $documentsComplete ? 'is-done' : '' }}">
                    <div><strong>Upload verification documents</strong><p>{{ $documentsComplete ? 'Your medical license and qualification certificate are uploaded.' : 'Upload your medical license and qualification certificate below.' }}</p></div>
                    <a class="btn btn-outline btn-small" href="#documents">Go to documents</a>
                </li>
                <li class="{{ $canSubmit ? 'is-ready' : '' }}">
                    <div>
                        <strong>Submit for review</strong>
                        @if($missingRequirements)
                            <p>Still needed: {{ implode(', ', $missingRequirements) }}.</p>
                        @else
                            <p>Everything required is ready to send to an administrator.</p>
                        @endif
                    </div>
                    <form method="POST" action="{{ route('doctor.application.submit') }}">@csrf<button class="btn btn-blue btn-small" type="submit" @disabled(! $canSubmit)>{{ $state === 'rejected' ? 'Resubmit application' : 'Submit for review' }}</button></form>
                </li>
            </ol>
        </section>
    @endif

    <section class="doctor-panel" aria-labelledby="profile-summary-title">
        <div class="panel-heading">
            <div><h2 id="profile-summary-title">Profile details</h2></div>
            <div class="panel-heading__actions">
                <a class="btn btn-outline btn-small" href="{{ route('doctor.profile.preview') }}">Preview profile</a>
                <a class="btn btn-blue btn-small" href="{{ route('doctor.profile.edit') }}">Edit profile</a>
            </div>
        </div>
        <dl class="doctor-detail-grid">
            <div><dt>Name</dt><dd>{{ trim(($profile->professional_title ? $profile->professional_title.' ' : '').$user->name) }}</dd></div>
            <div><dt>Specialty</dt><dd>{{ $profile->specialty ?: 'Not provided' }}</dd></div>
            <div><dt>Qualification</dt><dd>{{ $profile->qualification ? $profile->qualification.($profile->institution ? ' · '.$profile->institution : '') : 'Not provided' }}</dd></div>
            <div><dt>Experience</dt><dd>{{ $profile->years_experience !== null ? $profile->years_experience.' years' : 'Not provided' }}</dd></div>
            <div><dt>City</dt><dd>{{ $profile->city ?: 'Not provided' }}</dd></div>
            <div><dt>Registration</dt><dd>{{ $profile->license_number ? $profile->license_number.($profile->issuing_authority ? ' · '.$profile->issuing_authority : '') : 'Not provided' }}</dd></div>
            <div><dt>Phone</dt><dd>{{ $profile->phone ?: 'Not provided' }}</dd></div>
            <div><dt>License expiry</dt><dd>{{ $profile->license_expires_at?->format('M j, Y') ?? 'Not provided' }}</dd></div>
        </dl>
    </section>

    <section class="doctor-panel" id="documents" aria-labelledby="documents-title">
        <div class="panel-heading"><div><h2 id="documents-title">Verification documents</h2><p class="muted">Required: medical license and qualification certificate. Documents are visible only to you and the review team.</p></div></div>
        @forelse($profile->currentDocuments as $document)
            <article class="doctor-document-row">
                <div>
                    <strong>{{ $documentLabels[$document->document_type] ?? ucfirst($document->document_type) }}</strong>
                    <p>{{ $document->original_name }} · version {{ $document->version }}</p>
                    @if($document->rejection_reason)<p class="field-error">{{ $document->rejection_reason }}</p>@endif
                </div>
                <div class="doctor-document-row__side">
                    <span class="doctor-status status-{{ $document->status }}">{{ ucfirst($document->status) }}</span>
                    <a class="btn btn-outline btn-small" href="{{ route('doctor.documents.download', $document) }}">Download</a>
                </div>
            </article>
        @empty
            <p class="empty-note">No documents uploaded yet.</p>
        @endforelse
        <form class="doctor-upload-form" method="POST" action="{{ route('doctor.documents.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="doctor-upload-form__fields">
                <div><label for="document_type">Document type</label><select id="document_type" name="document_type" required><option value="license">Medical license</option><option value="qualification">Qualification certificate</option><option value="additional">Additional certificate</option></select></div>
                <div><label for="document">File</label><input id="document" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required></div>
            </div>
            <small class="muted">PDF, JPG or PNG, up to 10 MB. Uploading a document of the same type replaces the current one; earlier versions are kept for the review history.</small>
            <div><button class="btn btn-blue btn-small" type="submit">Upload document</button></div>
        </form>
    </section>

    <details class="doctor-panel doctor-history" @if($state === 'rejected') open @endif>
        <summary><h2>Review history</h2></summary>
        @forelse($profile->history as $event)
            <article class="doctor-history-row"><div><strong>{{ ucwords(str_replace('_', ' ', $event->event_type)) }}</strong>@if($event->reason)<p>{{ $event->reason }}</p>@endif<small>{{ $event->created_at?->format('M j, Y g:i A') }} · {{ $event->actor?->name ?? 'System' }}</small></div></article>
        @empty
            <p class="empty-note">No review actions recorded yet.</p>
        @endforelse
    </details>
</div>
@endsection
