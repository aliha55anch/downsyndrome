<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Payment receipt | Little Steps</title><link rel="stylesheet" href="{{ asset('assets/css/style.css') }}"><link rel="stylesheet" href="{{ asset('assets/css/interface.css') }}"><style>@media print{.no-print{display:none}.lms-body{background:white}.doctor-panel{box-shadow:none}}</style><link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}"></head><body class="lms-body"><main class="container section"><section class="doctor-panel receipt-sheet">
    <p class="receipt-brand">Little Steps · Payment receipt</p>
    <h1>Receipt #{{ $payment->id }}</h1>
    <dl class="receipt-rows">
        <div><dt>Status</dt><dd>Paid</dd></div>
        <div><dt>Payment date</dt><dd>{{ $payment->paid_at?->setTimezone($appointment->timezone)->format('F j, Y g:i A') }} ({{ $appointment->timezone }})</dd></div>
        <div><dt>Total paid</dt><dd><strong>{{ $payment->currency }} {{ number_format($payment->amount_minor / 100, 2) }}</strong></dd></div>
        @if($payment->provider_reference)<div><dt>Payment reference</dt><dd>{{ $payment->provider_reference }}</dd></div>@endif
        <div><dt>Appointment reference</dt><dd>LS-APT-{{ $appointment->id }}</dd></div>
        <div><dt>Patient</dt><dd>{{ $appointment->patient->name }}</dd></div>
        <div><dt>Doctor</dt><dd>{{ $appointment->doctorProfile->professional_title }} {{ $appointment->doctorProfile->user->name }}</dd></div>
        <div><dt>Consultation</dt><dd>{{ $appointment->consultation_type === 'online' ? 'Online consultation' : 'In-person visit' }}</dd></div>
        <div><dt>Appointment</dt><dd>{{ $appointment->localStartsAt()->format('l, F j, Y · g:i A') }} ({{ $appointment->timezone }})</dd></div>
    </dl>
    @include('appointments._visit-card', ['appointment' => $appointment, 'audience' => 'patient'])
    <button class="btn btn-blue no-print" onclick="window.print()">Print / Save as PDF</button> <a class="btn btn-outline no-print" href="{{ route('appointments.show', $appointment) }}">View appointment</a> <a class="btn btn-outline no-print" href="{{ route('payments.history') }}">Payment history</a>
</section></main></body></html>
