@extends('layouts.public')

@section('title', 'Find an available seat')
@section('body_class', 'care-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/care.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/seats.css') }}">
@endpush

@section('content')
<div class="container seat-page">
    <div class="seat-head">
        <span class="seat-eyebrow">Book an appointment</span>
        <h1>Find an available seat</h1>
        <p>Pick a time with an approved doctor. Your seat is held for {{ config('services.appointments.payment_window_minutes', 3) }} minutes while you pay.</p>
    </div>

    @if (session('status'))<div class="site-feedback site-feedback--success" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="site-feedback site-feedback--error" role="alert">{{ $errors->first() }}</div>@endif

    <form method="GET" action="{{ route('appointments.browse') }}" class="seat-filters" aria-label="Filter seats">
        <div class="seat-filters__fields">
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
            <label for="f-seats">Seats available</label>
            <select id="f-seats" name="seats">@foreach ([1 => 'Any', 2 => '2 or more', 3 => '3 or more', 5 => '5 or more', 10 => '10 or more'] as $n => $label)<option value="{{ $n }}" @selected((int) ($filters['seats'] ?? 1) === $n)>{{ $label }}</option>@endforeach</select>
        </div>
        <div>
            <label for="f-type">Consultation</label>
            <select id="f-type" name="type"><option value="">Online or in-person</option><option value="online" @selected(($filters['type'] ?? '') === 'online')>Online</option><option value="in_person" @selected(($filters['type'] ?? '') === 'in_person')>In-person</option></select>
        </div>
        </div>
        <div class="seat-filters__actions">
            <button class="btn btn-blue" type="submit">Show seats</button>
            <a class="btn btn-outline" href="{{ route('appointments.browse') }}">Reset</a>
        </div>
    </form>

    <p class="seat-legend" aria-hidden="true">
        <span><i class="seat-dot"></i> Available</span><span><i class="seat-dot seat-dot--taken"></i> Taken</span>
    </p>

    @if ($slots->isEmpty())
        <div class="seat-empty" role="status">
            <strong>No seats match these filters.</strong>
            <p>Try another date or doctor, or reset the filters to see every open seat.</p>
        </div>
    @else
        <div class="seat-grid">
            @foreach ($slots as $slot)
                @php
                    $doctor = $slot->doctorProfile;
                    $option = $slot->consultationOption;
                    $left = (int) $slot->seats_left;
                    $fee = (float) $option->fee;
                @endphp
                <article class="seat-card">
                    <header class="seat-card__top">
                        <span class="seat-avatar" aria-hidden="true">{{ strtoupper(substr($doctor->user->first_name ?: $doctor->user->name, 0, 1)) }}</span>
                        <div class="seat-card__who">
                            <h2>{{ $doctor->professional_title }} {{ $doctor->user->name }}</h2>
                            <p class="seat-card__sub">{{ $doctor->specialties->pluck('name')->join(', ') ?: $doctor->specialty }}</p>
                        </div>
                        <span class="seat-tag seat-tag--{{ $option->type }}">{{ $option->type === 'online' ? 'Online' : 'In-person' }}</span>
                    </header>

                    <div class="seat-when">
                        <span class="seat-when__date"><b>{{ $slot->localStartsAt()->format('j') }}</b><small>{{ $slot->localStartsAt()->format('M') }}</small></span>
                        <span class="seat-when__text"><strong>{{ $slot->localStartsAt()->format('l') }}</strong><span>{{ $slot->localStartsAt()->format('g:i A') }} – {{ $slot->localEndsAt()->format('g:i A') }}</span></span>
                    </div>

                    <ul class="seat-meta">
                        <li>{{ $option->duration_minutes }} min</li>
                        <li class="seat-meta__fee">{{ $fee > 0 ? config('app.currency', 'PKR').' '.number_format($fee, 0) : 'Free' }}</li>
                        @if($option->type === 'in_person' && $slot->clinic_location)<li class="seat-meta__place">{{ $slot->clinic_location }}</li>@endif
                    </ul>

                    <div class="seat-card__foot">
                        <div class="seat-row">
                            <span class="seat-dots" aria-hidden="true">@for ($i = 1; $i <= min($slot->seats, 12); $i++)<i class="seat-dot {{ $i > $left ? 'seat-dot--taken' : '' }}"></i>@endfor</span>
                            <span class="seat-count {{ $left <= 1 ? 'seat-count--low' : '' }}">{{ $left === 1 ? 'Last seat' : $left.' seats left' }} <span class="muted">of {{ $slot->seats }}</span></span>
                        </div>
                        @auth
                            @if (auth()->user()->hasRole('parent'))
                                <form method="POST" action="{{ route('appointments.store', $doctor) }}">
                                    @csrf
                                    <input type="hidden" name="consultation_option_id" value="{{ $option->id }}">
                                    <input type="hidden" name="starts_at" value="{{ $slot->localStartsAt()->format('Y-m-d\TH:i') }}">
                                    <input type="hidden" name="doctor_appointment_slot_id" value="{{ $slot->id }}">
                                    <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                    <button class="btn btn-blue" type="submit">Book a seat</button>
                                </form>
                            @else
                                <p class="seat-card__sub">Booking is available to parent accounts.</p>
                            @endif
                        @else
                            <a class="btn btn-blue" href="{{ route('login') }}">Log in to book</a>
                        @endauth
                    </div>
                </article>
            @endforeach
        </div>
        <div class="seat-pager">{{ $slots->links() }}</div>
    @endif
</div>
@endsection
