@extends('layouts.dashboard')

@section('title', 'Consultation history')
@section('heading', 'Consultation History')

@section('dashboard-content')
@include('partials.consultation-history-tabs', ['active' => 'upcoming'])

<section class="doctor-panel appointment-history-panel" aria-labelledby="attention-title">
    <div class="panel-heading">
        <div><h2 id="attention-title">Needs your attention</h2><p class="muted">Bookings waiting for payment, confirmation or a cancellation decision.</p></div>
        <span class="count-pill">{{ $attention->total() }}</span>
    </div>
    @forelse($attention as $appointment)
        @php($payment = $appointment->payments->first())
        <article class="appointment-history-card">
            <div class="appointment-history-card__main">
                <h3>{{ $appointment->doctorProfile->professional_title }} {{ $appointment->doctorProfile->user->name }}</h3>
                <p>{{ $appointment->localStartsAt()->format('D, M j, Y · g:i A') }} ({{ $appointment->timezone }}) · LS-APT-{{ $appointment->id }}</p>
                <p class="appointment-history-card__meta">
                    <span class="status-badge status-{{ $appointment->status }}">{{ ucfirst(str_replace('_', ' ', $appointment->status)) }}</span>
                    <span>{{ ucfirst(str_replace('_', ' ', $appointment->consultation_type)) }}</span>
                    <span>Payment: {{ $payment?->status ? ucfirst(str_replace('_', ' ', $payment->status)) : 'Not required' }}</span>
                </p>
                @if($appointment->status === \App\Models\Appointment::PENDING_CANCELLATION)
                    <p class="muted">Your cancellation request is awaiting review. The appointment stays scheduled until a decision is recorded.</p>
                @endif
            </div>
            <div class="appointment-history-card__actions">
                <a class="btn btn-blue btn-small" href="{{ route('appointments.show', $appointment) }}">View details</a>
            </div>
        </article>
    @empty
        <p class="empty-note">Nothing needs your attention right now.</p>
    @endforelse
    {{ $attention->links() }}
</section>

<section class="doctor-panel appointment-history-panel" aria-labelledby="upcoming-title">
    <div class="panel-heading">
        <div><h2 id="upcoming-title">Upcoming appointments</h2><p class="muted">Confirmed appointments, soonest first.</p></div>
        <a class="btn btn-outline btn-small" href="{{ route('doctors.index') }}">Book an appointment</a>
    </div>
    @forelse($appointments as $appointment)
        @php($payment = $appointment->payments->first())
        <article class="appointment-history-card">
            <div class="appointment-history-card__main">
                <h3>{{ $appointment->doctorProfile->professional_title }} {{ $appointment->doctorProfile->user->name }}</h3>
                <p>{{ $appointment->localStartsAt()->format('D, M j, Y · g:i A') }} ({{ $appointment->timezone }}) · LS-APT-{{ $appointment->id }}</p>
                <p class="appointment-history-card__meta">
                    <span class="status-badge status-{{ $appointment->status }}">{{ ucfirst(str_replace('_', ' ', $appointment->status)) }}</span>
                    <span>{{ ucfirst(str_replace('_', ' ', $appointment->consultation_type)) }}</span>
                    <span>Payment: {{ $payment?->status ? ucfirst(str_replace('_', ' ', $payment->status)) : 'Not required' }}</span>
                </p>
                @if($appointment->consultation_type === 'in_person' && ($appointment->doctorSlot?->clinic_location || $appointment->doctorProfile->workplace_address))
                    <p class="muted">Location: {{ $appointment->doctorSlot?->clinic_location ?: $appointment->doctorProfile->workplace_address }}</p>
                @endif
            </div>
            <div class="appointment-history-card__actions">
                @if($appointment->consultation_type === 'online' && $appointment->meeting_link && (! $payment || $payment->status === \App\Models\PaymentTransaction::PAID))
                    <a class="btn btn-blue btn-small" href="{{ $appointment->meeting_link }}" target="_blank" rel="noopener noreferrer">Join meeting</a>
                @endif
                <a class="btn btn-outline btn-small" href="{{ route('appointments.show', $appointment) }}">View details</a>
            </div>
        </article>
    @empty
        <div class="appointment-history-empty">
            <h3>No upcoming appointments</h3>
            <p>When you book a consultation it will appear here.</p>
            <a class="btn btn-blue btn-small" href="{{ route('doctors.index') }}">Find a professional</a>
        </div>
    @endforelse
    {{ $appointments->links() }}
</section>
@endsection
