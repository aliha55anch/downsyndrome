{{-- Shows where the visitor is. Expects $crumbs: a list of [label, url|null]; the last item is the current page. --}}
<nav class="ap-breadcrumb" aria-label="Breadcrumb">
    <ol>
        @foreach ($crumbs as [$label, $url])
            <li>
                @if ($url && ! $loop->last)
                    <a href="{{ $url }}">{{ $label }}</a>
                @else
                    <span aria-current="page">{{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
