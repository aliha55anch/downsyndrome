{{-- One activity section. Expects: $activity, $section, $isTracking, $selectedChild, $sectionStates --}}
@php
    $content = $section->content ?? [];
    $sectionState = $sectionStates->get($section->id);
    $sectionComplete = ($sectionState?->status ?? '') === 'completed';
    $isVideo = in_array($section->content_type, ['video', 'youtube'], true);
    $youtubeHost = strtolower((string) parse_url($content['url'] ?? '', PHP_URL_HOST));
    $safeYoutubeUrl = in_array($youtubeHost, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)
        && in_array(parse_url($content['url'] ?? '', PHP_URL_SCHEME), ['http', 'https'], true);
@endphp
<article id="section-{{ $section->id }}" class="activity-section ap-section" aria-label="{{ $section->title }}" style="--section-color: {{ $section->color }}"
    @if ($isTracking)
        data-track-section
        data-section-id="{{ $section->id }}"
        data-track-url="{{ route('dashboard.progress.section.track', [$activity, $section]) }}"
        data-child-id="{{ $selectedChild->id }}"
        data-content-type="{{ $section->content_type }}"
        data-completed="{{ $sectionComplete ? '1' : '0' }}"
        data-watched-percent="{{ $sectionState?->watched_percent ?? 0 }}"
        data-video-threshold-reached="{{ $isVideo && ($sectionState?->watched_percent ?? 0) >= 75 ? '1' : '0' }}"
    @endif>
    @if (! ($readerMode ?? false) && ($section->icon_path || $section->title))
        <div class="activity-section-bar">
            @if ($section->icon_path)
                <img src="{{ route('activities.section-icon', [$activity, $section]) }}" alt="">
            @endif
            @if ($section->title)
                <h2 class="section-heading ap-section-title">{{ $section->title }}</h2>
            @endif
        </div>
    @endif

    <div class="activity-section-body">
        @if ($section->content_type === 'heading')
            @php
                $font = in_array($content['font_family'] ?? '', ['Arial', 'Georgia', 'Tahoma', 'Times New Roman', 'Trebuchet MS', 'Verdana'], true) ? $content['font_family'] : 'Arial';
                $fontSize = max(20, min(48, (int) ($content['font_size'] ?? 32)));
                $fontColor = preg_match('/^#[0-9A-Fa-f]{6}$/', $content['font_color'] ?? '') ? $content['font_color'] : '#23384D';
                $alignment = in_array($content['text_align'] ?? '', ['left', 'center', 'right'], true) ? $content['text_align'] : 'left';
            @endphp
            <h3 class="activity-section-heading" style="font-family:{{ $font }};font-size:{{ $fontSize }}px;color:{{ $fontColor }};text-align:{{ $alignment }};font-weight:{{ !empty($content['bold']) ? '700' : '400' }};font-style:{{ !empty($content['italic']) ? 'italic' : 'normal' }};text-decoration:{{ !empty($content['underline']) ? 'underline' : 'none' }}">{{ $content['text'] ?? $section->title }}</h3>
        @elseif (in_array($section->content_type, ['text', 'paragraph'], true))
            @if (($content['html'] ?? '') !== '')
                <div class="rich-content">{!! \App\Support\RichTextSanitizer::sanitize($content['html']) !!}</div>
            @elseif (($content['text'] ?? '') !== '')
                <p>{{ $content['text'] }}</p>
            @endif
        @elseif ($section->content_type === 'image')
            @if ($content['media_path'] ?? null)
                <img class="activity-section-image" src="{{ route('activities.section-media', [$activity, $section]) }}" alt="{{ $content['alt'] ?? $section->title }}">
            @elseif (($content['url'] ?? null) && in_array(parse_url($content['url'], PHP_URL_SCHEME), ['http', 'https'], true))
                <img class="activity-section-image" src="{{ $content['url'] }}" alt="{{ $content['alt'] ?? $section->title }}">
            @endif
        @elseif ($section->content_type === 'video' && ($content['media_path'] ?? null))
            <div class="video-frame video-frame--uploaded"><video class="activity-section-video" data-completion-video controls playsinline preload="metadata"><source src="{{ route('activities.section-media', [$activity, $section]) }}">Your browser could not play this video. Try another browser or device.</video></div>
        @elseif (in_array($section->content_type, ['youtube', 'video'], true) && $safeYoutubeUrl)
            <div class="video-frame"><iframe data-youtube-completion src="{{ $content['url'] }}{{ str_contains($content['url'], '?') ? '&' : '?' }}enablejsapi=1&amp;origin={{ urlencode(request()->getSchemeAndHttpHost()) }}" title="{{ $section->title ?: 'YouTube video' }}" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe></div>
        @elseif ($section->content_type === 'powerpoint' && ($content['media_path'] ?? null))
            <div class="lesson-pptx-viewer" data-pptx-shell data-autoplay-delay="5000" data-pptx-frame="{{ asset('assets/pptx-frame.html') }}" data-pptx-source="{{ route('activities.section-media', [$activity, $section]) }}">
                <div class="pptx-stage" data-pptx-stage></div>
                <div class="pptx-controls">
                    <button class="btn btn-outline btn-small" type="button" data-pptx-previous disabled>Previous</button>
                    <span class="hint" data-pptx-counter aria-live="polite">Loading slides</span>
                    <button class="btn btn-outline btn-small" type="button" data-pptx-next disabled>Next</button>
                    <button class="btn btn-outline btn-small" type="button" data-pptx-play aria-pressed="false">Play slideshow</button>
                    <button class="btn btn-outline btn-small" type="button" data-pptx-fullscreen>Full screen</button>
                </div>
                <p class="pptx-status" data-pptx-status role="status" aria-live="polite">Loading presentation…</p>
            </div>
        @elseif ($section->content_type === 'pdf' && ($content['media_path'] ?? null))
            <div class="activity-section-document">
                <iframe src="{{ route('activities.section-media', [$activity, $section]) }}" title="{{ $section->title ?: 'PDF document' }}" loading="lazy"></iframe>
                <a class="btn btn-outline btn-small" href="{{ route('activities.section-media', [$activity, $section]) }}" target="_blank" rel="noopener">Open PDF in a new tab</a>
            </div>
        @elseif ($section->content_type === 'word' && ($content['media_path'] ?? null))
            <a class="btn btn-outline" data-content-open href="{{ route('activities.section-media', [$activity, $section]) }}">Download {{ $content['media_filename'] ?? 'Word document' }}</a>
        @elseif ($section->content_type === 'presentation' && ! empty($content['slides']))
            <section class="native-presentation" data-presentation>
                <div class="presentation-slide" data-slide></div>
                <div class="btn-row">
                    <button class="btn btn-outline" type="button" data-previous>Previous slide</button>
                    <span class="hint" data-counter></span>
                    <button class="btn btn-blue" type="button" data-next>Next slide</button>
                </div>
                <script type="application/json" data-slides>@json($content['slides'])</script>
            </section>
        @elseif (in_array($section->content_type, ['steps', 'materials'], true) && ! empty($content['items']))
            <ol>@foreach ($content['items'] as $item)<li>{{ $item }}</li>@endforeach</ol>
        @elseif ($section->content_type === 'external_link' && ($content['url'] ?? null) && in_array(parse_url($content['url'], PHP_URL_SCHEME), ['http', 'https'], true))
            <a href="{{ $content['url'] }}" target="_blank" rel="noopener noreferrer">{{ $section->title }}</a>
        @elseif (($content['text'] ?? '') !== '')
            <p>{{ $content['text'] }}</p>
        @endif
    </div>

    @if ($isTracking)
        <div class="section-completion-panel">
            @if ($isVideo)
                <div class="progress-track section-video-progress-track" data-section-video-track role="progressbar" aria-label="Video watched" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $sectionState?->watched_percent ?? 0 }}"><span style="width:{{ $sectionState?->watched_percent ?? 0 }}%"></span></div>
            @endif
            <span class="section-progress-status" data-section-progress-status role="status">{{ $sectionComplete ? 'Completed'.($sectionState?->completion_method ? ' · '.str_replace('_', ' ', $sectionState->completion_method) : '') : ($isVideo ? 'Video watched: '.($sectionState?->watched_percent ?? 0).'% · 75% needed' : 'Not completed') }}</span>
            <form method="POST" action="{{ route('dashboard.progress.section', [$activity, $section]) }}" @if($isVideo && ! $sectionComplete) data-why="Watch at least 75% of this video first. The bar above shows how much has been watched." @endif>
                @csrf
                <input type="hidden" name="child_id" value="{{ $selectedChild->id }}">
                <input type="hidden" name="status" value="{{ $sectionComplete ? 'not_started' : 'completed' }}">
                <button class="btn btn-outline btn-small" type="submit" @disabled($isVideo && ! $sectionComplete && ($sectionState?->watched_percent ?? 0) < 75)>{{ $sectionComplete ? 'Reset section progress' : 'Mark section complete' }}</button>
            </form>
        </div>
    @endif
</article>
