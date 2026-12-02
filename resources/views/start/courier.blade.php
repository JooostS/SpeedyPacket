<x-layouts.app title="Start">
    {{-- Eén kolom op de telefoon; vanaf een tablet of laptop de ronde links en verkeer en scannen ernaast --}}
    <div class="mx-auto max-w-5xl">
        <x-start-header :user="$user" />

        <div class="mt-6 grid gap-4 md:grid-cols-3">
            <x-card class="!p-5 md:col-span-2 md:!p-8">
                <p class="font-bold text-rust-brown">Uw ronde vandaag{{ $province ? ' · '.$province->name : '' }}</p>

                @if (! $province)
                    <p class="mt-2 text-lg">Uw account heeft nog geen rayon. Vraag de beheerder om een provincie.</p>
                @elseif ($total === 0)
                    <p class="mt-2 text-lg">Geen bezorgingen vandaag.</p>
                @else
                    <div class="mt-3 grid gap-6 md:grid-cols-2 md:items-center">
                        <div>
                            <p class="text-5xl font-bold text-burnt-orange md:text-6xl">{{ $done }} <span class="text-2xl text-bark md:text-3xl">van {{ $total }}</span></p>
                            <p class="mt-1">{{ $round ? 'pakketten afgeleverd' : 'pakketten staan voor u klaar' }}</p>

                            @if ($round)
                                <div class="mt-3 h-3 overflow-hidden rounded-full bg-cream" role="img" aria-label="{{ $done }} van {{ $total }} stops afgerond">
                                    <div class="h-full rounded-full bg-burnt-orange" style="width: {{ round($done / $total * 100) }}%"></div>
                                </div>
                            @endif
                        </div>

                        @if ($next)
                            <a href="{{ route('courier.stops.show', $next) }}" class="block rounded-2xl border-2 border-sand p-4 hover:border-burnt-orange">
                                <span class="block text-sm font-bold text-bark/80">Volgende stop</span>
                                <span class="block text-xl font-bold text-rust-brown">{{ $next->package->delivery_street }} {{ $next->package->delivery_house_number }}</span>
                                <span class="block">{{ $next->package->formattedPostcode() }} {{ $next->package->delivery_city }} · {{ $next->package->recipient_name }}</span>
                            </a>
                        @elseif ($round && $done === $total)
                            <p class="font-bold text-rust-brown">Alle stops zijn afgerond.</p>
                        @endif
                    </div>
                @endif

                <x-button :href="route('courier.index')" class="mt-6 w-full md:w-auto">{{ $round ? 'Naar de bezorglijst' : 'Ronde starten' }}</x-button>
            </x-card>

            <div class="space-y-4">
                @if ($traffic)
                    <x-stat-tile
                        label="Verkeer in {{ $province->name }}"
                        :value="$traffic['all']"
                        :hint="$traffic['serious'] ? $traffic['serious'].' ongeval(len) of afsluiting(en)' : 'geen ongevallen of afsluitingen'"
                        :href="route('traffic')"
                        :tone="$traffic['serious'] ? 'alert' : 'default'"
                    />
                @endif

                <x-button :href="route('scan')" variant="outline" class="w-full">Pakket scannen</x-button>
            </div>
        </div>
    </div>
</x-layouts.app>
