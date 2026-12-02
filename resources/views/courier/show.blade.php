<x-layouts.app title="Adresdetail" :share-location="$stop->round->isActive()">
    @php($package = $stop->package)

    <div class="mx-auto max-w-5xl">
        <p class="text-bark/80">Stop {{ $number }} van {{ $total }}</p>

        {{-- Adres en pakket naast elkaar op een groter scherm --}}
        <div class="mt-3 grid gap-4 md:grid-cols-2">
            <x-card>
                <p class="text-3xl font-bold text-rust-brown">{{ $package->delivery_street }} {{ $package->delivery_house_number }}</p>
                <p class="mt-1 text-xl">{{ $package->formattedPostcode() }} {{ $package->delivery_city }}</p>
                <p class="mt-3 text-xl">
                    {{ $package->recipient_name }}
                    {{-- Het telefoonnummer van de ontvanger is optioneel; op de telefoon belt de koerier met één tik --}}
                    @if ($package->recipient_phone)
                        · <a href="tel:{{ $package->recipient_phone }}" class="font-bold text-burnt-orange underline">{{ $package->recipient_phone }}</a>
                    @endif
                </p>
            </x-card>

            <x-card>
                <p class="text-xl font-bold text-rust-brown">Pakket {{ $package->package_number }}</p>
                <p class="mt-2 text-lg">Gewicht {{ $package->weightInKg() }} kg · {{ $package->length_cm }}×{{ $package->width_cm }}×{{ $package->height_cm }} cm</p>
                <p class="mt-1 text-lg">Bezorgdatum {{ $package->delivery_date->format('d-m-Y') }}</p>
            </x-card>
        </div>

        @if ($stop->isCompleted())
            <p class="mt-6">
                <x-status-badge :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge>
                <span class="ms-2">om {{ $stop->completed_at->format('H:i') }}</span>
            </p>
        @else
            <div class="mt-6 space-y-3 md:flex md:space-y-0 md:gap-3">
                <x-button :href="route('courier.deliver', $stop)" class="w-full text-xl md:w-auto">Scan bij aflevering</x-button>
                <x-button :href="route('courier.not-home', $stop)" variant="outline" class="w-full text-xl md:w-auto">Niet thuis</x-button>
            </div>
        @endif

        <p class="mt-6 flex flex-wrap gap-x-6 gap-y-2">
            <a href="{{ route('courier.map') }}#stop-{{ $stop->id }}" class="font-bold text-burnt-orange underline">Bekijk op de kaart</a>
            <a href="{{ route('courier.index') }}" class="font-bold text-burnt-orange underline">Terug naar de bezorglijst</a>
        </p>
    </div>
</x-layouts.app>
