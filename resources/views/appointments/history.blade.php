@extends('layouts.dashboard')

@section('title', 'Appointment history')
@section('heading', 'Appointment history')

@section('dashboard-content')
<section class="doctor-panel appointment-history-panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Your care</span><h2>Past appointments</h2></div>
        <a class="btn btn-outline btn-small" href="{{ route('appointments.doctors-consulted') }}">Doctors consulted</a>
    </div>

    <form method="GET" class="appointment-history-filters">
        <div><label for="date_from">From</label><input type="date" id="date_from" name="date_from" value="{{ request('date_from') }}"></div>
        <div><label for="date_to">To</label><input type="date" id="date_to" name="date_to" value="{{ request('date_to') }}"></div>
        <div><label for="doctor_id">Doctor</label><select id="doctor_id" name="doctor_id"><option value="">All doctors</option>@foreach($doctors as $doctor)<option value="{{ $doctor->id }}" @selected((string) request('doctor_id') === (string) $doctor->id)>{{ $doctor->user->name }}</option>@endforeach</select></div>
        <div><label for="consultation_type">Type</label><select id="consultation_type" name="consultation_type"><option value="">All types</option><option value="online" @selected(request('consultation_type') === 'online')>Online</option><option value="in_person" @selected(request('consultation_type') === 'in_person')>In person</option></select></div>
        <div><label for="status">Status</label><select id="status" name="status"><option value="">All statuses</option>@foreach([\App\Models\Appointment::COMPLETED, \App\Models\Appointment::CANCELLED, \App\Models\Appointment::EXPIRED, \App\Models\Appointment::NO_SHOW] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>@endforeach</select></div>
        <button class="btn btn-blue" type="submit">Apply filters</button>
    </form>

    @forelse($appointments as $appointment)
        <article class="doctor-panel appointment-history-card">
            <div class="appointment-history-card__main">
                <span class="eyebrow">{{ ucfirst(str_replace('_', ' ', $appointment->status)) }}</span>
                <h3>{{ $appointment->doctorProfile->professional_title }} {{ $appointment->doctorProfile->user->name }}</h3>
                <p>{{ $appointment->localStartsAt()->format('D, M j, Y · g:i A') }} ({{ $appointment->timezone }})</p>
                <p class="appointment-history-card__meta">{{ ucfirst(str_replace('_', ' ', $appointment->consultation_type)) }} <span aria-hidden="true">·</span> Payment {{ $appointment->payments->first()?->status ?? 'not required' }}</p>
            </div>
            <div class="appointment-history-card__actions">
                <a class="btn btn-outline btn-small" href="{{ route('appointments.show', $appointment) }}">View details</a>
                @if($appointment->prescription?->status === \App\Models\AppointmentPrescription::PUBLISHED)
                    <a class="btn btn-outline btn-small" href="{{ route('prescriptions.show', $appointment) }}">View prescription</a>
                @endif
            </div>
        </article>
    @empty
        <div class="appointment-history-empty"><h3>No past appointments match these filters</h3><p>Change or clear the filters to see more of your appointment history.</p><a class="btn btn-outline btn-small" href="{{ route('appointments.history') }}">Clear filters</a></div>
    @endforelse

    {{ $appointments->links() }}
</section>
@endsection
