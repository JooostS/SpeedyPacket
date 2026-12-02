<x-layouts.app title="Aflevering" :share-location="$stop->round->isActive()">
    <div class="mx-auto max-w-2xl">
        <h1 class="text-3xl font-bold text-rust-brown">Aflevering</h1>
        <p class="mt-1 text-bark/80">{{ $stop->package->delivery_street }} {{ $stop->package->delivery_house_number }} · {{ $stop->package->package_number }}</p>

        @if ($stop->isCompleted())
            <x-card class="mt-6">
                <p class="text-lg">Deze stop is al afgerond.</p>
                <x-button :href="route('courier.index')" class="mt-4 w-full">Naar de bezorglijst</x-button>
            </x-card>
        @else
            <form method="POST" action="{{ route('courier.deliver.store', $stop) }}" class="mt-6">
                @csrf

                {{-- Een scanner typt de code zelf in het veld; de koerier bevestigt daarna de aflevering --}}
                <div class="rounded-3xl bg-bark p-6 text-white">
                    <label for="code" class="block text-lg font-bold">Scan de QR-code op het pakket</label>
                    <input
                        id="code" name="code" type="text" autofocus autocomplete="off" autocapitalize="off" spellcheck="false" data-camera-scan
                        @class([
                            'mt-3 w-full rounded-xl border-4 bg-white px-4 py-4 text-2xl text-bark focus:outline-none',
                            'border-warm-orange' => ! $errors->has('code'),
                            'border-autumn-red' => $errors->has('code'),
                        ])
                    >
                    @error('code')
                        <p class="mt-3 rounded-lg bg-blush px-3 py-2 font-bold text-autumn-red">{{ $message }}</p>
                    @enderror
                </div>

                <p class="mt-4 rounded-xl bg-mustard/30 px-4 py-3">Na het bevestigen wordt de status: <strong>Afgeleverd bij klant</strong>.</p>

                <div class="mt-6 space-y-3 md:flex md:space-y-0 md:gap-3">
                    <x-button class="w-full text-xl md:w-auto">Aflevering bevestigen</x-button>
                    <x-button :href="route('courier.stops.show', $stop)" variant="outline" class="w-full md:w-auto">Terug naar het adres</x-button>
                </div>
            </form>
        @endif
    </div>
</x-layouts.app>
