<x-layouts.app title="Kaart" :share-location="$round->isActive()">
    <div class="mx-auto max-w-5xl">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h1 class="text-3xl font-bold text-rust-brown">Kaart</h1>
            <a href="{{ route('courier.index') }}" class="font-bold text-burnt-orange underline">Naar de bezorglijst</a>
        </div>

        @if ($stops->isEmpty())
            <x-card class="mt-6">
                <p class="text-lg">Geen bezorgingen vandaag</p>
            </x-card>
        @else
            <p class="mt-2">Tik op een nummer voor het adres. De blauwe stip is waar u nu bent.</p>

            {{-- De kaart wordt gevuld door resources/js/courier-map.js; de lijst eronder is voor wie de kaart niet kan gebruiken --}}
            <div
                data-courier-map
                data-stops="{{ json_encode($mapStops) }}"
                class="relative z-0 mt-4 h-[65vh] min-h-80 overflow-hidden rounded-3xl border-2 border-sand bg-cream"
            ></div>

            <p class="mt-3 flex flex-wrap items-center gap-x-6 gap-y-1 text-sm">
                <span class="flex items-center gap-2"><span class="inline-block size-4 rounded-full bg-burnt-orange"></span> Nog te bezorgen</span>
                <span class="flex items-center gap-2"><span class="inline-block size-4 rounded-full bg-mustard"></span> Afgerond</span>
            </p>

            @php($notLocated = $stops->filter(fn ($stop) => ! $stop->package->hasLocation()))

            @if ($notLocated->isNotEmpty())
                <x-card class="mt-6 !p-5">
                    <p class="font-bold text-rust-brown">Niet op de kaart gevonden</p>
                    <p class="mt-1">Van deze adressen kon de plek niet worden bepaald. Ze staan wel in de bezorglijst.</p>
                    <ul class="mt-3 space-y-1">
                        @foreach ($notLocated as $stop)
                            <li>
                                <a href="{{ route('courier.stops.show', $stop) }}" class="underline">
                                    {{ $stop->package->delivery_street }} {{ $stop->package->delivery_house_number }}, {{ $stop->package->formattedPostcode() }} {{ $stop->package->delivery_city }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        @endif
    </div>
</x-layouts.app>
