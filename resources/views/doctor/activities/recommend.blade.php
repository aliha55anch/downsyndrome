@extends('layouts.doctor')
@section('title', 'Recommend activities')
@section('heading', 'Activities')
@section('doctor-content')
@include('doctor.activities._tabs', ['active' => 'recommend'])
<section class="doctor-panel">
    <div class="panel-heading"><div><h2>Recommend an activity</h2><p class="muted">Pick a patient, then recommend from the published library. They see it under “Recommended activities” and can enroll from there.</p></div></div>
    @if($patients->isEmpty())
        <div class="appointment-history-empty"><h3>No patients yet</h3><p>Patients appear here once they have a confirmed or completed appointment with you.</p></div>
    @else
        <form method="GET" class="appointment-history-filters recommend-filters">
            <div><label for="patient">Patient</label><select id="patient" name="patient"><option value="">Choose a patient</option>@foreach($patients as $patient)<option value="{{ $patient->id }}" @selected($selectedPatient?->id === $patient->id)>{{ $patient->name }}</option>@endforeach</select></div>
            <div><label for="search">Search</label><input type="search" id="search" name="search" value="{{ request('search') }}"></div>
            <div><label for="area">Area</label><select id="area" name="area"><option value="">All areas</option>@foreach($areas as $value)<option value="{{ $value }}" @selected(request('area') === $value)>{{ $value }}</option>@endforeach</select></div>
            <button class="btn btn-blue" type="submit">Show</button>
        </form>
        @unless($selectedPatient)<p class="muted">Choose a patient above to enable recommending.</p>@endunless
        @forelse($activities as $activity)
            <article class="appointment-history-card studio-card">
                <div class="appointment-history-card__main">
                    <h3>{{ $activity->title }}</h3>
                    <p>{{ $activity->development_area }} · {{ $activity->age_group }}</p>
                    <p>{{ $activity->short_description }}</p>
                </div>
                @if($selectedPatient)
                    @if($sent->contains(fn ($item) => $item->activity_id === $activity->id && $item->patient_user_id === $selectedPatient->id))
                        <span class="status-badge">Already recommended</span>
                    @else
                        <form method="POST" action="{{ route('doctor.recommendations.store') }}" class="recommend-form">@csrf
                            <input type="hidden" name="patient_user_id" value="{{ $selectedPatient->id }}">
                            <input type="hidden" name="activity_id" value="{{ $activity->id }}">
                            <label for="note-{{ $activity->id }}">Note for the family (optional)</label>
                            <input id="note-{{ $activity->id }}" name="note" maxlength="1000">
                            <button class="btn btn-blue btn-small" type="submit">Recommend</button>
                        </form>
                    @endif
                @endif
            </article>
        @empty
            <p class="muted">No published activities match.</p>
        @endforelse
        {{ $activities->links() }}
    @endif
</section>

<section class="doctor-panel">
    <div class="panel-heading"><div><h2>{{ $selectedPatient ? 'Recommended to '.$selectedPatient->name : 'Recently recommended' }}</h2></div></div>
    @forelse($sent as $item)
        <article class="appointment-history-card studio-card">
            <div class="appointment-history-card__main"><h3>{{ $item->activity->title }}</h3><p>{{ $item->patient->name }} · {{ $item->created_at->format('d M Y') }}</p>@if($item->note)<p>{{ $item->note }}</p>@endif</div>
            <form method="POST" action="{{ route('doctor.recommendations.destroy', $item) }}">@csrf @method('DELETE')<button class="btn btn-outline btn-small" type="submit">Remove</button></form>
        </article>
    @empty
        <p class="muted">Nothing recommended yet.</p>
    @endforelse
</section>
@endsection
