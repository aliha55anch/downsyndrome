@extends('layouts.admin')
@section('title','Refund management')
@section('content')
@include('admin.partials.consultation-tabs', ['active' => 'refunds'])

@php
    $statusLabels = ['pending_review' => 'Pending review', 'processing' => 'Processing', 'succeeded' => 'Succeeded', 'failed' => 'Failed', 'rejected' => 'Rejected'];
    $money = fn (int $minor, string $currency) => $currency.' '.number_format($minor / 100, 2);
    $when = fn ($date) => $date ? $date->setTimezone(config('app.timezone'))->format('M j, Y g:i A') : '—';
@endphp
<section class="admin-panel">
    <p>Approving a refund sends it to Safepay from here. Safepay's answer is shown on the case, and the refund is marked <strong>Succeeded</strong> only after Safepay's signed refund webhook confirms the money was returned.</p>
    <form method="GET"><label for="status">Status</label><select id="status" name="status"><option value="">All</option>@foreach($statusLabels as $status => $label)<option value="{{ $status }}" @selected(request('status')===$status)>{{ $label }}</option>@endforeach</select><button class="btn btn-blue">Filter</button></form>

@forelse($cases as $case)
    @php
        $payment = $case->payment;
        $refundedTotal = $payment->refunds->where('status', 'succeeded')->sum('amount_minor');
    @endphp
    <article class="admin-panel" id="refund-case-{{ $case->id }}">
        <h2>Refund for LS-APT-{{ $case->appointment_id }} <span class="status-pill">{{ $statusLabels[$case->status] ?? $case->status }}</span></h2>
        <p>Patient {{ $case->appointment->patient->name }} · Doctor {{ $case->appointment->doctorProfile->user->name }}</p>
        <dl class="refund-facts">
            <div><dt>Refund amount</dt><dd>{{ $money($case->amount_minor, $case->currency) }}</dd></div>
            <div><dt>Payment</dt><dd>{{ $money($payment->amount_minor, $payment->currency) }} · {{ str_replace('_', ' ', $payment->status) }}</dd></div>
            <div><dt>Verified refunded so far</dt><dd>{{ $money($refundedTotal, $payment->currency) }} · remaining {{ $money(max(0, $payment->amount_minor - $refundedTotal), $payment->currency) }}</dd></div>
            <div><dt>Safepay payment reference</dt><dd>{{ $payment->provider_reference ?? 'not assigned' }}</dd></div>
            <div><dt>Safepay refund state</dt><dd>{{ $case->provider_state ?? '—' }}</dd></div>
            <div><dt>Requested</dt><dd>{{ $when($case->requested_at) }}</dd></div>
            <div><dt>Approved</dt><dd>{{ $when($case->approved_at) }}@if($case->approver) by {{ $case->approver->name }}@endif</dd></div>
            <div><dt>Attempts</dt><dd>{{ $case->attempt_count }}@if($case->last_attempt_at) · last {{ $when($case->last_attempt_at) }}@endif</dd></div>
            <div><dt>Completed</dt><dd>{{ $when($case->completed_at) }}</dd></div>
        </dl>
        <p>{{ $case->reason }}</p>
        @if($case->failure_reason)<p class="form-error">{{ $case->failure_reason }}</p>@endif
        @if($case->admin_note)<p class="muted">Admin note: {{ $case->admin_note }}</p>@endif
        @foreach($case->verifiedRefunds as $refund)
            <p class="muted">Verified by Safepay webhook: {{ $money($refund->amount_minor, $refund->currency) }} on {{ $when($refund->refunded_at) }} · event {{ $refund->provider_event_id }}</p>
        @endforeach

        @if(in_array($case->status, \App\Models\AppointmentRefundCase::ACTIONABLE, true))
            <form method="POST" action="{{ route('admin.refunds.approve', $case) }}" onsubmit="return confirm('Send this refund of {{ $money($case->amount_minor, $case->currency) }} to Safepay?');">@csrf
                <label for="approve-note-{{ $case->id }}">Note (optional)</label><textarea id="approve-note-{{ $case->id }}" name="admin_note" maxlength="1000"></textarea>
                <button class="btn btn-blue" type="submit">{{ $case->status === 'failed' ? 'Retry refund through Safepay' : 'Approve and refund through Safepay' }}</button>
            </form>
            <form method="POST" action="{{ route('admin.refunds.update', $case) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="rejected">
                <label for="reject-note-{{ $case->id }}">Reason for rejecting</label><textarea id="reject-note-{{ $case->id }}" name="admin_note" minlength="5" maxlength="1000" required></textarea>
                <button class="btn btn-outline" type="submit">Reject refund</button>
            </form>
        @elseif($case->status === 'processing')
            <form method="POST" action="{{ route('admin.refunds.update', $case) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="failed">
                <p class="muted">Waiting for Safepay's refund webhook. Mark it failed only if Safepay shows no refund for this payment.</p>
                <label for="fail-note-{{ $case->id }}">What you checked in Safepay</label><textarea id="fail-note-{{ $case->id }}" name="admin_note" minlength="5" maxlength="1000" required></textarea>
                <button class="btn btn-outline" type="submit">Mark failed</button>
            </form>
        @endif
    </article>
@empty<p>No refund cases found.</p>@endforelse{{ $cases->links() }}</section>
@endsection
