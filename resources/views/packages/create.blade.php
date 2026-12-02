<x-layouts.app title="Pakket aanmelden">
    <h1 class="text-4xl font-bold text-rust-brown">Pakket aanmelden</h1>
    <p class="mt-2">Vul per pakket minimaal adres, datum, gewicht en afmetingen in. Elk pakket krijgt een eigen QR-code.</p>

    {{-- package-form.js voegt blokken toe en toont de prijs uit data-price-classes --}}
    <form
        method="POST" action="{{ route('packages.store') }}" class="mt-6" novalidate
        data-package-form data-price-classes="{{ json_encode($priceClasses) }}"
    >
        @csrf

        @error('packages')
            <p class="mb-4 text-autumn-red">{{ $message }}</p>
        @enderror

        <div data-blocks>
            @foreach (array_keys(old('packages') ?: [0 => []]) as $index)
                @include('packages._block', ['index' => $index, 'number' => $loop->iteration])
            @endforeach
        </div>

        <template data-block-template>
            @include('packages._block', ['index' => '__INDEX__', 'number' => '__NUMBER__'])
        </template>

        <div class="mt-6 flex flex-wrap items-center gap-4">
            <x-button type="button" variant="outline" data-add-block>+ Nog een pakket toevoegen</x-button>
            <x-button>Aanmelden en label maken</x-button>
            <p class="rounded-xl border-2 border-dashed border-burnt-orange px-4 py-3 text-rust-brown">
                Fout in een veld? De melding staat direct onder het veld; er wordt niets opgeslagen.
            </p>
        </div>
    </form>
</x-layouts.app>
