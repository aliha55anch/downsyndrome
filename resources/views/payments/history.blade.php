@extends('layouts.dashboard')

@section('title', 'Payment history')
@section('heading', 'Payment history')

@section('dashboard-content')
<section class="doctor-panel appointment-history-panel payment-history-panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Your care</span><h2>Appointment payments</h2></div>
        <a class="btn btn-outline btn-small" href="{{ route('appointments.history') }}">Appointment history</a>
    </div>

    @forelse($payments as $payment)
        <article class="payment-history-card">
            <div class="payment-history-card__main">
                <span class="eyebrow">Payment #{{ $payment->id }}</span>
                <h3>{{ $payment->payable?->doctorProfile?->professional_title }} {{ $payment->payable?->doctorProfile?->user?->name ?? 'Appointment' }}</h3>
                <p>{{ $payment->paid_at?->format('M j, Y g:i A') ?? 'Not paid yet' }}</p>
                @if($payment->provider_reference)<small>Payment reference: {{ $payment->provider_reference }}</small>@endif
            </div>
            <div class="payment-history-card__summary">
                <strong>{{ $payment->currency }} {{ number_format($payment->amount_minor / 100, 2) }}</strong>
                <span class="payment-history-status status-{{ $payment->status }}">{{ ucfirst(str_replace('_', ' ', $payment->status)) }}</span>
                @if($payment->status === \App\Models\PaymentTransaction::PAID)
                    <a class="btn btn-outline btn-small" href="{{ route('payments.receipt', $payment) }}">View receipt</a>
                @endif
            </div>
        </article>
    @empty
        <div class="appointment-history-empty">
            <h3>No payment transactions yet</h3>
            <p>Payments for your appointments will appear here when available.</p>
            <a class="btn btn-outline btn-small" href="{{ route('appointments.history') }}">View appointment history</a>
        </div>
    @endforelse

    {{ $payments->links() }}
</section>
@endsection
