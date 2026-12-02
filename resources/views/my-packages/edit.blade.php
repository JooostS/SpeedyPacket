<x-layouts.app :title="'Wijzigen '.$package->package_number">
    <div class="mx-auto max-w-xl">
        @include('my-packages._tabs')

        <p>Pakket {{ $package->package_number }}</p>

        @if (! $package->canRecipientEdit())
            {{-- UC-13 1a: bij de koerier of afgeleverd --}}
            <x-card class="mt-4">
                <p class="text-lg">Dit pakket is al in bezorging of afgeleverd. Wijzigen is niet meer mogelijk.</p>
            </x-card>
        @else
            <form method="POST" action="{{ route('my-packages.update', $package) }}" class="mt-4 space-y-5">
                @csrf
                @method('PUT')

                <x-field name="delivery_date" label="Bezorgdatum" type="date" :value="$package->delivery_date->format('Y-m-d')" min="{{ today()->toDateString() }}" />
                <x-field name="street" label="Straat + huisnummer" autocomplete="street-address" :value="$package->delivery_street.' '.$package->delivery_house_number" />

                <div class="grid grid-cols-2 gap-4">
                    <x-field name="postcode" label="Postcode" autocomplete="postal-code" :value="$package->formattedPostcode()" />
                    <x-field name="city" label="Plaats" autocomplete="address-level2" :value="$package->delivery_city" />
                </div>

                <p class="rounded-xl border-2 border-dashed border-burnt-orange px-4 py-3 text-rust-brown">
                    Na opslaan krijgt u een nieuwe track-and-tracecode per e-mail. De oude code vervalt.
                </p>

                <x-button class="w-full text-xl">Opslaan</x-button>
            </form>
        @endif
    </div>
</x-layouts.app>
