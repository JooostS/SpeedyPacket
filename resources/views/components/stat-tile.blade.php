@props(['label', 'value', 'hint' => null, 'href' => null, 'tone' => 'default'])

{{-- Een cijfer met uitleg; met href is de hele tegel een link. tone="alert" kleurt de tegel roze: hier moet iets gebeuren. --}}
@php($classes = 'block rounded-2xl border-2 p-5 '.($tone === 'alert' ? 'border-autumn-red/40 bg-blush' : 'border-sand bg-white').($href ? ' hover:border-burnt-orange focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-warm-orange' : ''))

<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => $classes]) }}>
    <p class="font-bold text-rust-brown">{{ $label }}</p>
    <p class="mt-1 text-4xl font-bold {{ $tone === 'alert' ? 'text-autumn-red' : 'text-burnt-orange' }}">{{ $value }}</p>
    @if ($hint)
        <p class="mt-1 text-sm">{{ $hint }}</p>
    @endif
</{{ $href ? 'a' : 'div' }}>
