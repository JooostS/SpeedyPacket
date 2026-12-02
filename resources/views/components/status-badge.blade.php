{{-- Kleur per fase: oranje = bij de verzender, goud = onderweg, mosterd = afgeleverd, roze = actie nodig --}}
@props(['tone' => 'gold'])

<span {{ $attributes->class([
    'inline-block whitespace-nowrap rounded-full px-3 py-1 text-sm font-bold',
    'bg-warm-orange text-rust-brown' => $tone === 'orange',
    'bg-autumn-gold text-rust-brown' => $tone === 'gold',
    'bg-mustard text-rust-brown' => $tone === 'mustard',
    'bg-blush text-autumn-red' => $tone === 'blush',
]) }}>{{ $slot }}</span>
