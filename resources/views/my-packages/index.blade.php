<x-layouts.app title="Mijn pakketten">
    <h1 class="text-4xl font-bold text-rust-brown">Mijn pakketten</h1>
    <p class="mt-2">Pakketten die naar uw e-mailadres zijn aangemeld. Kies een pakket om het te volgen.</p>

    {{-- Een pakket opzoeken met de track-and-tracecode uit de e-mail (UC-11 stap 1) --}}
    <form method="POST" action="{{ route('my-packages.code') }}" class="mt-6 flex flex-wrap items-start gap-4">
        @csrf
        <div class="w-full max-w-xs">
            <label for="code" class="block font-bold text-rust-brown">Track-and-tracecode</label>
            <input
                id="code" name="code" type="text" maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false"
                value="{{ old('code') }}"
                @class([
                    'mt-1 w-full rounded-xl border-2 bg-white px-4 py-3 font-mono text-bark focus:border-burnt-orange focus:outline-none',
                    'border-sand' => ! $errors->has('code'),
                    'border-autumn-red' => $errors->has('code'),
                ])
            >
            @error('code')
                <p class="mt-1 text-sm text-autumn-red">{{ $message }}</p>
            @enderror
        </div>
        <x-button class="mt-7">Pakket zoeken</x-button>
    </form>

    <div class="mt-6 overflow-x-auto rounded-2xl border border-sand/60 bg-white">
        <table class="stack-table w-full text-left md:min-w-[40rem]">
            <thead class="bg-rust-brown text-white">
                <tr>
                    <th scope="col" class="px-5 py-4">Pakketnr.</th>
                    <th scope="col" class="px-5 py-4">Van</th>
                    <th scope="col" class="px-5 py-4">Bezorgdatum</th>
                    <th scope="col" class="px-5 py-4">Status</th>
                    <th scope="col" class="px-5 py-4">Code</th>
                    <th scope="col" class="px-5 py-4"><span class="sr-only">Actie</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($packages as $package)
                    <tr class="border-t border-sand/60 odd:bg-cream/40">
                        <td data-label="Pakketnr." class="px-5 py-4">{{ $package->package_number }}</td>
                        <td data-label="Van" class="px-5 py-4">{{ $package->sender->company_name ?? $package->sender->name }}</td>
                        <td data-label="Bezorgdatum" class="px-5 py-4">{{ $package->delivery_date->format('d-m-Y') }}</td>
                        <td data-label="Status" class="px-5 py-4"><x-status-badge :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge></td>
                        <td data-label="Code" class="px-5 py-4 font-mono">{{ $package->activeTrackingCode?->code ?? '–' }}</td>
                        <td data-label="" class="px-5 py-4 text-right"><a href="{{ route('my-packages.show', $package) }}" class="underline">Volgen</a></td>
                    </tr>
                @empty
                    <tr class="border-t border-sand/60">
                        <td colspan="6" class="px-5 py-10 text-center">Er zijn nog geen pakketten voor uw e-mailadres.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $packages->links() }}</div>
</x-layouts.app>
