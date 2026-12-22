@extends('layouts.doctor')
@section('title', 'My activities')
@section('heading', 'Activities')
@section('doctor-content')
@include('doctor.activities._tabs', ['active' => 'mine'])
<section class="doctor-panel">
    <div class="panel-heading">
        <div><h2>My activities</h2><p class="muted">Write an activity, add its lessons, then submit it. It becomes public only after an administrator approves it.</p></div>
        <a class="btn btn-blue btn-small" href="{{ route('doctor.activities.create') }}">+ Create activity</a>
    </div>
    @forelse($activities as $activity)
        <article class="appointment-history-card studio-card">
            <div class="appointment-history-card__main">
                <h3>{{ $activity->title }}</h3>
                <p>{{ $activity->development_area }} · {{ $activity->age_group }} · {{ $activity->lessons_count }} {{ \Illuminate\Support\Str::plural('lesson', $activity->lessons_count) }}</p>
                <p class="appointment-history-card__meta"><span class="status-badge review-{{ $activity->review_status }}">{{ $activity->reviewLabel() }}</span></p>
                @if($activity->review_note)<p><strong>Reviewer’s note:</strong> {{ $activity->review_note }}</p>@endif
            </div>
            <div class="appointment-history-card__actions">
                <a class="btn btn-outline btn-small" href="{{ route('doctor.activities.preview', $activity) }}">Preview</a>
                @if($activity->editableByAuthor())
                    <a class="btn btn-outline btn-small" href="{{ route('doctor.activities.edit', $activity) }}">Edit</a>
                    <form method="POST" action="{{ route('doctor.activities.submit', $activity) }}">@csrf<button class="btn btn-blue btn-small" type="submit">Submit for review</button></form>
                    <form method="POST" action="{{ route('doctor.activities.destroy', $activity) }}" onsubmit="return confirm('Delete this activity?')">@csrf @method('DELETE')<button class="btn btn-red btn-small" type="submit">Delete</button></form>
                @elseif($activity->review_status === \App\Models\Activity::REVIEW_SUBMITTED)
                    <form method="POST" action="{{ route('doctor.activities.withdraw', $activity) }}">@csrf<button class="btn btn-outline btn-small" type="submit">Withdraw</button></form>
                @endif
            </div>
        </article>
    @empty
        <div class="appointment-history-empty"><h3>You have not created an activity yet</h3><p>Share a routine or exercise you find useful for families.</p></div>
    @endforelse
    {{ $activities->links() }}
</section>
@endsection
