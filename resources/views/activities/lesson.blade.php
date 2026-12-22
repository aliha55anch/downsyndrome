@extends('layouts.activities')

@section('title', $lesson->title.' - '.$activity->title)

@section('content')
@php
    $overviewUrl = $isPreview ? \App\Support\Studio::route('activities.preview', $activity) : route('activities.show', array_merge([$activity], $selectedChild ? ['child_id' => $selectedChild->id] : []));
    $sectionUrl = fn (int $number) => $lessonUrl($lesson, ['section' => $number]).'#lesson-content';
    $prev = null;
    $next = null;
    if ($sectionNumber > 1) {
        $prev = [$sectionUrl($sectionNumber - 1), 'Previous'];
    } elseif ($previousLesson) {
        $prev = [$lessonUrl($previousLesson, ['section' => 'last']).'#lesson-content', 'Previous lesson'];
    }
    if ($sectionNumber < $sectionTotal) {
        $next = [$sectionUrl($sectionNumber + 1), 'Next'];
    } elseif ($nextLesson) {
        $next = [$lessonUrl($nextLesson, ['section' => 1]).'#lesson-content', 'Next lesson'];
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
        <div class="lesson-reader-toolbar">
            <strong>Section {{ $sectionNumber }} of {{ $sectionTotal }}</strong>
            @if ($isTracking)<span class="ap-status ap-status--{{ $lessonStatus }}">{{ $lessonStatus === 'completed' ? 'Lesson completed' : 'Saving progress for '.$selectedChild->name }}</span>@endif
            <button type="button" class="btn btn-outline btn-small" data-outline-toggle aria-controls="lesson-outline" aria-expanded="true" hidden>Hide outline</button>
        </div>
        <div class="lesson-reader" data-lesson-reader data-reading-key="{{ auth()->id() ?? 'guest' }}:{{ $selectedChild?->id ?? 0 }}:{{ $lesson->id }}:{{ $section->id }}:{{ $section->updated_at?->timestamp }}">
            <nav id="lesson-outline" class="lesson-outline" aria-label="Sections in this lesson">
                <ol>
                    @foreach ($sections as $item)
                        @php($done = $isTracking && ($sectionStates->get($item->id)?->status ?? '') === 'completed')
                        <li><a href="{{ $sectionUrl($loop->iteration) }}" @if ($loop->iteration === $sectionNumber) aria-current="step" @endif>
                            <span>{{ $loop->iteration }}.</span>
                            <span>{{ $item->title ?: 'Section '.$loop->iteration }}@if ($done)<small>Completed</small>@endif</span>
                        </a></li>
                    @endforeach
                </ol>
            </nav>
            <div id="lesson-content" class="lesson-reader-content" tabindex="-1">
                @include('activities._section', ['section' => $section, 'readerMode' => true])

        @include('activities._pager', ['current' => $sectionNumber, 'total' => $sectionTotal, 'prev' => $prev, 'next' => $next])

        @if ($isTracking && $isLastSection)
            <div class="lesson-completion-panel ap-complete">
                <span class="hint" data-lesson-completion-hint>{{ $lessonStatus === 'completed' ? 'Lesson completed for '.$selectedChild->name : (count($pendingSectionIds) ? 'Go through all '.$sectionTotal.' sections to unlock completion — '.count($pendingSectionIds).' left.' : 'Finished this lesson with '.$selectedChild->name.'?') }}</span>
                @if ($lessonStatus !== 'completed')
                    <form method="POST" action="{{ route('dashboard.progress.lesson.complete', [$activity, $lesson]) }}" data-lesson-completion-form data-why-from="[data-lesson-completion-hint]" data-pending-sections="{{ implode(',', $pendingSectionIds) }}">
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

            </div>
        </div>
        <p class="ap-back"><a href="{{ $overviewUrl }}"><span aria-hidden="true">←</span> Back to all lessons</a></p>
    @endif
</div>

@if ($hasPptx)
    <script type="module" src="{{ asset('assets/js/pptx-viewer.bundle.js') }}"></script>
@endif
@push('scripts')
    @include('activities._scripts')
    <script src="{{ asset('assets/js/lesson-reader.js') }}" defer></script>
@endpush
@endsection
