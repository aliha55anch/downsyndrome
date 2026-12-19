@extends('layouts.activities')

@section('title', $activity->title)

@section('content')
@php
    $childQuery = ($selectedChild && ! $isPreview) ? ['child_id' => $selectedChild->id] : [];
    $sectionUrl = fn (int $number) => $isPreview
        ? route('admin.activities.preview', [$activity, 'section' => $number])
        : route('activities.show', array_merge([$activity], $childQuery, ['section' => $number]));
    $started = $enrollment && $enrollment->status !== 'enrolled';
    $hasContent = $activity->lessons->isNotEmpty() || $looseSections->isNotEmpty();
    $openDetails = ! $hasContent || $activity->video_path || $activity->youtube_url;
@endphp
@if ($looseSection && $looseSection->content_type === 'powerpoint')
    <link rel="stylesheet" href="{{ asset('assets/js/pptx-viewer.bundle.css') }}">
@endif

<div class="container ap-wrap">
    @include('activities._breadcrumb', ['crumbs' => [['Activities', route('activities.index')], [$activity->title, null]]])

    @if ($isPreview)
        <div class="site-feedback site-feedback--success" role="status">Preview — this is how families will see the activity.</div>
    @endif

    <header class="ap-hero">
        @if ($activity->icon_path)
            <img class="ap-hero-icon" src="{{ $isPreview ? route('admin.activities.icon', $activity) : route('activities.icon', $activity) }}" alt="">
        @endif
        <div>
            <div class="ap-tags">
                @if ($activity->development_area)<span class="ap-tag">{{ $activity->development_area }}</span>@endif
                @if ($activity->age_group)<span class="ap-tag ap-tag--age">{{ $activity->age_group }}</span>@endif
            </div>
            <h1>{{ $activity->title }}</h1>
            @if ($activity->short_description)<p class="ap-lead">{{ $activity->short_description }}</p>@endif
            <ul class="ap-facts">
                @if ($activity->difficulty)<li><span>Level</span> {{ ucfirst($activity->difficulty) }}</li>@endif
                @if ($activity->estimated_minutes)<li><span>Time</span> {{ $activity->estimated_minutes }} min</li>@endif
                @if ($activity->lessons->isNotEmpty())<li><span>Lessons</span> {{ $activity->lessons->count() }}</li>@endif
            </ul>
        </div>
    </header>

    @auth
        @if (! $isPreview && auth()->user()->hasRole('parent'))
            <section class="ap-panel ap-account" aria-label="Your progress">
                @if ($enrollment)
                    <div class="ap-account-row">
                        <div>
                            <span class="ap-eyebrow">Your activity</span>
                            <strong>{{ $enrollment->status === 'completed' ? 'Completed' : ucfirst(str_replace('_', ' ', $enrollment->status)) }}</strong>
                            <span data-activity-progress-text>{{ $enrollment->progress_percent }}% complete</span>
                        </div>
                        <div class="progress-track" data-activity-progress-track role="progressbar" aria-label="Activity progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $enrollment->progress_percent }}"><span style="width:{{ $enrollment->progress_percent }}%"></span></div>
                    </div>
                    @if ($selectedChild && $isTracking && $enrollment->status !== 'completed')
                        @php
                            $activityVideoRequired = (bool) ($activity->video_path || $activity->youtube_url);
                            $sectionsTotal = $allSections->count();
                            $sectionsDone = $allSections->filter(fn ($item) => ($sectionStates->get($item->id)?->status ?? '') === 'completed')->count();
                            $sectionsLeft = $sectionsTotal - $sectionsDone;
                            $activityCompletionUnlocked = $sectionsLeft === 0 && (! $activityVideoRequired || $activityVideoProgressPercent >= 75) && $readyVideoSectionCount === $videoSectionCount;
                        @endphp
                        <form method="POST" action="{{ route('dashboard.progress.complete', $activity) }}" class="activity-complete-form" data-activity-completion-form data-why-from="[data-video-completion-hint]" data-activity-video-required="{{ $activityVideoRequired ? '1' : '0' }}" data-activity-video-unlocked="{{ $activityVideoProgressPercent >= 75 ? '1' : '0' }}" data-required-video-count="{{ $videoSectionCount }}" data-ready-video-count="{{ $readyVideoSectionCount }}" data-sections-left="{{ $sectionsLeft }}">
                            @csrf
                            <input type="hidden" name="child_id" value="{{ $selectedChild->id }}">
                            <p data-video-completion-hint>{{ $activityCompletionUnlocked ? 'Finished this activity together?' : ($sectionsLeft > 0 ? 'Go through every lesson and section to unlock completion — '.$sectionsDone.' of '.$sectionsTotal.' sections done.' : 'Watch at least 75% of each activity video to unlock completion.') }}</p>
                            <button class="btn btn-outline btn-small" type="submit" @disabled(! $activityCompletionUnlocked)>Mark activity complete</button>
                        </form>
                    @endif
                @else
                    <form method="POST" action="{{ route('activities.enroll', $activity) }}" class="ap-account-row">
                        @csrf
                        @if ($selectedChild)<input type="hidden" name="child_id" value="{{ $selectedChild->id }}">@endif
                        <div><span class="ap-eyebrow">Save this activity</span><strong>Enroll to keep it in My Activities and save your progress.</strong></div>
                        <button class="btn btn-blue btn-small" type="submit">Enroll now</button>
                    </form>
                @endif

                @if ($selectedChild)
                    <div class="ap-account-row ap-tracking">
                        <div>
                            <span class="ap-eyebrow">Progress tracking</span>
                            <strong>{{ $isTracking ? 'Tracking for '.$selectedChild->name : 'Not tracking yet' }}</strong>
                            <span class="hint">{{ $isTracking ? 'Lesson and section progress is being saved.' : 'Start tracking to see this activity on your progress dashboard.' }}</span>
                        </div>
                        <form method="POST" action="{{ route('dashboard.progress.tracking', $activity) }}">
                            @csrf
                            <input type="hidden" name="child_id" value="{{ $selectedChild->id }}">
                            <input type="hidden" name="is_tracking" value="{{ $isTracking ? '0' : '1' }}">
                            <button class="btn {{ $isTracking ? 'btn-outline' : 'btn-blue' }} btn-small" type="submit">{{ $isTracking ? 'Stop tracking' : 'Track progress for '.$selectedChild->name }}</button>
                        </form>
                    </div>
                    @if (count($children) > 1)
                        <form method="GET" action="{{ route('activities.show', $activity) }}" class="child-switcher">
                            <label for="activity-child">View for child</label>
                            <select id="activity-child" name="child_id" onchange="this.form.submit()">@foreach ($children as $child)<option value="{{ $child->id }}" @selected($selectedChild->id === $child->id)>{{ $child->name }}</option>@endforeach</select>
                        </form>
                    @endif
                @endif
            </section>
        @endif
    @endauth

    @if ($activity->lessons->isNotEmpty())
        <section class="ap-panel" aria-labelledby="lessons-heading">
            <div class="ap-panel-head">
                <h2 id="lessons-heading">Lessons</h2>
                @if ($startLesson)
                    <a class="btn btn-blue" href="{{ $lessonUrl($startLesson) }}">{{ $started ? 'Continue learning' : 'Start learning' }} <span aria-hidden="true">→</span></a>
                @endif
            </div>
            <ol class="ap-lessons">
                @foreach ($activity->lessons as $lesson)
                    @php($summary = $lessonSummaries[$lesson->id])
                    <li class="ap-lesson {{ $isTracking && $summary['status'] === 'completed' ? 'is-done' : '' }}">
                        <span class="ap-lesson-num" aria-hidden="true">{{ $loop->iteration }}</span>
                        <div class="ap-lesson-body">
                            <h3><a href="{{ $lessonUrl($lesson) }}">{{ $lesson->title }}</a></h3>
                            @if ($lesson->description)<p>{{ \Illuminate\Support\Str::limit($lesson->description, 140) }}</p>@endif
                            <p class="ap-meta">
                                {{ $summary['total'] }} {{ $summary['total'] === 1 ? 'section' : 'sections' }}
                                @if ($isTracking) · <span class="ap-status ap-status--{{ $summary['status'] }}">{{ $summary['status'] === 'completed' ? 'Completed' : ($summary['status'] === 'in_progress' ? $summary['done'].' of '.$summary['total'].' done' : 'Not started') }}</span>@endif
                            </p>
                            @if ($isTracking)
                                <div class="progress-track ap-lesson-track" role="progressbar" aria-label="Lesson {{ $loop->iteration }} progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $summary['percent'] }}"><span style="width:{{ $summary['percent'] }}%"></span></div>
                            @endif
                        </div>
                        <a class="btn btn-outline btn-small ap-lesson-open" href="{{ $lessonUrl($lesson) }}" aria-label="Open lesson {{ $loop->iteration }}: {{ $lesson->title }}">Open</a>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($looseSection)
        <section class="ap-panel" aria-labelledby="content-heading">
            <div class="ap-panel-head">
                <h2 id="content-heading">{{ $activity->lessons->isNotEmpty() ? 'Introduction' : 'Activity content' }}</h2>
                <span class="ap-count">Section {{ $looseSectionNumber }} of {{ $looseSections->count() }}</span>
            </div>
            @include('activities._section', ['section' => $looseSection])
            @if ($looseSections->count() > 1)
                @include('activities._pager', [
                    'current' => $looseSectionNumber,
                    'total' => $looseSections->count(),
                    'prev' => $looseSectionNumber > 1 ? [$sectionUrl($looseSectionNumber - 1), 'Previous'] : null,
                    'next' => $looseSectionNumber < $looseSections->count() ? [$sectionUrl($looseSectionNumber + 1), 'Next'] : null,
                ])
            @endif
        </section>
    @endif

    <details class="ap-panel ap-details" @if ($openDetails) open @endif>
        <summary>About this activity</summary>
        <div class="ap-details-body">
            @include('activities._details')
        </div>
    </details>
</div>

@if ($looseSection && $looseSection->content_type === 'powerpoint' && ! empty($looseSection->content['media_path']))
    <script type="module" src="{{ asset('assets/js/pptx-viewer.bundle.js') }}"></script>
@endif
@push('scripts')
    @include('activities._scripts')
@endpush
@endsection
