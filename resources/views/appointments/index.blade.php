@extends('layouts.public')

@section('title', 'Your appointments')
@section('body_class', 'care-page appointments-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/care.css') }}">
@endpush

@section('content')
<section class="page-header">
    <div class="container page-header__inner">
        <div>
            <h1>Your appointments</h1>
            <p>Your upcoming and previously booked consultations.</p>
        </div>
        <a class="btn btn-blue" href="{{ route('doctors.index') }}">Book an appointment</a>
    </div>
</section>

<section class="container appt-mine">
    @if($attention->total())
        <section class="appt-mine__group" aria-labelledby="attention-title">
            <h2 id="attention-title">Needs your attention</h2>
            <p class="muted">Waiting for payment, confirmation or a cancellation decision.</p>
            @foreach($attention as $appointment)
                @include('appointments._card')
            @endforeach
            {{ $attention->links() }}
        </section>
    @endif

    <section class="appt-mine__group" aria-labelledby="upcoming-title">
        <h2 id="upcoming-title">Upcoming appointments</h2>
        @forelse($appointments as $appointment)
            @include('appointments._card')
        @empty
            <div class="appointment-history-empty">
                <h3>No upcoming appointments</h3>
                <p>When you book a consultation it will appear here.</p>
                <a class="btn btn-blue btn-small" href="{{ route('doctors.index') }}">Find a professional</a>
            </div>
        @endforelse
        {{ $appointments->links() }}
    </section>

    <section class="appt-mine__group" aria-labelledby="previous-title">
        <h2 id="previous-title">Previously booked</h2>
        @forelse($previous as $appointment)
            @include('appointments._card')
        @empty
            <p class="muted">You have no earlier appointments yet.</p>
        @endforelse
    </section>

    <div class="appt-mine__history">
        <div>
            <h2>Appointment history</h2>
            <p class="muted">Every booking with filters, payments, prescriptions and the doctors you have consulted, in your dashboard.</p>
        </div>
        <a class="btn btn-outline" href="{{ route('appointments.history') }}">Appointment History</a>
    </div>
</section>
@endsection
