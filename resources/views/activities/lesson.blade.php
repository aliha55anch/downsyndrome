@extends('layouts.activities')

@section('title', $lesson->title.' - '.$activity->title)

@section('content')
@php
    $overviewUrl = $isPreview ? route('admin.activities.preview', $activity) : route('activities.show', array_merge([$activity], $selectedChild ? ['child_id' => $selectedChild->id] : []));
    $sectionUrl = fn (int $number) => $lessonUrl($lesson, ['section' => $number]);
    $prev = null;
    $next = null;
    if ($sectionNumber > 1) {
        $prev = [$sectionUrl($sectionNumber - 1), 'Previous'];
    } elseif ($previousLesson) {
        $prev = [$lessonUrl($previousLesson, ['section' => 'last']), 'Previous lesson'];
    }
    if ($sectionNumber < $sectionTotal) {
        $next = [$sectionUrl($sectionNumber + 1), 'Next'];
    } elseif ($nextLesson) {
        $next = [$lessonUrl($nextLesson, ['section' => 1]), 'Next lesson'];
    } else {
        $next = [$overviewUrl, 'Finish'];
    }
    $isLastSection = $sectionNumber >= $sectionTotal;
    $hasPptx = $section && $section->content_type === 'powerpoint' && ! empty($section->content['media_path']);
@endphp
@if ($hasPptx)
    <link rel="stylesheet" href="{{ asset('assets/js/pptx-viewer.bundle.css') }}">
@endif

<div class="container ap-wrap ap-wrap--lesson">
    @include('activities._breadcrumb', ['crumbs' => [
        ['Activities', route('activities.index')],
        [$activity->title, $overviewUrl],
        ['Lesson '.$lessonPosition.': '.$lesson->title, null],
    ]])

    @if ($isPreview)
        <div class="site-feedback site-feedback--success" role="status">Preview — this is how families will see the lesson.</div>
    @endif

    <header class="ap-lesson-head">
        <p class="ap-eyebrow">Lesson {{ $lessonPosition }} of {{ $lessonTotal }}</p>
        <h1>{{ $lesson->title }}</h1>
        @if ($lesson->description)<p class="ap-lead">{{ $lesson->description }}</p>@endif
        @if ($selectedChild && count($children) > 1)
            <form method="GET" action="{{ $lessonUrl($lesson) }}" class="child-switcher">
                <input type="hidden" name="section" value="{{ $sectionNumber }}">
                <label for="lesson-child">View for child</label>
                <select id="lesson-child" name="child_id" onchange="this.form.submit()">@foreach ($children as $child)<option value="{{ $child->id }}" @selected($selectedChild->id === $child->id)>{{ $child->name }}</option>@endforeach</select>
            </form>
        @endif
    </header>

    @if ($sectionTotal === 0)
        <section class="ap-panel">
            <p>This lesson does not have any sections yet. Please check back soon.</p>
            <a class="btn btn-outline" href="{{ $overviewUrl }}"><span aria-hidden="true">←</span> Back to all lessons</a>
        </section>
    @else
        <div class="ap-position" aria-label="Your position in this lesson">
            <div class="ap-position-top">
                <strong>Section {{ $sectionNumber }} of {{ $sectionTotal }}</strong>
                @if ($isTracking)<span class="ap-status ap-status--{{ $lessonStatus }}">{{ $lessonStatus === 'completed' ? 'Lesson completed' : 'Tracking '.$selectedChild->name }}</span>@endif
            </div>
            <div class="progress-track ap-position-track" role="progressbar" aria-label="Lesson sections viewed" aria-valuemin="1" aria-valuemax="{{ $sectionTotal }}" aria-valuenow="{{ $sectionNumber }}"><span style="width:{{ round(($sectionNumber / $sectionTotal) * 100) }}%"></span></div>
            @if ($sectionTotal > 1)
                <nav class="ap-steps" aria-label="Sections in this lesson">
                    <ol>
                        @foreach ($sections as $item)
                            @php($done = $isTracking && ($sectionStates->get($item->id)?->status ?? '') === 'completed')
                            <li>
                                <a href="{{ $sectionUrl($loop->iteration) }}" class="{{ $loop->iteration === $sectionNumber ? 'is-current' : '' }} {{ $done ? 'is-done' : '' }}" @if ($loop->iteration === $sectionNumber) aria-current="step" @endif title="{{ $item->title ?: 'Section '.$loop->iteration }}" aria-label="Section {{ $loop->iteration }}{{ $item->title ? ': '.$item->title : '' }}{{ $done ? ' (completed)' : '' }}">{{ $loop->iteration }}</a>
                            </li>
                        @endforeach
                    </ol>
                </nav>
            @endif
        </div>

        @include('activities._section', ['section' => $section])

        @include('activities._pager', ['current' => $sectionNumber, 'total' => $sectionTotal, 'prev' => $prev, 'next' => $next])

        @if ($isTracking && $isLastSection)
            <div class="lesson-completion-panel ap-complete">
                <span class="hint" data-lesson-completion-hint>{{ $lessonStatus === 'completed' ? 'Lesson completed for '.$selectedChild->name : (count($pendingSectionIds) ? 'Go through all '.$sectionTotal.' sections to unlock completion — '.count($pendingSectionIds).' left.' : 'Finished this lesson with '.$selectedChild->name.'?') }}</span>
                @if ($lessonStatus !== 'completed')
                    <form method="POST" action="{{ route('dashboard.progress.lesson.complete', [$activity, $lesson]) }}" data-lesson-completion-form data-pending-sections="{{ implode(',', $pendingSectionIds) }}">
                        @csrf
                        <input type="hidden" name="child_id" value="{{ $selectedChild->id }}">
                        <input type="hidden" name="lesson_id" value="{{ $lesson->id }}">
                        <button class="btn btn-blue btn-small" type="submit" @disabled(count($pendingSectionIds))>Mark lesson complete</button>
                    </form>
                @else
                    <span class="completion-badge">Lesson complete</span>
                @endif
            </div>
        @endif

        <p class="ap-back"><a href="{{ $overviewUrl }}"><span aria-hidden="true">←</span> Back to all lessons</a></p>
    @endif
</div>

@if ($hasPptx)
    <script type="module" src="{{ asset('assets/js/pptx-viewer.bundle.js') }}"></script>
@endif
@push('scripts')
    @include('activities._scripts')
@endpush
@endsection
