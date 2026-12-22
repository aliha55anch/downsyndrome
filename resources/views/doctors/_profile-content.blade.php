<header class="doctor-profile-hero">
    <div class="doctor-profile-identity">
        @if($profile->profile_photo_path)
            <img class="doctor-profile-photo" src="{{ ($isDoctorPreview ?? false) ? route('doctor.profile.photo') : route('doctors.photo', $profile) }}" alt="Profile photo of {{ $profile->user->name }}">
        @else
            <div class="doctor-profile-photo doctor-profile-photo--placeholder" aria-hidden="true">{{ strtoupper(substr($profile->user->first_name ?: $profile->user->name, 0, 1)) }}</div>
        @endif
        <div class="doctor-profile-heading-copy">
            <span class="doctor-verified-badge"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg> Verified professional</span>
            <h1>{{ $profile->professional_title }} {{ $profile->user->name }}</h1>
            <p class="doctor-profile-specialty">{{ $profile->specialties->pluck('name')->join(', ') ?: $profile->specialty }}</p>
            <div class="doctor-profile-facts"><span>{{ $profile->city }}</span><span>{{ $profile->years_experience }} years of experience</span>@if($profile->workplace)<span>{{ $profile->workplace }}</span>@endif</div>
        </div>
    </div>
    <div class="doctor-profile-hero-actions">
        @if(auth()->guest() || auth()->user()->hasRole(\App\Models\User::ROLE_PARENT))
            @if($profile->consultationOptions->where('is_active', true)->isNotEmpty())
                <a class="pc-cta pc-cta--primary" href="{{ route('appointments.create', $profile) }}">Book appointment <span aria-hidden="true">→</span></a>
            @endif
        @else
            <span class="doctor-booking-unavailable">Available to patient accounts</span>
        @endif
    </div>
</header>

<div class="doctor-public-grid">
    <div class="doctor-profile-main-column">
        <section class="doctor-profile-card doctor-profile-about">
            <span class="doctor-profile-kicker">About the professional</span>
            <h2>About</h2>
            <p class="doctor-profile-biography">{{ $profile->biography ?: 'This doctor has not added a biography yet.' }}</p>
        </section>

        <section class="doctor-profile-card">
            <span class="doctor-profile-kicker">Education and training</span>
            <h2>Qualifications</h2>
            <ul class="doctor-profile-qualifications">
                @forelse($profile->qualifications as $qualification)
                    <li><strong>{{ $qualification->degree }}</strong><span>{{ $qualification->institution }}@if($qualification->completion_year) · {{ $qualification->completion_year }}@endif</span></li>
                @empty
                    <li><strong>{{ $profile->qualification }}</strong><span>{{ $profile->institution }}</span></li>
                @endforelse
            </ul>
            @if($profile->languages)<div class="doctor-profile-languages"><strong>Languages</strong><span>{{ implode(', ', $profile->languages) }}</span></div>@endif
        </section>

        @php $activeOptions = $profile->consultationOptions->where('is_active', true); @endphp
        <div class="doctor-profile-pair">
        @if($profile->workplace || $activeOptions->contains('type', 'in_person'))
            <section class="doctor-profile-card doctor-profile-contact-card">
                <span class="doctor-profile-kicker">Visit or contact</span>
                @if($profile->workplace)<h2>Workplace</h2><p>{{ $profile->workplace }}@if($profile->workplace_address)<br>{{ $profile->workplace_address }}@endif<br>{{ $profile->city }}</p>@endif
                @if($activeOptions->contains('type', 'in_person'))
                    <h2>Clinic contact</h2>
                    @if($profile->phone)<p><a href="tel:{{ $profile->phone }}">{{ $profile->phone }}</a></p><a class="doctor-contact-link" rel="noopener noreferrer" target="_blank" href="https://wa.me/{{ preg_replace('/\\D+/', '', $profile->phone) }}">Message on WhatsApp</a>@endif
                    <p><a href="mailto:{{ $profile->user->email }}">{{ $profile->user->email }}</a></p>
                @endif
            </section>
        @endif

        <section class="doctor-profile-card doctor-profile-availability-card">
            <span class="doctor-profile-kicker">Usual schedule</span>
            <h2>Regular availability</h2>
            <ul class="doctor-availability-list">@forelse($profile->availabilityPeriods as $period)<li><strong>{{ ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'][$period->day_of_week] }}</strong><span>{{ \Carbon\CarbonImmutable::parse($period->starts_at)->format('g:i A') }} – {{ \Carbon\CarbonImmutable::parse($period->ends_at)->format('g:i A') }}</span></li>@empty<li>Availability not configured</li>@endforelse</ul>
            <p class="doctor-profile-muted">Specific dates may be unavailable. Choose an appointment type to see current times.</p>
        </section>
        </div>
    </div>

    <aside class="doctor-profile-sidebar">
        <section class="doctor-profile-card doctor-consultation-card">
            <span class="doctor-profile-kicker">Appointments</span>
            <h2>Appointment options</h2>
            @php
                $activeOptions = $profile->consultationOptions->where('is_active', true);
                $canBook = auth()->guest() || auth()->user()->hasRole(\App\Models\User::ROLE_PARENT);
            @endphp
            @if($activeOptions->isNotEmpty())
                <div class="doctor-consultation-options">
                    @foreach($activeOptions as $option)
                        <article class="doctor-consultation-option">
                            <span class="dco-icon" aria-hidden="true">
                                @if($option->type === 'online')
                                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/></svg>
                                @else
                                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                                @endif
                            </span>
                            <div class="dco-text"><strong>{{ $option->type === 'online' ? 'Online consultation' : 'In-person visit' }}</strong><span>{{ $option->duration_minutes }} minutes · {{ $option->type === 'online' ? 'from home' : 'at the clinic' }}</span></div>
                            <b class="dco-fee">@if($option->fee !== null && (float) $option->fee > 0){{ config('app.currency', 'PKR') }} {{ number_format((float)$option->fee, 0) }}@else Free @endif</b>
                        </article>
                    @endforeach
                </div>
                @if($canBook)
                    <ol class="dco-steps">
                        <li><span>1</span> Pick a type and an open time</li>
                        @php $hasFee = $profile->consultationOptions->contains(fn ($option) => $option->is_active && (float) $option->fee > 0); @endphp
                        @if($hasFee)<li><span>2</span> Pay within {{ config('services.appointments.payment_window_minutes', 15) }} minutes to keep your time</li>@endif

                        <li><span>{{ $hasFee ? 3 : 2 }}</span> Get your confirmation</li>
                    </ol>
                    @if(!$profile->hasPublishedAvailability())<p class="doctor-profile-muted" role="status">Appointment times are not currently published. Booking will show the latest availability.</p>@endif
                    <a class="pc-cta pc-cta--primary doctor-booking-button" href="{{ route('appointments.create', $profile) }}">Book appointment <span aria-hidden="true">→</span></a>
                @else
                    <p class="doctor-profile-muted">Appointment booking is available to patient accounts.</p>
                @endif
            @else
                <p class="doctor-profile-muted">This doctor has not published consultation options yet. Please check back soon.</p>
            @endif
        </section>

    </aside>
</div>
