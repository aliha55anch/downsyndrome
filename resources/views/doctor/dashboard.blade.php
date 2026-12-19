@extends('layouts.doctor')
@section('title', 'Doctor profile')
@section('heading', 'Doctor profile')
@section('doctor-content')
@php
    $applying = in_array($state, ['not_submitted', 'rejected'], true);
    $documentHelp = ['license' => 'Your current license or registration certificate.', 'qualification' => 'Your medical or professional degree.', 'additional' => 'Any other certificate that supports your application.'];
    $stateCopy = [
        'not_submitted' => ['Application not submitted', 'Complete your profile and upload the required documents, then submit them for review. Your profile is not visible to families yet.'],
        'pending' => ['Application pending', 'Your application is waiting for an administrator. Your profile becomes visible to families after it is approved and published.'],
        'under_review' => ['Application under review', 'An administrator is reviewing your information and documents.'],
        'approved' => ['Verified doctor', $profile->is_public
            ? 'Your verification is approved. Families can find your profile and book the consultation slots you publish.'
            : 'Your verification is approved. An administrator still has to publish your profile before families can see it. Nothing is needed from you right now.'],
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

    @php
        $toReplace = $applying ? collect() : $documents->where('status', 'rejected');
        $hasOption = $profile->consultationOptions()->where('is_active', true)->exists();
        $hasOpenTimes = $profile->appointmentSlots()->where('starts_at', '>', now())->exists() || $profile->availabilityPeriods()->exists();
    @endphp
    @if($toReplace->isNotEmpty())
        <section class="doctor-panel application-next" aria-label="What to do next">
            <div><strong>Next: replace {{ $toReplace->count() === 1 ? 'one document' : $toReplace->count().' documents' }}</strong><p>The review continues after you upload a new file for: {{ $toReplace->map(fn ($document) => \App\Models\DoctorProfile::DOCUMENT_LABELS[$document->document_type] ?? $document->document_type)->implode(', ') }}.</p></div>
            <a class="btn btn-blue" href="#documents">Replace now</a>
        </section>
    @elseif($isApproved && $profile->is_public && (! $hasOption || ! $hasOpenTimes))
        <section class="doctor-panel application-next" aria-label="What to do next">
            <div><strong>Next: {{ $hasOption ? 'add times families can book' : 'set up a consultation' }}</strong><p>{{ $hasOption ? 'Your consultation is switched on, but there are no upcoming times yet.' : 'Choose the length and fee of an online or physical consultation, then add available times. Families cannot book you before that.' }}</p></div>
            <div class="btn-row"><a class="btn btn-blue" href="{{ route('doctor.consultations.online') }}">Online consultation</a><a class="btn btn-outline" href="{{ route('doctor.consultations.physical') }}">Physical consultation</a></div>
        </section>
    @endif

    @if($applying)
        <section class="doctor-panel" aria-label="Your application">
            @include('doctor._application-steps', ['current' => $profileComplete ? 3 : 2, 'profileDone' => $profileComplete])
            <div class="application-next">
                @if(! $profileComplete)
                    <div><strong>Next: complete your professional profile</strong><p>Still needed: {{ implode(', ', $missingProfile) }}.</p></div>
                    <a class="btn btn-blue" href="{{ route('doctor.profile.edit') }}">Complete profile</a>
                @else
                    <div><strong>Next: {{ $documentsComplete ? 'submit your application' : 'add your documents' }}</strong><p>{{ $documentsComplete ? 'Everything required is ready. Check the list below and submit.' : 'Choose a file for each required document below, then submit.' }}</p></div>
                    <a class="btn btn-outline" href="#documents">Go to documents</a>
                @endif
            </div>
        </section>
        @include('doctor._documents')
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

    @unless($applying)
        @include('doctor._documents')
    @endunless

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
