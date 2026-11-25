@extends('layouts.dashboard')

@section('title', 'Doctors consulted')
@section('heading', 'Doctors consulted')

@section('dashboard-content')
<section class="doctor-panel appointment-history-panel doctors-consulted-panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Your care</span><h2>Consultation history by doctor</h2></div>
        <a class="btn btn-outline btn-small" href="{{ route('appointments.history') }}">Appointment history</a>
    </div>

    @forelse($appointments as $appointment)
        <article class="appointment-history-card">
            <div class="appointment-history-card__main">
                <span class="eyebrow">Completed consultation</span>
                <h3>{{ $appointment->doctorProfile->professional_title }} {{ $appointment->doctorProfile->user->name }}</h3>
                <p>{{ $appointment->localStartsAt()->format('F j, Y') }} ({{ $appointment->timezone }})</p>
                <p class="appointment-history-card__meta">{{ ucfirst(str_replace('_', ' ', $appointment->consultation_type)) }}</p>
            </div>
            <div class="appointment-history-card__actions">
                <a class="btn btn-outline btn-small" href="{{ route('appointments.show', $appointment) }}">View appointment</a>
            </div>
        </article>
    @empty
        <div class="appointment-history-empty">
            <h3>No completed consultations yet</h3>
            <p>Doctors you have consulted will appear here after an appointment is completed.</p>
            <a class="btn btn-blue btn-small" href="{{ route('doctors.index') }}">Browse professionals</a>
        </div>
    @endforelse

    {{ $appointments->links() }}
</section>
@endsection
