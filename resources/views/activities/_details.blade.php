{{-- Background information about an activity. Expects: $activity, $isTracking, $selectedChild, $activityVideoProgressPercent --}}
@if ($activity->featured_image_path)
    <img class="ap-cover" src="{{ route('activities.image', $activity) }}" alt="">
@endif

@if ($activity->detailed_description)
    <p>{{ $activity->detailed_description }}</p>
@endif

@if ($activity->learning_objective)
    <h3>Learning objective</h3>
    <p>{{ $activity->learning_objective }}</p>
@endif

@if ($activity->materials)
    <h3>Materials</h3>
    <ul>
        @foreach (preg_split('/\r\n|\r|\n/', $activity->materials) as $item)
            @if (trim($item) !== '')<li>{{ $item }}</li>@endif
        @endforeach
    </ul>
@endif

@if ($activity->instructions)
    <h3>Instructions</h3>
    <ol>
        @foreach (preg_split('/\r\n|\r|\n/', $activity->instructions) as $step)
            @if (trim($step) !== '')<li>{{ $step }}</li>@endif
        @endforeach
    </ol>
@endif

@foreach ($activity->content_blocks ?? [] as $block)
    @switch($block['type'] ?? '')
        @case('heading') <h3>{{ $block['text'] ?? '' }}</h3> @break
        @case('paragraph') <p>{{ $block['text'] ?? '' }}</p> @break
        @case('image') <img src="{{ $block['url'] ?? '' }}" alt="{{ $block['title'] ?? '' }}" style="max-width:100%; border-radius:12px;"> @break
        @case('tips')
            <div class="card"><h3>Parent guidance</h3><p>{{ $block['text'] ?? '' }}</p></div>
            @break
        @case('materials')
            <h3>{{ $block['title'] ?? 'Materials' }}</h3><ul>@foreach ($block['items'] ?? [] as $item)<li>{{ $item }}</li>@endforeach</ul>
            @break
        @case('steps')
            <h3>{{ $block['title'] ?? 'Steps' }}</h3><ol>@foreach ($block['items'] ?? [] as $item)<li>{{ $item }}</li>@endforeach</ol>
            @break
        @case('matching')
            <div class="card"><h3>{{ $block['title'] ?? 'Matching activity' }}</h3><p>{{ $block['text'] ?? '' }}</p></div>
            @break
        @case('routine')
            <div class="card"><h3>{{ $block['title'] ?? 'Routine card' }}</h3><p>{{ $block['text'] ?? '' }}</p></div>
            @break
        @case('video')
            <h3>{{ $block['title'] ?? 'Educational video' }}</h3><div style="aspect-ratio:16/9; max-width:760px;"><iframe src="{{ $block['url'] ?? '' }}" title="Educational video" style="width:100%;height:100%;border:0;border-radius:12px;" allowfullscreen loading="lazy"></iframe></div>
            @break
        @case('presentation')
            <section class="native-presentation" data-presentation>
                <h3>Learning presentation</h3>
                <div class="presentation-slide" data-slide></div>
                <div class="btn-row">
                    <button class="btn btn-outline" type="button" data-previous>Previous</button>
                    <span class="hint" data-counter></span>
                    <button class="btn btn-blue" type="button" data-next>Next</button>
                    <button class="btn btn-outline" type="button" data-fullscreen>Full screen</button>
                    <button class="btn btn-outline" type="button" data-replay>Replay animation</button>
                </div>
                <label style="font-weight:400;"><input type="checkbox" data-reduced-motion> Reduce motion</label>
                <script type="application/json" data-slides>@json($block['slides'] ?? [])</script>
            </section>
            @break
    @endswitch
@endforeach

@if (collect($activity->content_blocks ?? [])->contains('type', 'presentation'))
    <div class="btn-row">
        <a class="btn btn-blue" href="{{ route('activities.slideshow', $activity) }}" target="_blank" rel="noopener">Open slideshow in a new tab</a>
    </div>
@endif

@if ($activity->parent_tips)
    <div class="card activity-parent-tips"><h3>Tips for parents</h3><p>{{ $activity->parent_tips }}</p></div>
@endif

@if ($activity->video_path)
    <section class="activity-video-section" data-activity-video-shell>
        <h3>Watch this activity</h3>
        <div class="activity-video-block">
            <video controls playsinline preload="metadata" @if ($isTracking) data-activity-video data-progress-url="{{ route('dashboard.progress.video', $activity) }}" data-child-id="{{ $selectedChild->id }}" data-watched-percent="{{ $activityVideoProgressPercent }}" @endif><source src="{{ route('activities.video', $activity) }}">Your browser cannot play this video.</video>
        </div>
        @if ($isTracking)
            <div class="progress-track activity-video-progress-track" data-activity-video-track role="progressbar" aria-label="Video watched" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $activityVideoProgressPercent }}"><span style="width:{{ $activityVideoProgressPercent }}%"></span></div>
            <p class="activity-video-progress" data-activity-video-status role="status">Video watched: {{ $activityVideoProgressPercent }}%. Completion unlocks at 75%.</p>
        @elseif ($selectedChild)
            <p class="hint">Track progress for this child to save video watch progress.</p>
        @endif
    </section>
@endif

@if ($activity->youtube_url)
    <section class="activity-video-section" data-activity-video-shell>
        <h3>Watch this activity</h3>
        <div class="activity-video-block">
            <iframe @if ($isTracking) data-activity-youtube data-progress-url="{{ route('dashboard.progress.video', $activity) }}" data-child-id="{{ $selectedChild->id }}" data-watched-percent="{{ $activityVideoProgressPercent }}" @endif src="{{ $activity->youtube_url }}{{ str_contains($activity->youtube_url, '?') ? '&' : '?' }}enablejsapi=1&amp;origin={{ urlencode(request()->getSchemeAndHttpHost()) }}" title="Educational video" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen loading="lazy"></iframe>
        </div>
        @if ($isTracking)
            <div class="progress-track activity-video-progress-track" data-activity-video-track role="progressbar" aria-label="Video watched" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $activityVideoProgressPercent }}"><span style="width:{{ $activityVideoProgressPercent }}%"></span></div>
            <p class="activity-video-progress" data-activity-video-status role="status">Video watched: {{ $activityVideoProgressPercent }}%. Completion unlocks at 75%.</p>
        @elseif ($selectedChild)
            <p class="hint">Track progress for this child to save video watch progress.</p>
        @endif
    </section>
@endif

<div class="btn-row">
    @auth
        @if (auth()->user()->hasVerifiedEmail() && auth()->user()->hasRole('parent', 'admin'))
            @if ($activity->pptx_path)<a class="btn btn-outline" href="{{ route('activities.download', [$activity, 'pptx']) }}">Download PowerPoint</a>@endif
            @if ($activity->pdf_path)<a class="btn btn-outline" href="{{ route('activities.download', [$activity, 'pdf']) }}">Download worksheet</a>@endif
        @endif
    @else
        @if ($activity->pptx_path || $activity->pdf_path)<a class="btn btn-outline" href="{{ route('login') }}">Log in to download resources</a>@endif
    @endauth
</div>

@if ($activity->disclaimer)
    <div class="disclaimer">{{ $activity->disclaimer }}</div>
@endif
<p class="hint">Source: {{ $activity->content_source ?: 'Little Steps educational content' }}. Reviewer: {{ $activity->reviewer_name ?: 'Not specified' }}.</p>
