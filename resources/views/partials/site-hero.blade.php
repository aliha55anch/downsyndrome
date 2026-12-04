{{--
    Shared hero used on the main public pages (Home, About, Activities,
    Professional Consultancy, Contact) so they all share one look.

    Parameters:
      eyebrow  – short label above the heading
      title    – heading text
      accent   – optional highlighted end of the heading
      lead     – one or two sentences under the heading
      image    – path under public/assets/images
      imageAlt – alt text for the image
      actions  – optional list of [label, url, 'primary'|'ghost'] links
      level    – 'home' for a slightly taller version on the home page
--}}
<section class="site-hero{{ ($level ?? null) === 'home' ? ' site-hero--home' : '' }}">
    <div class="container site-hero__inner">
        <div class="site-hero__copy">
            <span class="site-hero__eyebrow">{{ $eyebrow }}</span>
            <h1>{{ $title }}@isset($accent) <span>{{ $accent }}</span>@endisset</h1>
            <p>{{ $lead }}</p>
            @if(! empty($actions))
                <div class="site-hero__actions">
                    @foreach($actions as [$actionLabel, $actionUrl, $actionStyle])
                        <a class="site-hero__btn site-hero__btn--{{ $actionStyle }}" href="{{ $actionUrl }}">{{ $actionLabel }}</a>
                    @endforeach
                </div>
            @endif
        </div>
        <figure class="site-hero__media">
            <img src="{{ asset('assets/images/'.$image) }}" alt="{{ $imageAlt }}" loading="eager" decoding="async">
        </figure>
    </div>
</section>
