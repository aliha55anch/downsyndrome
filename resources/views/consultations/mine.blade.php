@extends('layouts.dashboard')
@section('title', 'My consultation requests')
@section('heading', 'Consultation History')

@section('dashboard-content')
@include('partials.consultation-history-tabs', ['active' => 'requests'])

<section class="doctor-panel appointment-history-panel" aria-labelledby="requests-title">
    <div class="panel-heading">
        <div><h2 id="requests-title">Consultation requests</h2><p class="muted">Requests you sent from a doctor's profile, with their payment details.</p></div>
        <span class="count-pill">{{ $requests->total() }}</span>
    </div>

    @forelse($requests as $item)
        <article class="appointment-history-card">
            <div class="appointment-history-card__main">
                <h3>{{ $item->doctorProfile->professional_title ?? '' }} {{ $item->doctorProfile->user->name ?? 'Doctor' }}</h3>
                <p>LS-CNS-{{ str_pad((string) $item->id, 8, '0', STR_PAD_LEFT) }} · {{ $item->request_date?->format('M j, Y') }}</p>
                <p class="appointment-history-card__meta">
                    <span class="status-badge status-{{ $item->status }}">{{ ucfirst($item->status) }}</span>
                    <span>{{ ucwords(str_replace('_', ' ', $item->consultation_type)) }}</span>
                    <span>{{ config('app.currency', 'PKR') }} {{ number_format((float) $item->consultation_fee, 2) }}</span>
                    <span>{{ ucwords(str_replace('_', ' ', $item->payment_method)) }} · {{ ucwords(str_replace('_', ' ', $item->payment_status)) }}</span>
                </p>
                @if($item->patient_notes)<p class="muted"><strong>Your notes:</strong> {{ $item->patient_notes }}</p>@endif
                @if($item->admin_notes)<p class="muted"><strong>Notes from the team:</strong> {{ $item->admin_notes }}</p>@endif
            </div>
        </article>
    @empty
        <div class="appointment-history-empty">
            <h3>No consultation requests yet</h3>
            <p>When you request a consultation from a doctor's profile, it will appear here.</p>
            <a class="btn btn-blue btn-small" href="{{ route('doctors.index') }}">Browse professionals</a>
        </div>
    @endforelse

    {{ $requests->links() }}
</section>
@endsection
