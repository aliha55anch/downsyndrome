{{-- Previous / Next buttons. Expects $current, $total and $prev / $next as [url, label] or null. --}}
<nav class="ap-pager" aria-label="Move between sections">
    @if ($prev)
        <a class="btn btn-outline ap-pager-btn" href="{{ $prev[0] }}" rel="prev"><span aria-hidden="true">←</span> {{ $prev[1] }}</a>
    @else
        <span class="btn btn-outline ap-pager-btn is-disabled" aria-disabled="true"><span aria-hidden="true">←</span> Previous</span>
    @endif
    <span class="ap-pager-count">{{ $current }} of {{ $total }}</span>
    @if ($next)
        <a class="btn btn-blue ap-pager-btn" href="{{ $next[0] }}" rel="next">{{ $next[1] }} <span aria-hidden="true">→</span></a>
    @else
        <span class="btn btn-blue ap-pager-btn is-disabled" aria-disabled="true">Next <span aria-hidden="true">→</span></span>
    @endif
</nav>
