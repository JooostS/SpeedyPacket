@props(['variant' => 'primary', 'href' => null])

@php
    $classes = 'inline-flex items-center justify-center rounded-xl border-2 border-burnt-orange px-6 py-3 font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-warm-orange '
        .($variant === 'primary' ? 'bg-burnt-orange text-white hover:bg-rust-brown hover:border-rust-brown' : 'bg-white text-rust-brown hover:bg-cream');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'submit', 'class' => $classes]) }}>{{ $slot }}</button>
@endif
