{{-- One booking on the "Your appointments" page. Expects: $appointment --}}
@php($payment = $appointment->payments->first())
<article class="appointment-history-card">
    <div class="appointment-history-card__main">
        <h3>{{ $appointment->doctorProfile->professional_title }} {{ $appointment->doctorProfile->user->name }}</h3>
        <p>{{ $appointment->localStartsAt()->format('D, M j, Y · g:i A') }} ({{ $appointment->timezone }}) · LS-APT-{{ $appointment->id }}</p>
        <p class="appointment-history-card__meta">
            <span class="status-badge status-{{ $appointment->status }}">{{ ucfirst(str_replace('_', ' ', $appointment->status)) }}</span>
            <span>{{ $appointment->consultation_type === 'online' ? 'Online' : 'In person' }}</span>
            <span>Payment: {{ $payment?->status ? ucfirst(str_replace('_', ' ', $payment->status)) : 'Not required' }}</span>
        </p>
        @if($appointment->status === \App\Models\Appointment::PENDING_CANCELLATION)
            <p>Your cancellation request is awaiting review. The appointment stays scheduled until a decision is recorded.</p>
        @elseif($appointment->consultation_type === 'in_person' && $appointment->starts_at->isFuture() && ($appointment->doctorSlot?->clinic_location || $appointment->doctorProfile->workplace_address))
            <p>Location: {{ $appointment->doctorSlot?->clinic_location ?: $appointment->doctorProfile->workplace_address }}</p>
        @endif
    </div>
    <div class="appointment-history-card__actions">
        @if(in_array($appointment->status, [\App\Models\Appointment::CONFIRMED, \App\Models\Appointment::RESCHEDULED], true) && $appointment->consultation_type === 'online' && $appointment->meeting_link && $appointment->ends_at->isFuture() && (! $payment || $payment->status === \App\Models\PaymentTransaction::PAID))
            <a class="btn btn-blue btn-small" href="{{ $appointment->meeting_link }}" target="_blank" rel="noopener noreferrer">Join meeting</a>
        @endif
        <a class="btn btn-outline btn-small" href="{{ route('appointments.show', $appointment) }}">View details</a>
        @if($appointment->prescription?->status === \App\Models\AppointmentPrescription::PUBLISHED)
            <a class="btn btn-outline btn-small" href="{{ route('prescriptions.show', $appointment) }}">Prescription</a>
        @endif
    </div>
</article>
