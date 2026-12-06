@extends('layouts.doctor')
@php
    $isOnline = $type === 'online';
    $label = $isOnline ? 'Online consultation' : 'Physical consultation';
    $currency = config('app.currency', 'PKR');
    $today = now($profile->timezone ?: config('app.timezone'))->toDateString();
    $defaultClinic = collect([$profile->workplace, $profile->workplace_address, $profile->city])->filter()->join(', ');
@endphp
@section('title', $label)
@section('heading', $label)

@section('doctor-content')
<div class="doctor-page">
    @if($hasRecurringHours)
        <section class="doctor-panel doctor-callout" aria-label="Recurring weekly hours">
            <div>
                <h2>Recurring weekly hours are still bookable</h2>
                <p>Patients can currently also book times from the weekly hours you published earlier. Stop them if you only want patients to book the slots listed below.</p>
            </div>
            <form method="POST" action="{{ route('doctor.consultations.recurring.stop') }}">@csrf @method('PUT')<button class="btn btn-outline btn-small" type="submit">Stop recurring hours</button></form>
        </section>
    @endif

    @unless($isOnline)
        <section class="doctor-panel" aria-labelledby="location-title">
            <div class="panel-heading"><div><h2 id="location-title">Clinic location</h2><p class="muted">Shown to patients on your profile and on each physical consultation they book.</p></div></div>
            <form method="POST" action="{{ route('doctor.consultations.location') }}" class="doctor-form-grid">
                @csrf @method('PUT')
                <div><label for="workplace">Clinic or hospital name <span class="hint">Optional</span></label><input id="workplace" name="workplace" maxlength="180" value="{{ old('workplace', $profile->workplace) }}"></div>
                <div><label for="city">City</label><input id="city" name="city" maxlength="120" value="{{ old('city', $profile->city) }}" required></div>
                <div class="doctor-form-grid__wide"><label for="workplace_address">Address</label><input id="workplace_address" name="workplace_address" maxlength="255" value="{{ old('workplace_address', $profile->workplace_address) }}" placeholder="Street, building, floor" required></div>
                <div class="doctor-form-grid__actions"><button class="btn btn-blue btn-small" type="submit">Save location</button></div>
            </form>
        </section>
    @endunless

    <section class="doctor-panel" aria-labelledby="settings-title">
        <div class="panel-heading"><div><h2 id="settings-title">{{ $label }} settings</h2><p class="muted">Each slot you add uses this length and fee. Fees are shown in {{ $currency }}.</p></div></div>
        <form method="POST" action="{{ route('doctor.consultations.settings', $type) }}" class="doctor-form-grid">
            @csrf @method('PUT')
            <label class="inline-check doctor-form-grid__wide"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $option?->is_active))> Offer {{ strtolower($label) }}s</label>
            <div><label for="duration_minutes">Length (minutes)</label><input id="duration_minutes" type="number" min="10" max="240" name="duration_minutes" value="{{ old('duration_minutes', $option?->duration_minutes ?? 30) }}" required></div>
            <div><label for="fee">Fee ({{ $currency }}) <span class="hint">Optional</span></label><input id="fee" type="number" min="0" step="0.01" name="fee" value="{{ old('fee', $option?->fee) }}"></div>
            <div class="doctor-form-grid__actions"><button class="btn btn-blue btn-small" type="submit">Save settings</button></div>
        </form>
    </section>

    <section class="doctor-panel" id="slots" aria-labelledby="slots-title">
        <div class="panel-heading"><div><h2 id="slots-title">Available slots</h2><p class="muted">Times are in {{ $profile->timezone }}. Slots cannot overlap each other or an existing booking.</p></div></div>

        @if(! $canPublishSlots)
            <p class="empty-note">You can add slots after your verification is approved and your profile is public.</p>
        @elseif(! $option?->is_active)
            <p class="empty-note">Turn on “Offer {{ strtolower($label) }}s” above to add slots.</p>
        @elseif(! $isOnline && blank($profile->workplace_address))
            <p class="empty-note">Save your clinic location above before adding physical consultation slots.</p>
        @else
            <form method="POST" action="{{ route('doctor.availability.slots.store') }}" class="slot-add-form">
                @csrf
                <input type="hidden" name="consultation_option_id" value="{{ $option->id }}">
                <h3>Add a slot</h3>
                <div class="slot-add-form__grid">
                    <div class="slot-field"><label for="slot-date">Date</label><input id="slot-date" type="date" name="date" min="{{ $today }}" value="{{ old('date') }}" required></div>
                    <div class="slot-field"><label for="slot-start">Start time</label><input id="slot-start" type="time" name="starts_at" value="{{ old('starts_at') }}" required><small class="hint">Ends after {{ $option->duration_minutes }} minutes</small></div>
                    <div class="slot-field"><label for="slot-seats">Seats</label><input id="slot-seats" type="number" name="seats" min="1" max="50" value="{{ old('seats', 1) }}" required><small class="hint">Patients who can book this time</small></div>
                    @if($isOnline)
                        <div class="slot-field slot-field--wide"><label for="slot-meeting-url">Meeting link</label><input id="slot-meeting-url" type="url" name="meeting_url" value="{{ old('meeting_url') }}" placeholder="https://" required><small class="hint">Shared with the patient once the booking is confirmed.</small></div>
                    @else
                        <div class="slot-field slot-field--wide"><label for="slot-clinic">Clinic location for this slot</label><input id="slot-clinic" type="text" name="clinic_location" maxlength="500" value="{{ old('clinic_location', $defaultClinic) }}" placeholder="Clinic name, street, city" required><small class="hint">Printed on the patient's receipt and email. Change it if you see patients somewhere else on this day.</small></div>
                    @endif
                </div>
                <div class="slot-add-form__actions"><button class="btn btn-blue" type="submit">Add slot</button></div>
            </form>
        @endif

        <div class="slot-list">
            @forelse($openSlots->groupBy(fn ($slot) => $slot->localStartsAt()->toDateString()) as $date => $daySlots)
                <h3 class="slot-day">{{ \Carbon\CarbonImmutable::parse($date)->format('l, M j, Y') }}</h3>
                @foreach($daySlots as $slot)
                    @php($taken = $seatsTaken[$slot->id] ?? 0)
                    <article class="slot-card">
                        <div class="slot-card__time">
                            <strong>{{ $slot->localStartsAt()->format('g:i A') }}</strong>
                            <span>to {{ $slot->localEndsAt()->format('g:i A') }}</span>
                        </div>
                        <div class="slot-card__seats">
                            <span class="slot-dots" aria-hidden="true">@for($i = 1; $i <= min($slot->seats, 12); $i++)<i class="slot-dot {{ $i <= $taken ? 'is-taken' : '' }}"></i>@endfor</span>
                            @if(! $isOnline && $slot->clinic_location)<span class="slot-card__place">{{ $slot->clinic_location }}</span>@endif
                            <span class="slot-card__count"><strong>{{ $slot->seats - $taken }}</strong> of {{ $slot->seats }} {{ $slot->seats === 1 ? 'seat' : 'seats' }} free</span>
                        </div>
                        <div class="slot-card__actions">
                            <form method="POST" action="{{ route('doctor.availability.slots.seats', $slot) }}" class="slot-seat-form">
                                @csrf @method('PUT')
                                <label class="sr-only" for="seats-{{ $slot->id }}">Seats for {{ $slot->localStartsAt()->format('M j g:i A') }}</label>
                                <span class="slot-seat-form__label" aria-hidden="true">Seats</span>
                                <input id="seats-{{ $slot->id }}" type="number" name="seats" min="{{ max(1, $taken) }}" max="50" value="{{ $slot->seats }}" required>
                                <button class="btn btn-outline btn-small" type="submit">Update</button>
                            </form>
                            <details class="slot-edit">
                                <summary class="btn btn-outline btn-small">Edit time</summary>
                                <form method="POST" action="{{ route('doctor.availability.slots.update', $slot) }}" class="slot-edit__form">
                                    @csrf @method('PUT')
                                    <div class="slot-field"><label for="edit-date-{{ $slot->id }}">Date</label><input id="edit-date-{{ $slot->id }}" type="date" name="date" min="{{ $today }}" value="{{ $slot->localStartsAt()->toDateString() }}" required></div>
                                    <div class="slot-field"><label for="edit-start-{{ $slot->id }}">Start time</label><input id="edit-start-{{ $slot->id }}" type="time" name="starts_at" value="{{ $slot->localStartsAt()->format('H:i') }}" required></div>
                                    @unless($isOnline)
                                        <div class="slot-field slot-field--wide"><label for="edit-clinic-{{ $slot->id }}">Clinic location</label><input id="edit-clinic-{{ $slot->id }}" type="text" name="clinic_location" maxlength="500" value="{{ $slot->clinic_location ?: $defaultClinic }}" required></div>
                                    @endunless
                                    @if($isOnline)
                                        <div class="slot-field slot-field--wide"><label for="edit-url-{{ $slot->id }}">Meeting link</label><input id="edit-url-{{ $slot->id }}" type="url" name="meeting_url" value="{{ $slot->meeting_url }}" required></div>
                                    @endif
                                    <div class="slot-field slot-field--wide"><button class="btn btn-blue btn-small" type="submit">Save changes</button></div>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('doctor.availability.slots.close', $slot) }}" onsubmit="return confirm('Remove this slot? Patients will no longer be able to book it.')">@csrf @method('DELETE')<button class="btn btn-outline btn-small slot-remove" type="submit">Remove</button></form>
                        </div>
                    </article>
                @endforeach
            @empty
                <p class="empty-note">No upcoming open slots.</p>
            @endforelse
        </div>
    </section>

    <section class="doctor-panel" aria-labelledby="reserved-title">
        <div class="panel-heading"><div><h2 id="reserved-title">Reserved slots</h2><p class="muted">Slots with every seat taken. Manage a booking from its appointment page.</p></div></div>
        <div class="slot-day-list">
            @forelse($reservedSlots as $slot)
                <article class="slot-card slot-card--reserved">
                    <div class="slot-card__time">
                        <strong>{{ $slot->localStartsAt()->format('g:i A') }}</strong>
                        <span>to {{ $slot->localEndsAt()->format('g:i A') }}</span>
                    </div>
                    <div class="slot-card__seats">
                        <span class="slot-card__date">{{ $slot->localStartsAt()->format('D, M j, Y') }}</span>
                        <span class="slot-dots" aria-hidden="true">@for($i = 1; $i <= min($slot->seats, 12); $i++)<i class="slot-dot is-taken"></i>@endfor</span>
                        <span class="slot-card__count"><strong>Full</strong> · {{ $slot->seats }} of {{ $slot->seats }} {{ $slot->seats === 1 ? 'seat' : 'seats' }} taken</span>
                    </div>
                    @if(($activeAppointments[$slot->id] ?? collect())->isNotEmpty())
                        <ul class="slot-bookings">
                            @foreach($activeAppointments[$slot->id] as $booking)
                                <li>
                                    <span class="slot-bookings__name">{{ $booking->patient?->name ?? 'Reserved' }}</span>
                                    <span class="doctor-status status-{{ $booking->status }}">{{ ucfirst(str_replace('_', ' ', $booking->status)) }}</span>
                                    @if(auth()->user()->hasRole(\App\Models\User::ROLE_APPROVED_DOCTOR))<a class="btn btn-outline btn-small" href="{{ route('doctor.appointments.show', $booking) }}">View booking</a>@endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @empty
                <p class="empty-note">No reserved slots yet.</p>
            @endforelse
        </div>
    </section>
</div>
@endsection
