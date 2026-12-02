<x-layouts.app title="Niet thuis" :share-location="$stop->round->isActive()">
    <div class="mx-auto max-w-2xl">
        <h1 class="text-3xl font-bold text-rust-brown">Niet thuis</h1>
        <p class="mt-1 text-bark/80">Niemand open gedaan bij {{ $stop->package->delivery_street }} {{ $stop->package->delivery_house_number }}.</p>

        @if ($stop->isCompleted())
            <x-card class="mt-6">
                <p class="text-lg">Deze stop is al afgerond.</p>
                <x-button :href="route('courier.index')" class="mt-4 w-full">Naar de bezorglijst</x-button>
            </x-card>
        @else
            <form method="POST" action="{{ route('courier.not-home.store', $stop) }}" class="mt-6">
                @csrf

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
                    @error('choice')
                        <p class="mt-3 rounded-lg bg-blush px-3 py-2 font-bold text-autumn-red">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mt-6 space-y-3 md:flex md:space-y-0 md:gap-3">
                    <x-button name="choice" value="neighbours" class="w-full text-xl md:w-auto">Afgeleverd bij de buren</x-button>
                    <x-button name="choice" value="back" variant="outline" class="w-full text-xl md:w-auto">Terug naar verzamelpunt</x-button>
                </div>

                <p class="mt-4 rounded-xl border-2 border-dashed border-burnt-orange px-4 py-3 text-rust-brown">
                    De keuze wordt als status vastgelegd. Bij "terug naar verzamelpunt" kan de ontvanger een nieuwe datum kiezen.
                </p>
            </form>

            <p class="mt-6"><a href="{{ route('courier.stops.show', $stop) }}" class="font-bold text-burnt-orange underline">Terug naar het adres</a></p>
        @endif
    </div>
</x-layouts.app>
