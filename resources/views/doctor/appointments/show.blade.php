@extends('layouts.doctor')
@section('title','Appointment details')
@section('heading','Appointment details')
@section('doctor-content')
@php
    $payment = $appointment->payments->first();
    $paid = ! $payment || $payment->status === \App\Models\PaymentTransaction::PAID;
    $active = in_array($appointment->status, [\App\Models\Appointment::CONFIRMED, \App\Models\Appointment::RESCHEDULED], true);
    $upcoming = $appointment->startsAtUtc()->greaterThan(now('UTC'));
@endphp
<div class="appt-detail">
    <section class="doctor-panel">
        <header class="appt-detail__head">
            <h2>{{ $appointment->localStartsAt()->format('l, F j, Y · g:i A') }}</h2>
            <p>{{ $appointment->patient->name }} · {{ ucfirst(str_replace('_',' ',$appointment->consultation_type)) }} · {{ $appointment->duration_minutes }} minutes · {{ $appointment->timezone }}</p>
            <ul class="appt-detail__chips">
                <li>{{ ucfirst(str_replace('_',' ',$appointment->status)) }}</li>
                <li>Payment: {{ str_replace('_',' ',$payment?->status ?? 'not required') }}</li>
            </ul>
        </header>
        @if($paid)@include('appointments._visit-card', ['appointment' => $appointment, 'audience' => 'doctor'])@endif
    </section>

    @if($appointment->cancellationRequest?->status === \App\Models\AppointmentCancellationRequest::PENDING)
        <section class="doctor-panel appt-detail__alert">
            <h3>Patient cancellation request</h3>
            <p>{{ $appointment->cancellationRequest->reason }}</p>
            <p>Estimated refund: <strong>{{ $payment?->currency ?? config('app.currency', 'PKR') }} {{ number_format($appointment->cancellationRequest->refund_amount_minor / 100, 2) }}</strong></p>
            <form method="POST" action="{{ route('doctor.appointments.cancellation-review',$appointment) }}">
                @csrf @method('PATCH')
                <label for="response">Response</label>
                <textarea id="response" name="response" rows="3" maxlength="1000"></textarea>
                <div class="appt-detail__actions">
                    <button class="btn btn-blue" name="decision" value="approve">Approve</button>
                    <button class="btn btn-outline" name="decision" value="reject">Decline</button>
                </div>
            </form>
        </section>
    @endif

    @if($active)
        @if($appointment->consultation_type === 'online')
            <section class="doctor-panel">
                <h3>Meeting link</h3>
                <p class="appt-detail__help">Paste a Google Meet or Zoom link starting with https://. The parent sees it only on their confirmed appointment.</p>
                <form method="POST" action="{{ route('doctor.appointments.meeting-link',$appointment) }}">
                    @csrf @method('PUT')
                    <label for="meeting_link">Google Meet or Zoom link</label>
                    <input id="meeting_link" name="meeting_link" type="url" inputmode="url" maxlength="2048" placeholder="https://..." value="{{ old('meeting_link',$appointment->meeting_link) }}">
                    <div class="appt-detail__actions">
                        <button class="btn btn-blue">Save meeting link</button>
                        @if($appointment->meeting_link)<button class="btn btn-outline" name="meeting_link" value="" formnovalidate>Remove link</button>@endif
                    </div>
                </form>
            </section>
        @endif

        <section class="doctor-panel">
            <h3>After the appointment</h3>
            @if($upcoming)
                <p class="appt-detail__help">You can mark the visit once the scheduled start time has passed.</p>
            @else
                <form method="POST" action="{{ route('doctor.appointments.update',$appointment) }}">
                    @csrf @method('PATCH')
                    <label for="status">How did the visit go?</label>
                    <select id="status" name="status"><option value="completed">Completed</option><option value="no_show">No show</option></select>
                    <div class="appt-detail__actions"><button class="btn btn-blue">Save status</button></div>
                </form>
            @endif
        </section>

        @if($upcoming)
            <div class="appt-detail__pair">
                <section class="doctor-panel">
                    <h3>Reschedule appointment</h3>
                    <p class="appt-detail__help">Choose a time within your published availability. Conflicts are checked before saving.</p>
                    <form method="POST" action="{{ route('doctor.appointments.reschedule',$appointment) }}">@csrf
                        <label for="doctor-reschedule-start">New local time ({{ $appointment->timezone }})</label>
                        <input id="doctor-reschedule-start" type="datetime-local" name="starts_at" required>
                        <div class="appt-detail__actions"><button class="btn btn-outline">Reschedule and notify patient</button></div>
                    </form>
                </section>
                <section class="doctor-panel">
                    <h3>Cancel appointment</h3>
                    <p class="appt-detail__help">This releases the time for other patients.</p>
                    <form method="POST" action="{{ route('doctor.appointments.cancel',$appointment) }}">@csrf
                        <label for="doctor-cancel-reason">Reason for cancellation</label>
                        <textarea id="doctor-cancel-reason" name="reason" rows="3" minlength="5" maxlength="1000" required></textarea>
                        <div class="appt-detail__actions"><button class="btn btn-outline" type="submit">Cancel and release time</button></div>
                    </form>
                </section>
            </div>
        @endif
    @endif

    @if($appointment->status === \App\Models\Appointment::COMPLETED)
        <section class="doctor-panel">
            <h3>Digital prescription</h3>
            <div class="appt-detail__actions">
                @if($appointment->prescription?->status === \App\Models\AppointmentPrescription::PUBLISHED)
                    <a class="btn btn-outline" href="{{ route('doctor.prescriptions.show',$appointment) }}">View published prescription</a>
                @else
                    <a class="btn btn-blue" href="{{ route('doctor.appointments.prescription.edit',$appointment) }}">Write prescription</a>
                @endif
            </div>
        </section>
    @endif
</div>
@endsection
