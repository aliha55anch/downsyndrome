@extends('layouts.public')

@section('title', 'Find an appointment time')
@section('body_class', 'care-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/care.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/appointment-slots.css') }}">
@endpush

@section('content')
@php
    $stateLabels = [
        \App\Models\DoctorAppointmentSlot::STATE_AVAILABLE => 'Available',
        \App\Models\DoctorAppointmentSlot::STATE_RESERVED => 'Temporarily reserved',
        \App\Models\DoctorAppointmentSlot::STATE_BOOKED => 'Booked',
    ];
@endphp
<div class="container appt-slot-page">
    <div class="appt-slot-head">
        <span class="appt-slot-eyebrow">Book an appointment</span>
        <h1>Find an appointment time</h1>
        <p>Pick a time with an approved doctor. Each time is for one patient, and it is held for you for {{ config('services.appointments.payment_window_minutes', 15) }} minutes while you pay.</p>
    </div>

    @if (session('status'))<div class="site-feedback site-feedback--success" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="site-feedback site-feedback--error" role="alert">{{ $errors->first() }}</div>@endif

    <form method="GET" action="{{ route('appointments.browse') }}" class="appt-slot-filters" aria-label="Filter appointment times">
        <div class="appt-slot-filters__fields">
        <div>
            <label for="f-doctor">Doctor</label>
            <select id="f-doctor" name="doctor"><option value="">All doctors</option>@foreach ($doctors as $doctor)<option value="{{ $doctor->id }}" @selected(($filters['doctor'] ?? null) == $doctor->id)>{{ $doctor->user->name }}</option>@endforeach</select>
        </div>
        <div>
            <label for="f-specialty">Specialty</label>
            <select id="f-specialty" name="specialty"><option value="">All specialties</option>@foreach ($specialties as $specialty)<option value="{{ $specialty->id }}" @selected(($filters['specialty'] ?? null) == $specialty->id)>{{ $specialty->name }}</option>@endforeach</select>
        </div>
        <div>
            <label for="f-date">Date</label>
            <input id="f-date" type="date" name="date" min="{{ today()->toDateString() }}" value="{{ $filters['date'] ?? '' }}">
        </div>
        <div>
            <label for="f-type">Consultation</label>
            <select id="f-type" name="type"><option value="">Online or in-person</option><option value="online" @selected(($filters['type'] ?? '') === 'online')>Online</option><option value="in_person" @selected(($filters['type'] ?? '') === 'in_person')>In-person</option></select>
        </div>
        </div>
        <div class="appt-slot-filters__actions">
            <button class="btn btn-blue" type="submit">Show times</button>
            <a class="btn btn-outline" href="{{ route('appointments.browse') }}">Reset</a>
        </div>
    </form>

    <p class="appt-slot-legend" aria-hidden="true">
        <span><i class="appt-slot-dot"></i> Available</span><span><i class="appt-slot-dot appt-slot-dot--reserved"></i> Temporarily reserved</span><span><i class="appt-slot-dot appt-slot-dot--booked"></i> Booked</span>
    </p>

    @if ($slots->isEmpty())
        <div class="appt-slot-empty" role="status">
            <strong>No appointment times match these filters.</strong>
            <p>Try another date or doctor, or reset the filters to see every upcoming time.</p>
        </div>
    @else
        <div class="appt-slot-grid">
            @foreach ($slots as $slot)
                @php
                    $doctor = $slot->doctorProfile;
                    $option = $slot->consultationOption;
                    $state = $slot->booking_state;
                    $fee = (float) $option->fee;
                @endphp
                <article class="appt-slot-card appt-slot-card--{{ $state }}">
                    <header class="appt-slot-card__top">
                        <span class="appt-slot-avatar" aria-hidden="true">{{ strtoupper(substr($doctor->user->first_name ?: $doctor->user->name, 0, 1)) }}</span>
                        <div class="appt-slot-card__who">
                            <h2>{{ $doctor->professional_title }} {{ $doctor->user->name }}</h2>
                            <p class="appt-slot-card__sub">{{ $doctor->specialties->pluck('name')->join(', ') ?: $doctor->specialty }}</p>
                        </div>
                        <span class="appt-slot-tag appt-slot-tag--{{ $option->type }}">{{ $option->type === 'online' ? 'Online' : 'In-person' }}</span>
                    </header>

                    <div class="appt-slot-when">
                        <span class="appt-slot-when__date"><b>{{ $slot->localStartsAt()->format('j') }}</b><small>{{ $slot->localStartsAt()->format('M') }}</small></span>
                        <span class="appt-slot-when__text"><strong>{{ $slot->localStartsAt()->format('l') }}</strong><span>{{ $slot->localStartsAt()->format('g:i A') }} – {{ $slot->localEndsAt()->format('g:i A') }}</span></span>
                    </div>

                    <ul class="appt-slot-meta">
                        <li>{{ $option->duration_minutes }} min</li>
                        <li class="appt-slot-meta__fee">{{ $fee > 0 ? config('app.currency', 'PKR').' '.number_format($fee, 0) : 'Free' }}</li>
                        @if($option->type === 'in_person' && $slot->clinic_location)<li class="appt-slot-meta__place">{{ $slot->clinic_location }}</li>@endif
                    </ul>

                    <div class="appt-slot-card__foot">
                        <div class="appt-slot-row">
                            <span class="appt-slot-state appt-slot-state--{{ $state }}"><i class="appt-slot-dot appt-slot-dot--{{ $state }}" aria-hidden="true"></i>{{ $stateLabels[$state] ?? $state }}</span>
                        </div>
                        @if ($state === \App\Models\DoctorAppointmentSlot::STATE_AVAILABLE)
                            @auth
                                @if (auth()->user()->hasRole('parent'))
                                    <form method="POST" action="{{ route('appointments.store', $doctor) }}">
                                        @csrf
                                        <input type="hidden" name="consultation_option_id" value="{{ $option->id }}">
                                        <input type="hidden" name="starts_at" value="{{ $slot->localStartsAt()->format('Y-m-d\TH:i') }}">
                                        <input type="hidden" name="doctor_appointment_slot_id" value="{{ $slot->id }}">
                                        <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                        <button class="btn btn-blue" type="submit">Book this time</button>
                                    </form>
                                @else
                                    <p class="appt-slot-card__sub">Booking is available to parent accounts.</p>
                                @endif
                            @else
                                <a class="btn btn-blue" href="{{ route('login') }}">Log in to book</a>
                            @endauth
                        @elseif ($state === \App\Models\DoctorAppointmentSlot::STATE_RESERVED)
                            <p class="appt-slot-card__sub">Another parent is completing this booking. If they do not finish in time, it becomes available again.</p>
                        @else
                            <p class="appt-slot-card__sub">This time has been booked.</p>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        <div class="appt-slot-pager">{{ $slots->links() }}</div>
    @endif
</div>
@endsection
