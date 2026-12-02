<x-layouts.app title="Scannen">
    <div class="mx-auto max-w-2xl">
        <h1 class="text-4xl font-bold text-rust-brown">Scannen</h1>

        <form method="POST" action="{{ route('scan.store') }}" class="mt-6">
            @csrf

            {{-- Een scanner typt de code zelf in het veld en drukt op Enter --}}
            <div class="rounded-3xl bg-bark p-6 text-white">
                <label for="code" class="block text-lg font-bold">QR-code of pakketnummer</label>
                <input
                    id="code" name="code" type="text" autofocus autocomplete="off" autocapitalize="off" spellcheck="false" data-camera-scan="submit"
                    @class([
                        'mt-3 w-full rounded-xl border-4 bg-white px-4 py-4 text-2xl text-bark focus:outline-none',
                        'border-warm-orange' => ! $errors->has('code'),
                        'border-autumn-red' => $errors->has('code'),
                    ])
                >
                @error('code')
                    <p class="mt-3 rounded-lg bg-blush px-3 py-2 font-bold text-autumn-red">{{ $message }}</p>
                @enderror
                <p class="mt-3 text-sm text-white/80">Scan de QR-code met de scanner. Het systeem herkent het pakket en legt de volgende status vast.</p>
            </div>

            @if ($result)
                @php($package = $result['package'])
                <x-card class="mt-6">
                    <p class="text-xl"><span class="font-bold text-rust-brown">{{ $package->package_number }}</span> herkend</p>
                    <p class="mt-2"><x-status-badge tone="mustard">{{ $result['from'] }} → {{ $result['to'] }}</x-status-badge></p>
                    {{-- Rayon en plek zijn voor het DC; de koerier die ophaalt heeft er niets aan --}}
                    @unless (auth()->user()->hasRole(\App\Models\Role::COURIER))
                        <p class="mt-4"><span class="font-bold text-rust-brown">Rayon:</span> {{ $package->province->name }}</p>
                        <p class="mt-1 text-xl"><span class="font-bold text-rust-brown">Plek:</span>
                            @if ($package->storageLocation)
                                <span class="text-4xl font-bold text-burnt-orange">{{ $package->storageLocation->label }}</span>
                            @else
                                nog geen plek
                            @endif
                        </p>
                    @endunless
                </x-card>
            @endif

            <x-button class="mt-6 w-full">{{ $result ? 'Volgende scannen' : 'Scannen' }}</x-button>
        </form>
    </div>
</x-layouts.app>
