@extends('layouts.public')

@section('title', 'Complete your payment')
@section('body_class', 'care-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/care.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/seats.css') }}">
@endpush

@php
    $holding = $appointment->status === \App\Models\Appointment::PENDING_PAYMENT && $appointment->holdExpiresAtUtc()?->isFuture();
    $window = max(1, (int) config('services.appointments.payment_window_minutes', 3)) * 60;
    $remaining = $holding ? max(0, (int) ceil(now('UTC')->floatDiffInSeconds($appointment->holdExpiresAtUtc(), false))) : 0;
    $slot = $appointment->doctorSlot;
    $paid = $payment?->status === \App\Models\PaymentTransaction::PAID;
    $released = ! $holding && $appointment->events->contains('event_type', 'payment_abandoned_seat_released');
@endphp

@section('content')
<div class="container seat-page">
<div class="pay-wrap">
    <section class="pay-card" aria-labelledby="pay-title">
        <h1 id="pay-title">{{ $holding ? 'Complete your payment' : 'Seat not confirmed' }}</h1>
        <p class="seat-card__sub">{{ $appointment->doctorProfile->professional_title }} {{ $appointment->doctorProfile->user->name }}</p>

        <dl class="pay-summary">
            <div><dt>Date</dt><dd>{{ $appointment->localStartsAt()->format('D, M j, Y') }}</dd></div>
            <div><dt>Time</dt><dd>{{ $appointment->localStartsAt()->format('g:i A') }} – {{ $appointment->localEndsAt()->format('g:i A') }}</dd></div>
            <div><dt>Consultation</dt><dd>{{ $appointment->consultation_type === 'online' ? 'Online' : 'In-person' }}</dd></div>
            <div><dt>Amount</dt><dd>{{ $appointment->currency }} {{ number_format($appointment->amount_minor / 100, 2) }}</dd></div>
        </dl>

        @if ($holding)
            @if ($slot)
                <p class="seat-row"><span class="seat-dots" aria-label="Your seat is highlighted">@for ($i = 1; $i <= min($slot->seats, 12); $i++)<i class="seat-dot {{ $i === 1 ? 'seat-dot--yours' : 'seat-dot--taken' }}"></i>@endfor</span><span class="seat-count">Your seat is reserved</span></p>
            @endif
            <div class="pay-timer" id="pay-timer" role="timer" aria-live="off" data-remaining="{{ $remaining }}" data-window="{{ $window }}" data-status-url="{{ route('appointments.pay.status', $appointment) }}">
                <span class="pay-timer__label">Time left to pay</span>
                <span class="pay-timer__clock" id="pay-clock">{{ sprintf('%d:%02d', intdiv($remaining, 60), $remaining % 60) }}</span>
                <div class="pay-bar" aria-hidden="true"><span id="pay-bar" style="width: {{ round(($remaining / $window) * 100) }}%"></span></div>
            </div>
            <div class="pay-actions" id="pay-actions">
                @if ($payment?->checkout_url)
                    <a class="btn btn-blue" href="{{ $payment->checkout_url }}" id="pay-now">Pay securely with Safepay</a>
                @else
                    <form method="POST" action="{{ route('appointments.payment.retry', $appointment) }}">@csrf<button class="btn btn-blue" type="submit">Pay securely with Safepay</button></form>
                @endif
                <form method="POST" action="{{ route('appointments.pay.release', $appointment) }}" onsubmit="return confirm('Give this seat back?')">@csrf<button class="btn btn-outline" type="submit">Cancel and release seat</button></form>
            </div>
            <p class="pay-note">Pay as a guest on Safepay; saving your card and creating a Safepay password are optional. Your appointment is confirmed only after payment is verified. If the timer reaches zero, the seat is released.</p>
        @else
            <div class="pay-result {{ $released ? 'pay-result--released' : (in_array($payment?->status, ['failed', 'cancelled'], true) ? 'pay-result--failed' : 'pay-result--timeout') }}" role="alert">
                @if ($released)
                    <strong>You gave this seat back.</strong> If you already submitted a payment, check payment history before paying again.
                @elseif (in_array($payment?->status, ['failed', 'cancelled'], true))
                    <strong>The payment did not go through.</strong> The seat was released and no appointment was booked.
                @else
                    <strong>Time ran out.</strong> The {{ $window / 60 }}-minute payment window ended, so the seat was released and nothing was booked.
                @endif
            </div>
            <div class="pay-actions">
                <a class="btn btn-blue" href="{{ route('appointments.browse', ['doctor' => $appointment->doctor_profile_id]) }}">Choose a seat again</a>
                <a class="btn btn-outline" href="{{ route('appointments.history') }}">Appointment history</a>
            </div>
        @endif
    </section>
</div>
</div>

@if ($holding)
<script>
(() => {
    const timer = document.getElementById('pay-timer');
    const clock = document.getElementById('pay-clock');
    const bar = document.getElementById('pay-bar');
    const windowSeconds = Number(timer.dataset.window);
    // The server sent the remaining time; the browser only counts it down for display.
    let endsAt = Date.now() + Number(timer.dataset.remaining) * 1000;
    let checking = false;

    function render() {
        const left = Math.max(0, Math.ceil((endsAt - Date.now()) / 1000));
        clock.textContent = Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
        bar.style.width = Math.min(100, (left / windowSeconds) * 100) + '%';
        timer.classList.toggle('is-low', left <= 30 && left > 0);
        if (left <= 0) { timer.classList.add('is-over'); check(); }
    }
    async function check() {
        if (checking) return; checking = true;
        try {
            const data = await (await fetch(timer.dataset.statusUrl, {headers: {'Accept': 'application/json'}})).json();
            if (data.status !== 'pending_payment') { location.reload(); return; }
            endsAt = Date.now() + data.remaining_seconds * 1000; // keep in step with the server clock
        } catch (e) { /* try again on the next tick */ }
        checking = false;
    }
    setInterval(render, 1000);
    setInterval(check, 5000); // notices a successful payment or a server-side release
    render();
})();
</script>
@endif
@endsection
