@extends('layouts.public')

@section('title', 'Patient booking only')
@section('body_class', 'care-page booking-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/care.css') }}">
@endpush

@section('content')
<section class="page-header">
    <div class="container page-header__inner">
        <div><h1>Appointment booking</h1></div>
    </div>
</section>

<div class="bk-main">
    <div class="container bk-layout">
        <div class="bk-content">
            <section class="bk-panel">
                <div class="bk-panel__head">
                    <div>
                        <span class="care-kicker">Patient booking only</span>
                        <h2>Appointment booking is for patients</h2>
                        <p>Appointment booking is available only to patient accounts. You can still browse this public profile: <strong>{{ $profile->professional_title }} {{ $profile->user->name }}</strong>.</p>
                    </div>
                </div>
                <div class="bk-restricted-actions">
                    <a class="care-btn care-btn--primary" href="{{ route('doctor.dashboard') }}">Back to Doctor Dashboard</a>
                    <a class="care-btn care-btn--outline" href="{{ route('doctors.index') }}">Browse doctors</a>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
