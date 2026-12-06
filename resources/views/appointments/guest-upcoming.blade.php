@extends('layouts.public')

@section('title', 'Upcoming appointments')
@section('body_class', 'care-page appointments-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/care.css') }}">
@endpush

@section('content')
<section class="page-header">
    <div class="container page-header__inner">
        <div>
            <h1>Your appointments</h1>
            <p>Upcoming consultations, payment updates and meeting details, all in one place.</p>
        </div>
    </div>
</section>

<section class="care-body care-lift">
    <div class="container">
        <div class="appt-guest">
            <div class="appt-guest__copy">
                <span class="appt-guest__lock" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><circle cx="12" cy="15" r="1"/></svg>
                    A private space
                </span>
                <h2>Log in to see your appointments</h2>
                <p>Your bookings, payment updates and consultation details are visible only to you.</p>
                <div class="appt-guest__actions">
                    <a class="care-btn care-btn--primary" href="{{ route('appointments.login') }}">Log in to view appointments</a>
                    <a class="care-btn care-btn--outline" href="{{ route('doctors.index') }}">Find a professional</a>
                </div>
                <p class="appt-guest__note">New to Little Steps? <a href="{{ route('register') }}">Create a parent account</a> to book and manage appointments.</p>
            </div>

            <div class="appt-guest__preview" aria-hidden="true">
                <span class="appt-guest__tag">Example of what you will see</span>
                <div class="appt-sample">
                    <span class="appt-sample__date"><b>12</b><small>Dec</small></span>
                    <span class="appt-sample__text"><strong>Online consultation</strong><small>10:00 AM · 30 min · Meeting link ready</small></span>
                    <span class="appt-sample__badge">Confirmed</span>
                </div>
                <div class="appt-sample">
                    <span class="appt-sample__date"><b>15</b><small>Dec</small></span>
                    <span class="appt-sample__text"><strong>In-person visit</strong><small>4:30 PM · Clinic address and check-in code</small></span>
                    <span class="appt-sample__badge appt-sample__badge--amber">Awaiting payment</span>
                </div>
                <div class="appt-sample appt-sample--faded">
                    <span class="appt-sample__date"><b>20</b><small>Dec</small></span>
                    <span class="appt-sample__text"><strong>Follow-up</strong><small>Receipt and prescription available</small></span>
                    <span class="appt-sample__badge">Completed</span>
                </div>
            </div>
        </div>

        <div class="care-trust-grid">
            <article class="care-trust-card">
                <span class="care-trust-card__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4.5 6v5.4c0 4.7 3.2 8.1 7.5 9.6 4.3-1.5 7.5-4.9 7.5-9.6V6L12 3Z"/><path d="m8.7 12.2 2.1 2.1 4.5-4.5"/></svg>
                </span>
                <h3>Private by design</h3>
                <p>Only you can see your bookings, payment progress, and consultation details.</p>
            </article>
            <article class="care-trust-card">
                <span class="care-trust-card__icon is-amber" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                </span>
                <h3>Everything in one place</h3>
                <p>Check upcoming times, meeting links, and any appointment that needs attention.</p>
            </article>
            <article class="care-trust-card">
                <span class="care-trust-card__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.7"/></svg>
                </span>
                <h3>Care close to home</h3>
                <p>Find verified professionals for online consultations or in-person visits.</p>
            </article>
        </div>
    </div>
</section>
@endsection
