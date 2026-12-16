@props(['frame', 'viewPath', 'isRoute' => false])
<turbo-frame
    id="frame-{{ $frame }}"
    @unless ($isRoute)
        src="{{ route('turbo-frame', ['frame' => $frame, 'cachekey' => Rapidez::getCacheKey()]) }}"
        loading="lazy"
        target="_top"
    @endunless
>
    @includeCached($viewPath, ['complete' => $isRoute])
    @if ($isRoute)
        <svg hidden class="hidden">
            @stack('bladeicons')
        </svg>
    @endif
</turbo-frame>
