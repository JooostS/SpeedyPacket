@props(['href', 'active' => false])

<a
    href="{{ $href }}"
    @if ($active) aria-current="page" @endif
    {{ $attributes->class([
        // py-2: een duim raakt een hoger doel makkelijker (ca. 44 px)
        'border-b-4 py-2 text-lg',
        'border-warm-orange font-bold text-white' => $active,
        'border-transparent text-autumn-gold hover:text-white' => ! $active,
    ]) }}
>{{ $slot }}</a>
