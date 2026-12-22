@extends('layouts.dashboard')
@section('title', 'Recommended activities')
@section('heading', 'Recommended activities')
@section('dashboard-content')
<section class="dashboard-panel">
    <div class="panel-heading"><div><span class="eyebrow">From your doctors</span><h2>Chosen for your family</h2></div></div>
    @if($children->isEmpty())
        <p>Add a child profile to enroll in a recommended activity.</p>
        <a class="btn btn-blue btn-small" href="{{ route('dashboard.children.create') }}">Add child profile</a>
    @elseif($children->count() > 1)
        <form method="GET" class="child-switcher">
            <label for="child_id">Enroll and view status for</label>
            <select id="child_id" name="child_id" onchange="this.form.submit()">@foreach($children as $child)<option value="{{ $child->id }}" @selected($selectedChild->id === $child->id)>{{ $child->name }}</option>@endforeach</select>
        </form>
    @else
        <p class="hint">Showing status for {{ $selectedChild->name }}.</p>
    @endif

    @forelse($recommendations as $recommendation)
        @php($activity = $recommendation->activity)
        @php($enrollment = $enrollments->get($activity->id))
        <article class="enrolled-activity-row">
            <div class="enrolled-activity-main">
                <span class="eyebrow">Recommended by {{ $recommendation->doctorProfile->professional_title }} {{ $recommendation->doctorProfile->user->name }} · {{ $recommendation->created_at->format('d M Y') }}</span>
                <h3>{{ $activity->title }}</h3>
                <p>{{ $activity->short_description }}</p>
                @if($recommendation->note)<p><strong>Note:</strong> {{ $recommendation->note }}</p>@endif
            </div>
            <div class="enrolled-activity-progress">
                @if($enrollment)
                    <strong>{{ $enrollment->progress_percent }}%</strong>
                    <div class="progress-track"><span style="width:{{ $enrollment->progress_percent }}%"></span></div>
                    <a class="btn btn-blue btn-small" href="{{ route('activities.show', [$activity, 'child_id' => $selectedChild->id]) }}">{{ $enrollment->status === 'completed' ? 'Review' : 'Continue' }}</a>
                @else
                    <form method="POST" action="{{ route('activities.enroll', $activity) }}">@csrf
                        @if($selectedChild)<input type="hidden" name="child_id" value="{{ $selectedChild->id }}">@endif
                        <button class="btn btn-blue btn-small" type="submit">{{ $selectedChild ? 'Enroll '.$selectedChild->name : 'Enroll' }}</button>
                    </form>
                    <a class="btn btn-outline btn-small" href="{{ route('activities.show', [$activity] + ($selectedChild ? ['child_id' => $selectedChild->id] : [])) }}">Preview</a>
                @endif
            </div>
        </article>
    @empty
        <div class="empty-state"><h3>No recommendations yet</h3><p>Activities your doctor suggests after a consultation appear here.</p><a class="btn btn-outline" href="{{ route('activities.index') }}">Browse all activities</a></div>
    @endforelse
</section>
@endsection
