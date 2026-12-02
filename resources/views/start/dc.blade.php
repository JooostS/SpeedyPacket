<x-layouts.app title="Start">
    <x-start-header :user="$user" intro="Wat er nu in het distributiecentrum en bij de rayons speelt.">
        <x-button :href="route('scan')">Scannen</x-button>
        <x-button :href="route('manual')" variant="outline">Handmatig</x-button>
        <x-button :href="route('dc.packages.index')" variant="outline">Pakketten</x-button>
    </x-start-header>

    <div class="mt-8 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-stat-tile label="Onderweg naar het DC" :value="$counts['incoming']" hint="opgehaald bij de verzender" :href="route('scan')" />
        <x-stat-tile label="In het DC" :value="$counts['in_dc']" hint="te sorteren en klaar te zetten" :href="route('dc.packages.index')" />
        <x-stat-tile label="Bij de provincies" :value="$counts['at_province']" hint="verzamelpunt tot bezorging" />
        <x-stat-tile label="Retouren" :value="$counts['returns']" hint="te ontvangen of door te sturen" :tone="$counts['returns'] ? 'alert' : 'default'" />
    </div>

    <h2 class="mt-10 text-2xl font-bold text-rust-brown">Opslagplekken per rayon</h2>
    <p class="mt-1">Bezette plekken in het DC. Een pakket krijgt een plek in de provincie van zijn afleveradres.</p>

    <ul class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($provinces as $province)
            @php($full = $province->storage_locations_count > 0 && $province->occupied_count >= $province->storage_locations_count)
            <li class="rounded-2xl border-2 bg-white p-4 {{ $full ? 'border-autumn-red/40' : 'border-sand' }}">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="font-bold text-rust-brown">{{ $province->name }}</span>
                    <span @class(['font-bold', 'text-autumn-red' => $full])>{{ $province->occupied_count }} / {{ $province->storage_locations_count }}</span>
                </div>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-cream" role="img" aria-label="{{ $province->occupied_count }} van {{ $province->storage_locations_count }} plekken bezet">
                    <div @class(['h-full rounded-full', 'bg-burnt-orange' => ! $full, 'bg-autumn-red' => $full]) style="width: {{ $province->storage_locations_count ? round($province->occupied_count / $province->storage_locations_count * 100) : 0 }}%"></div>
                </div>
                @if ($full)
                    <p class="mt-1 text-sm font-bold text-autumn-red">Vol: geen plek meer vrij</p>
                @endif
            </li>
        @endforeach
    </ul>

    {{-- De prestaties zijn er alleen voor de coördinator (UC-42); de medewerker krijgt geen $figures --}}
    @isset($figures)
        @include('start._dashboard')
    @endisset
</x-layouts.app>
