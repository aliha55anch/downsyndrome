@extends('layouts.dashboard')
@section('heading', 'Activity progress')
@section('dashboard-content')
<section class="dashboard-panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Learning participation</span><h2>Follow one child at a time</h2></div>
        <a class="btn btn-outline" href="{{ route('dashboard.children.index') }}">Manage children</a>
    </div>
    @if ($children->isEmpty())
        <p>Progress is saved for each child. Add a child profile to enroll in activities.</p><a class="btn btn-blue btn-small" href="{{ route('dashboard.children.create') }}">Add child profile</a>
    @elseif ($children->count() === 1)
        <p class="hint">Showing {{ $selectedChild->name }}’s activities and progress.</p>
    @else
        <form method="GET" action="{{ route('dashboard.progress') }}" class="child-switcher">
            <label for="child_id">Selected child</label>
            <select id="child_id" name="child_id" onchange="this.form.submit()">
                @foreach ($children as $child)
                    <option value="{{ $child->id }}" @selected($selectedChild?->id === $child->id)>{{ $child->name }}</option>
                @endforeach
            </select>
            <span class="hint">Enrollment and progress below belong only to this child.</span>
        </form>
    @endif
</section>

@if ($selectedChild)
    <section class="dashboard-panel">
        <div class="panel-heading"><div><span class="eyebrow">By development area</span><h2>Overview for {{ $selectedChild->name }}</h2></div></div>
        @if ($cards->isEmpty())
            <p class="muted">Activities you enroll in will appear here once participation begins.</p>
        @else
            <div class="area-grid">
                @foreach ($areaSummary as $area => $summary)
                    <div class="area-card"><strong>{{ $area }}</strong><span>{{ $summary['completed'] }} of {{ $summary['total'] }} activities complete</span><div class="progress-track" role="progressbar" aria-label="Average progress across {{ $summary['total'] }} tracked activities in {{ $area }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $summary['percent'] }}"><span style="width:{{ $summary['percent'] }}%"></span></div><b>{{ $summary['percent'] }}% average progress</b></div>
                @endforeach
            </div>
        @endif
    </section>

    <section class="dashboard-panel">
        <div class="panel-heading"><div><span class="eyebrow">Learning progress</span><h2>Enrolled activities</h2></div><span class="muted">Your child’s activity progress will appear here.</span></div>
        @forelse ($cards as $card)
            <article class="progress-activity">
                <div class="panel-heading"><div><h3>{{ $card['activity']->title }}</h3><small>{{ $card['activity']->development_area }} · {{ ucfirst(str_replace('_', ' ', $card['status'])) }}</small></div><b>{{ $card['percent'] }}%</b></div>
                <div class="progress-track" role="progressbar" aria-label="Progress for {{ $card['activity']->title }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $card['percent'] }}"><span style="width:{{ $card['percent'] }}%"></span></div>
                <p class="hint">{{ $card['total'] ? $card['completed'].' of '.$card['total'].' tracked sections completed.' : 'Activity-level progress' }} @if ($card['total_lessons']) · {{ $card['completed_lessons'] }} of {{ $card['total_lessons'] }} lessons complete @endif @if ($card['videos_completed']) · {{ $card['videos_completed'] }} video(s) watched to 75% or more @endif @if($card['video_progress_percent'] > 0) · Activity video {{ $card['video_progress_percent'] }}% watched @endif</p>
                @if ($card['status'] !== 'completed' && $card['total'] > $card['completed'])
                    <p class="hint">{{ $card['total'] - $card['completed'] }} section(s) left before this activity can be marked complete.</p>
                @endif
                @if ($card['last_practiced'])<p class="hint">Last practiced {{ $card['last_practiced']->format('d M Y') }}</p>@endif
                @if ($card['lessons']->isNotEmpty())
                    <details class="lesson-progress-details" @if ($card['status'] !== 'completed') open @endif>
                        <summary>Lessons and sections</summary>
                        @foreach ($card['lessons'] as $lessonProgress)
                            <div class="lesson-progress-block">
                                <p><strong>{{ $loop->iteration }}. {{ $lessonProgress['lesson']->title }}</strong> <span class="muted">· {{ ucfirst(str_replace('_', ' ', $lessonProgress['status'])) }} · {{ $lessonProgress['completed'] }} of {{ $lessonProgress['total'] }} sections</span></p>
                                <ul>
                                    @foreach ($lessonProgress['sections'] as $row)
                                        <li><span>{{ $row['status'] === 'completed' ? '✓' : '○' }} {{ $row['title'] }}</span><strong>@if ($row['status'] === 'completed'){{ $row['completed_at']?->format('d M Y, H:i') }}@else Not done yet @endif</strong></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </details>
                @endif
                <a class="btn btn-outline btn-small" href="{{ route('activities.show', [$card['activity'], 'child_id' => $selectedChild->id]) }}">Open activity</a>
            </article>
        @empty
            <div class="progress-empty-state"><strong>No activities yet for {{ $selectedChild->name }}</strong><p>Browse the activity library and choose one to get started. Progress will appear here as your child takes part.</p><a class="btn btn-blue btn-small" href="{{ route('activities.index') }}">Browse activities</a></div>
        @endforelse
    </section>

    <section class="dashboard-panel">
        <div class="panel-heading"><div><span class="eyebrow">Completion history</span><h2>Recent learning moments</h2></div></div>
        @forelse ($history as $event)
            <div class="history-row"><div><strong>{{ $event->lesson_title_snapshot ?: ($event->section_title_snapshot ?: $event->activity_title_snapshot) }}</strong><small>{{ $event->activity_title_snapshot }} · {{ ucfirst(str_replace('_', ' ', $event->completion_method ?: $event->status)) }}</small></div><time datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->format('d M Y, H:i') }}</time></div>
        @empty
            <p class="muted">Completed sections and lessons will appear here for enrolled activities.</p>
        @endforelse
    </section>
@endif
@endsection
