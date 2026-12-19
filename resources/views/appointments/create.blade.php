@extends('layouts.public')

@section('title', 'Book an appointment')
@section('body_class', 'care-page booking-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/care.css') }}">
@endpush

@section('content')
@php $hasFee = $profile->consultationOptions->contains(fn ($option) => $option->is_active && (float) $option->fee > 0); @endphp
<section class="care-hero care-hero--booking">
    <div class="container">
        <a class="bk-back" href="{{ route('doctors.show', $profile) }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
            Back to {{ $profile->user->name }}&rsquo;s profile
        </a>

        <div class="care-hero__inner bk-hero__inner">
            <div class="care-hero__copy">
                <span class="care-eyebrow">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 16 2 2 4-4"/></svg>
                    Book appointment
                </span>
                <h1>Choose a time. <span>We&rsquo;ll take care of the rest.</span></h1>
                <p>Select a consultation type and an available time with {{ $profile->professional_title }} {{ $profile->user->name }}. Each time is for one patient{{ $hasFee ? ' and is held for you for '.config('services.appointments.payment_window_minutes', 15).' minutes while you pay.' : '. No payment is needed.' }}</p>

                <ol class="bk-steps" aria-label="Booking steps">
                    <li class="is-current"><span>1</span><strong>Choose a time</strong></li>
                    @if($hasFee)<li><span>2</span><strong>Pay</strong></li>@endif

                    <li><span>{{ $hasFee ? 3 : 2 }}</span><strong>Confirmed</strong></li>
                </ol>
            </div>

            <article class="bk-doctor-card" aria-label="Doctor details">
                <div class="bk-doctor-card__top">
                    @if($profile->profile_photo_path)
                        <img class="bk-doctor-photo" src="{{ route('doctors.photo', $profile) }}" alt="Profile photo of {{ $profile->user->name }}">
                    @else
                        <span class="bk-doctor-photo bk-doctor-photo--placeholder" aria-hidden="true">{{ strtoupper(substr($profile->user->first_name ?: $profile->user->name, 0, 1)) }}</span>
                    @endif
                    <span class="bk-verified">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4.5 6v5.4c0 4.7 3.2 8.1 7.5 9.6 4.3-1.5 7.5-4.9 7.5-9.6V6L12 3Z"/><path d="m8.7 12.2 2.1 2.1 4.5-4.5"/></svg>
                        Verified professional
                    </span>
                </div>
                <h2>{{ $profile->professional_title }} {{ $profile->user->name }}</h2>
                <p class="bk-doctor-card__specialty">{{ $profile->specialties->pluck('name')->join(', ') ?: $profile->specialty }}</p>
                <dl class="bk-doctor-card__facts">
                    <div>
                        <dt>Location</dt>
                        <dd>{{ $profile->city ?: 'Online' }}</dd>
                    </div>
                    <div>
                        <dt>Times shown in</dt>
                        <dd>{{ $profile->timezone }}</dd>
                    </div>
                </dl>
                <a class="bk-doctor-card__link" href="{{ route('doctors.show', $profile) }}">View full profile</a>
            </article>
        </div>
    </div>
</section>

<main class="bk-main">
    <div class="container bk-layout">
        <div class="bk-content">
            @if($profile->consultationOptions->where('is_active', true)->isEmpty() || !$profile->hasPublishedAvailability())
                <section class="bk-empty" role="status">
                    <span class="bk-empty__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    </span>
                    <span class="care-kicker">Booking not open</span>
                    <h2>Online booking is not open yet</h2>
                    @if($profile->consultationOptions->where('is_active', true)->isEmpty() && !$profile->hasPublishedAvailability())
                        <p>This doctor has not configured a consultation option or published appointment times yet. Please check again later.</p>
                    @elseif($profile->consultationOptions->where('is_active', true)->isEmpty())
                        <p>This doctor has not configured an active consultation option yet. Please check again later.</p>
                    @else
                        <p>This doctor has not published appointment times yet. Please check again later.</p>
                    @endif
                    <div class="bk-empty__actions">
                        <a class="care-btn care-btn--primary" href="{{ route('doctors.show', $profile) }}">Return to profile</a>
                        <a class="care-btn care-btn--outline" href="{{ route('doctors.index') }}">Browse professionals</a>
                    </div>
                </section>
            @else
                <section class="bk-panel">
                    <div class="bk-panel__head">
                        <div>
                            <span class="care-kicker">Appointment scheduling</span>
                            <h2>Choose a consultation and time</h2>
                            <p>Three quick steps. {{ $hasFee ? 'Tapping a time holds it for you and takes you to payment ('.config('services.appointments.payment_window_minutes', 15).' minutes to pay). Free consultations are booked straight away.' : 'Tapping a time books it straight away. There is nothing to pay.' }}</p>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('appointments.store', $profile) }}" id="booking-form" class="bk-form">
                        @csrf
                        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                        <input type="hidden" name="starts_at" id="selected-start-at" value="">
                        <input type="hidden" name="doctor_appointment_slot_id" id="doctor-appointment-slot-id" value="">

                        @php
                            $bookable = $profile->consultationOptions->where('is_active', true)->values();
                            $currency = config('app.currency', 'PKR');
                        @endphp

                        <fieldset class="bk-step">
                            <legend><span class="bk-step__num">1</span> How would you like to meet?</legend>
                            <select required id="consultation_option_id" name="consultation_option_id" class="bk-type-select">
                                <option value="">Choose a consultation</option>
                                @foreach($bookable as $option)
                                    <option value="{{ $option->id }}" data-duration="{{ $option->duration_minutes }}" @selected($bookable->count() === 1)>{{ $option->type === 'online' ? 'Online consultation' : 'In-person consultation' }} · {{ $option->duration_minutes }} min · {{ $option->fee > 0 ? $currency.' '.number_format((float)$option->fee, 2) : 'Free' }}</option>
                                @endforeach
                            </select>
                            <div class="bk-type-cards" role="radiogroup" aria-label="Consultation type">
                                @foreach($bookable as $option)
                                    <button type="button" class="bk-type-card" role="radio" aria-checked="false" data-option="{{ $option->id }}">
                                        <span class="bk-type-card__icon" aria-hidden="true">
                                            @if($option->type === 'online')
                                                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/></svg>
                                            @else
                                                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                                            @endif
                                        </span>
                                        <span class="bk-type-card__text"><strong>{{ $option->type === 'online' ? 'Online' : 'In-person' }}</strong><small>{{ $option->duration_minutes }} min · {{ $option->type === 'online' ? 'video, from home' : 'at the clinic' }}</small></span>
                                        <b class="bk-type-card__fee">{{ $option->fee > 0 ? $currency.' '.number_format((float)$option->fee, 0) : 'Free' }}</b>
                                    </button>
                                @endforeach
                            </div>
                        </fieldset>

                        <fieldset class="bk-step">
                            <legend><span class="bk-step__num">2</span> Pick a day</legend>
                            <div class="bk-field bk-field--date">
                                <label class="sr-only" for="booking-date">Choose a date</label>
                                <input id="booking-date" type="date" min="{{ now($profile->timezone)->toDateString() }}" value="{{ now($profile->timezone)->toDateString() }}">
                            </div>
                            <div class="bk-slot-section bk-slot-section--flat">
                                <div class="bk-slot-head">
                                    <div>
                                        <h3 class="sr-only">Next few days</h3>
                                        <p id="preview-status" aria-live="polite">Choose a consultation to preview available dates and times.</p>
                                    </div>
                                </div>
                                <div id="availability-preview" class="availability-preview"></div>
                            </div>
                        </fieldset>

                        <fieldset class="bk-step">
                            <legend><span class="bk-step__num">3</span> Pick a time</legend>
                            <div class="bk-slot-head">
                                <div>
                                    <h3 class="sr-only">Selected date</h3>
                                    <p class="bk-date-chip" id="selected-date-label"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4M16 3v4M3 10h18"/></svg><span></span></p>
                                    <p id="slot-status" aria-live="polite">Pick a consultation, then choose a date to see its times.</p>
                                </div>
                                <span class="slot-duration" id="slot-duration"></span>
                            </div>
                            <div id="slot-grid" class="booking-slot-grid" aria-label="Available appointment times">
                                <p class="booking-slot-placeholder">Times will appear here after you choose a date.</p>
                            </div>
                            <p id="slot-detail" class="bk-slot-detail" aria-live="polite"></p>
                        </fieldset>
                    </form>
                </section>
            @endif
        </div>

        <aside class="bk-aside">
            <section class="bk-aside-card">
                <header class="bk-aside-head">
                    <span class="bk-aside-card__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4.5 6v5.4c0 4.7 3.2 8.1 7.5 9.6 4.3-1.5 7.5-4.9 7.5-9.6V6L12 3Z"/><path d="m8.7 12.2 2.1 2.1 4.5-4.5"/></svg>
                    </span>
                    <h3>What happens next</h3>
                </header>
                <ol class="bk-next-list bk-timeline">
                    <li><span>1</span><div><strong>Choose a time</strong><p>Pick a consultation and an available time.</p></div></li>
                    @if($hasFee)<li><span>2</span><div><strong>Pay within {{ config('services.appointments.payment_window_minutes', 15) }} minutes</strong><p>The time is held for you while you pay.</p></div></li>@endif

                    <li><span>{{ $hasFee ? 3 : 2 }}</span><div><strong>Booking confirmed</strong><p>{{ $hasFee ? 'Your appointment is booked once payment succeeds.' : 'You will receive an email with the details.' }}</p></div></li>
                </ol>
            </section>

            @if($profile->consultationOptions->where('is_active', true)->contains('type', 'in_person'))
                <section class="bk-aside-card bk-aside-card--clinic">
                    <header class="bk-aside-head">
                        <span class="bk-aside-card__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-5.6 7-11a7 7 0 1 0-14 0c0 5.4 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                        </span>
                        <div><span class="care-kicker">In-person consultation</span><h3>Clinic information</h3></div>
                    </header>
                    <p class="bk-clinic-address">
                        @if($profile->workplace)<strong>{{ $profile->workplace }}</strong>@endif
                        {{ collect([$profile->workplace_address, $profile->city])->filter()->join(', ') ?: ($profile->workplace ? '' : 'Clinic') }}
                    </p>
                    <div class="bk-clinic-actions">
                        @if($profile->phone)
                            <a class="bk-pill" href="tel:{{ $profile->phone }}"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 10a16 16 0 0 0 6 6l1.4-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2Z"/></svg>Call</a>
                            <a class="bk-pill" href="https://wa.me/{{ preg_replace('/\\D+/', '', $profile->phone) }}" target="_blank" rel="noopener noreferrer"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 1-13.4 7.8L3 21l1.3-4.4A9 9 0 1 1 21 12Z"/></svg>WhatsApp</a>
                        @endif
                        <a class="bk-pill" href="mailto:{{ $profile->user->email }}"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>Email</a>
                    </div>
                    @if($profile->phone)<p class="bk-clinic-phone">{{ $profile->phone }}</p>@endif
                </section>
            @endif

            <section class="bk-aside-card bk-aside-card--help">
                <header class="bk-aside-head">
                    <span class="bk-aside-card__icon is-amber" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z"/></svg>
                    </span>
                    <h3>Questions before booking?</h3>
                </header>
                <p>Our team can help with appointment types, payments, or finding the right professional.</p>
                <a class="care-btn care-btn--outline care-btn--small" href="{{ route('contact.create') }}">Contact support</a>
            </section>
        </aside>
    </div>
</main>

@if($profile->consultationOptions->where('is_active', true)->isNotEmpty() && $profile->hasPublishedAvailability())
<script>
(() => {
    const form = document.getElementById('booking-form');
    const type = document.getElementById('consultation_option_id');
    const date = document.getElementById('booking-date');
    const grid = document.getElementById('slot-grid');
    const status = document.getElementById('slot-status');
    const duration = document.getElementById('slot-duration');
    const selectedSlot = document.getElementById('doctor-appointment-slot-id');
    const selectedStart = document.getElementById('selected-start-at');
    const slotDetail = document.getElementById('slot-detail');
    const preview = document.getElementById('availability-preview');
    const previewStatus = document.getElementById('preview-status');
    const cards = document.querySelectorAll('.bk-type-card');
    const openDates = @json($openDates);
    let requestNumber = 0;
    let previewNumber = 0;
    let datePicked = false;

    async function fetchSlots(dateValue) {
        const url = new URL(@json(route('doctors.slots', $profile)), location.origin);
        url.searchParams.set('consultation_option_id', type.value);
        url.searchParams.set('date', dateValue);
        const response = await fetch(url, {headers: {'Accept': 'application/json'}});
        if (!response.ok) throw new Error('Availability request failed');
        return (await response.json()).slots;
    }

    function addSlotButton(target, slot) {
        const button = document.createElement('button');
        button.type = 'submit'; button.dataset.startsAt = slot.value;
        button.dataset.slotId = slot.slot_id ?? ''; button.dataset.clinicLocation = slot.clinic_location ?? '';
        button.className = 'booking-slot-button';
        const time = document.createElement('strong'); time.textContent = slot.label; button.appendChild(time);
        button.setAttribute('aria-label', `Reserve the ${slot.label} appointment time`);
        button.addEventListener('focus', () => {
            slotDetail.textContent = type.selectedOptions[0]?.textContent.startsWith('Online')
                ? 'Meeting link will be shared after the appointment is confirmed.'
                : (slot.clinic_location ? `Clinic: ${slot.clinic_location}` : 'See the clinic contact details above.');
        });
        target.appendChild(button);
    }

    function showDateLabel() {
        const label = document.querySelector('#selected-date-label span');
        label.textContent = date.value
            ? new Date(`${date.value}T12:00:00`).toLocaleDateString(undefined, {weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'})
            : 'No date chosen';
    }

    async function loadSlots() {
        const request = ++requestNumber;
        showDateLabel();
        grid.replaceChildren();
        duration.textContent = type.selectedOptions[0]?.dataset.duration ? `${type.selectedOptions[0].dataset.duration} minutes` : '';
        if (!type.value || !date.value) {
            grid.innerHTML = '<p class="booking-slot-placeholder">Choose a consultation and date to see available times.</p>';
            status.textContent = 'Choose a consultation and date to see available times.';
            return;
        }
        status.textContent = 'Checking this doctor’s live availability…';
        grid.innerHTML = '<span class="booking-slot-placeholder">Loading available times…</span>';
        try {
            const slots = await fetchSlots(date.value);
            if (request !== requestNumber) return;
            grid.replaceChildren();
            if (!slots.length) {
                grid.innerHTML = '<p class="booking-slot-placeholder">No times are available on this date. Choose another day.</p>';
                status.textContent = 'No available times for this date.';
                return;
            }
            slots.forEach(slot => addSlotButton(grid, slot));
            status.textContent = `${slots.length} available ${slots.length === 1 ? 'time' : 'times'}. Click one to reserve it.`;
        } catch (error) {
            if (request !== requestNumber) return;
            grid.innerHTML = '<p class="booking-slot-placeholder is-error">We could not load times. Please try again.</p>';
            status.textContent = 'Availability could not be loaded.';
        }
    }

    async function loadPreview() {
        const request = ++previewNumber;
        preview.replaceChildren();
        if (!type.value) { previewStatus.textContent = 'Choose a consultation to preview available dates and times.'; return; }
        previewStatus.textContent = 'Looking for the next open times…';
        const base = new Date(`${date.min}T12:00:00`);
        try {
            let count = 0, shown = 0, first = null;
            // The next four days, plus the next days on which this doctor has published times.
            const dates = new Set(openDates[type.value] ?? []);
            for (let offset = 0; offset < 4; offset++) {
                const day = new Date(base); day.setDate(base.getDate() + offset);
                dates.add(`${day.getFullYear()}-${String(day.getMonth()+1).padStart(2,'0')}-${String(day.getDate()).padStart(2,'0')}`);
            }
            for (const dateValue of [...dates].sort()) {
                if (shown === 4) break;
                const day = new Date(`${dateValue}T12:00:00`);
                const slots = await fetchSlots(dateValue);
                if (request !== previewNumber) return;
                if (!slots.length) continue;
                count += slots.length; shown++; first ??= dateValue;
                const section = document.createElement('section'); section.className = 'availability-day';
                const heading = document.createElement('h4'); heading.textContent = day.toLocaleDateString(undefined,{weekday:'long',month:'short',day:'numeric'}); section.appendChild(heading);
                const times = document.createElement('div'); times.className = 'booking-slot-grid';
                slots.forEach(slot => addSlotButton(times, slot)); section.appendChild(times); preview.appendChild(section);
            }
            previewStatus.textContent = count ? `${count} open ${count === 1 ? 'time' : 'times'} on the next available ${shown === 1 ? 'day' : 'days'}. Choose one, or check another date.` : 'No open times were found in the coming days. Choose another date to check, or try another professional.';
            // Start on a day that has times, unless the parent already picked one.
            if (first && !datePicked && date.value !== first) { date.value = first; loadSlots(); }
        } catch (error) { previewStatus.textContent = 'Availability preview could not load. Choose a date and check again.'; }
    }

    function syncCards() { cards.forEach(c => { const on = c.dataset.option === type.value; c.classList.toggle('is-selected', on); c.setAttribute('aria-checked', on ? 'true' : 'false'); }); }
    cards.forEach(c => c.addEventListener('click', () => { type.value = c.dataset.option; type.dispatchEvent(new Event('change')); }));
    type.addEventListener('change', () => { syncCards(); loadPreview(); loadSlots(); });
    syncCards();
    date.addEventListener('change', () => { datePicked = true; loadSlots(); });
    showDateLabel();
    loadPreview();
    if (type.value) loadSlots();
    // Coming back from the payment page: load the live times again instead of the old, already used form.
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
    form.addEventListener('submit', (event) => {
        const submitter = event.submitter;
        if (!submitter?.dataset.startsAt) {
            event.preventDefault();
            status.textContent = 'Choose an available time before continuing.';
            return;
        }
        selectedStart.value = submitter.dataset.startsAt;
        selectedSlot.value = submitter?.dataset.slotId || '';
        grid.querySelectorAll('button').forEach(button => { button.disabled = true; });
        status.textContent = 'Reserving your time…';
    });
})();
</script>
@endif
@endsection
