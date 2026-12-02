<x-layouts.app title="Handmatig">
    <div class="mx-auto max-w-xl">
        <h1 class="text-4xl font-bold text-rust-brown">Handmatig invoeren</h1>
        <p class="mt-2">Geen scanner? Neem de gegevens over van het label.</p>

        {{-- Stap 1: het pakket opzoeken ter controle (UC-18 stap 1 en 2) --}}
        <form method="GET" action="{{ route('manual') }}" class="mt-6 space-y-4">
            <div>
                <label for="code" class="block font-bold text-rust-brown">Pakketnummer of QR-code</label>
                <input
                    id="code" name="code" type="text" value="{{ request('code') }}" placeholder="SP-000126" autocomplete="off" autocapitalize="off" spellcheck="false" data-camera-scan="submit"
                    class="mt-1 w-full rounded-xl border-2 border-sand bg-white px-4 py-3 text-bark placeholder:text-bark/50 focus:border-burnt-orange focus:outline-none"
                >
            </div>
            <x-button variant="outline">Zoeken</x-button>
        </form>

        @if ($searched && ! $package)
            <p class="mt-6 rounded-xl bg-blush px-4 py-3 font-bold text-autumn-red">Onbekend pakket. Controleer het nummer.</p>
        @endif

        @if ($result)
            <p role="status" class="mt-6 rounded-xl bg-mustard/30 px-4 py-3 font-bold text-rust-brown">
                Status vastgelegd: {{ $result['from'] }} → {{ $result['to'] }}
            </p>
        @endif

        @if ($package)
            {{-- Stap 2: de status kiezen, standaard de volgende stap (UC-18 stap 3 en 4) --}}
            <x-card class="mt-6">
                <p class="text-xl font-bold text-rust-brown">{{ $package->package_number }}</p>
                <p class="mt-1">Van {{ $package->sender->company_name ?? $package->sender->name }} aan {{ $package->recipient_name }}, {{ $package->delivery_city }}</p>
                <p class="mt-2">Huidige status: <x-status-badge :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge></p>
                <p class="mt-3">Provincie: <span class="font-bold">{{ $package->province->name }}</span></p>
                <p>Plek: <span class="text-xl font-bold text-burnt-orange">{{ $package->storageLocation?->label ?? 'nog geen plek' }}</span></p>
            </x-card>

            @if ($nextStatuses->isNotEmpty())
                <form method="POST" action="{{ route('manual.store') }}" class="mt-6 space-y-4">
                    @csrf
                    <input type="hidden" name="code" value="{{ $package->package_number }}">

                    <div>
                        <label for="status" class="block font-bold text-rust-brown">Nieuwe status</label>
                        <select id="status" name="status" class="mt-1 w-full rounded-xl border-2 border-sand bg-white px-4 py-3 text-bark focus:border-burnt-orange focus:outline-none">
                            @foreach ($nextStatuses as $next)
                                <option value="{{ $next->code }}" @selected(old('status', $nextStatuses->first()->code) === $next->code)>{{ $next->name }}</option>
                            @endforeach
                        </select>
                        @foreach (['status', 'code'] as $field)
                            @error($field)
                                <p class="mt-1 text-sm text-autumn-red">{{ $message }}</p>
                            @enderror
                        @endforeach
                    </div>

                    <x-button class="w-full">Opslaan</x-button>
                </form>
            @else
                <p class="mt-6 rounded-xl border-2 border-dashed border-burnt-orange px-4 py-3 text-rust-brown">
                    Voor dit pakket is geen vervolgstap mogelijk voor u.
                </p>
            @endif
        @endif
    </div>
</x-layouts.app>
