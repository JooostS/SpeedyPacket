<x-layouts.app title="Start">
    <x-start-header :user="$user" intro="Hier ziet u in één oogopslag hoe het met uw pakketten gaat." />

    <div class="mt-8 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-stat-tile label="Klaar te maken" :value="$counts['prepare']" hint="nog bij u" :href="route('packages.index')" />
        <x-stat-tile label="Onderweg" :value="$counts['transit']" hint="naar de ontvanger" :href="route('packages.index')" />
        <x-stat-tile label="Afgeleverd" :value="$counts['delivered']" hint="bij de ontvanger" :href="route('packages.index')" />
        <x-stat-tile label="Retour" :value="$counts['return']" hint="onderweg naar u" :href="route('packages.index')" :tone="$counts['return'] ? 'alert' : 'default'" />
    </div>

    <div class="mt-10 flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-2xl font-bold text-rust-brown">Laatst aangemeld</h2>
        @if ($recent->isNotEmpty())
            <a href="{{ route('packages.index') }}" class="font-bold underline">Alle pakketten ›</a>
        @endif
    </div>

    @if ($recent->isEmpty())
        <x-card class="mt-4 text-center">
            <p class="text-lg">U hebt nog geen pakketten aangemeld.</p>
            <x-button :href="route('packages.create')" class="mt-4">Meld uw eerste pakket aan</x-button>
        </x-card>
    @else
        <ul class="mt-4 space-y-3">
            @foreach ($recent as $package)
                <li>
                    <a href="{{ route('packages.show', $package) }}" class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl border-2 border-sand bg-white p-4 hover:border-burnt-orange">
                        <span class="font-bold text-rust-brown">{{ $package->package_number }}</span>
                        <span class="min-w-0 flex-1">{{ $package->recipient_name }} · {{ $package->delivery_city }}</span>
                        <span>{{ $package->delivery_date->format('d-m-Y') }}</span>
                        <x-status-badge :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.app>
