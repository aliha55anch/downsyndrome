@php
    /** @var \App\Models\Appointment $appointment */
    $forDoctor = ($audience ?? 'patient') === 'doctor';
    $live = in_array($appointment->status, [\App\Models\Appointment::CONFIRMED, \App\Models\Appointment::RESCHEDULED, \App\Models\Appointment::PENDING_CANCELLATION], true);
    $inPerson = $appointment->consultation_type === 'in_person';
@endphp
@if($live)
    <div class="visit-card visit-card--{{ $inPerson ? 'clinic' : 'online' }}">
        @if($inPerson)
            <div class="visit-card__code">
                <span class="visit-card__label">{{ $forDoctor ? 'Patient check-in code' : 'Your check-in code' }}</span>
                <strong>{{ $appointment->check_in_code }}</strong>
                <small>{{ $forDoctor ? 'Match this code when '.($appointment->patient?->name ?? 'the patient').' arrives at the clinic.' : 'Show this code at the clinic so the doctor can match your booking.' }}</small>
            </div>
            <dl class="visit-card__rows">
                @if($forDoctor)<div><dt>Booked by</dt><dd>{{ $appointment->patient?->name ?? 'Patient' }}</dd></div>@endif
                <div><dt>Clinic address</dt><dd>{{ $appointment->clinicAddress() ?? 'Address not set' }}</dd></div>
                <div><dt>Date and time</dt><dd>{{ $appointment->localStartsAt()->format('l, F j, Y · g:i A') }}–{{ $appointment->localEndsAt()->format('g:i A') }}</dd></div>
            </dl>
        @else
            <dl class="visit-card__rows">
                @if($forDoctor)<div><dt>Booked by</dt><dd>{{ $appointment->patient?->name ?? 'Patient' }}</dd></div>@endif
                <div><dt>Date and time</dt><dd>{{ $appointment->localStartsAt()->format('l, F j, Y · g:i A') }}–{{ $appointment->localEndsAt()->format('g:i A') }}</dd></div>
                <div><dt>Meeting link</dt><dd>@if($appointment->meeting_link)<a href="{{ $appointment->meeting_link }}" target="_blank" rel="noopener noreferrer">{{ $appointment->meeting_link }}</a>@else Not added yet @endif</dd></div>
            </dl>
            @if($appointment->meeting_link)<a class="btn btn-blue btn-small" href="{{ $appointment->meeting_link }}" target="_blank" rel="noopener noreferrer">Join consultation</a>@endif
        @endif
    </div>
@endif
