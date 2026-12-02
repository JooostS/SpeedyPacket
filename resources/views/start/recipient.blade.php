<x-layouts.app title="Start">
    <x-start-header :user="$user" intro="Uw pakketten en wanneer ze bij u zijn.">
        <x-button :href="route('my-packages.index')" variant="outline">Pakket zoeken met een code</x-button>
    </x-start-header>

    <div class="mt-8 grid grid-cols-3 gap-4">
        <x-stat-tile label="Onderweg" :value="$counts['transit']" :href="route('my-packages.index')" />
        <x-stat-tile label="Afgeleverd" :value="$counts['delivered']" :href="route('my-packages.index')" />
        <x-stat-tile label="Retour" :value="$counts['return']" :href="route('my-packages.index')" />
    </div>

    <h2 class="mt-10 text-2xl font-bold text-rust-brown">Onderweg naar u</h2>
    @forelse ($transit as $package)
        @if ($loop->first)
            <ul class="mt-4 space-y-3">
        @endif
                <li>
                    <a href="{{ route('my-packages.show', $package) }}" class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl border-2 border-sand bg-white p-5 hover:border-burnt-orange">
                        <span class="min-w-0 flex-1">
                            <span class="block text-xl font-bold text-rust-brown">Van {{ $package->sender->company_name ?? $package->sender->name }}</span>
                            <span class="block">{{ $package->package_number }} · bezorging {{ $package->delivery_date->isToday() ? 'vandaag' : $package->delivery_date->format('d-m-Y') }}</span>
                        </span>
                        @if ($package->delivery_date->isToday() && $package->status->code === 'handed_to_delivery_courier')
                            <span class="rounded-full bg-burnt-orange px-3 py-1 font-bold text-white">Wordt vandaag bezorgd</span>
                        @endif
                        <x-status-badge :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge>
                        <span class="underline">Volgen ›</span>
                    </a>
                </li>
        @if ($loop->last)
            </ul>
        @endif
    @empty
        <x-card class="mt-4">
            <p class="text-lg">Er is op dit moment geen pakket naar u onderweg.</p>
            <p class="mt-1">Heeft u een track-and-tracecode uit een e-mail? <a href="{{ route('my-packages.index') }}" class="font-bold underline">Zoek uw pakket</a>.</p>
        </x-card>
    @endforelse

    @if ($returnable->isNotEmpty())
        <h2 class="mt-10 text-2xl font-bold text-rust-brown">Recent afgeleverd</h2>
        <ul class="mt-4 space-y-3">
            @foreach ($returnable as $item)
                <li class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl border-2 border-sand bg-white p-5">
                    <span class="min-w-0 flex-1">
                        <span class="block text-xl font-bold text-rust-brown">Van {{ $item['package']->sender->company_name ?? $item['package']->sender->name }}</span>
                        <span class="block">{{ $item['package']->package_number }} · retour mogelijk tot en met {{ $item['deadline']->format('d-m-Y') }}</span>
                    </span>
                    <a href="{{ route('my-packages.show', $item['package']) }}" class="underline">Details</a>
                    <x-button :href="route('my-packages.return', $item['package'])" variant="outline">Retour aanmelden</x-button>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($returns->isNotEmpty())
        <h2 class="mt-10 text-2xl font-bold text-rust-brown">Retouren</h2>
        <ul class="mt-4 space-y-3">
            @foreach ($returns as $package)
                <li>
                    <a href="{{ route('my-packages.show', $package) }}" class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl border-2 border-sand bg-white p-5 hover:border-burnt-orange">
                        <span class="min-w-0 flex-1 font-bold text-rust-brown">{{ $package->package_number }} · {{ $package->sender->company_name ?? $package->sender->name }}</span>
                        <x-status-badge :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.app>
