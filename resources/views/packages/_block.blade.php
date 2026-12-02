{{-- Eén pakketblok. $index hoort bij de veldnamen (packages[0][...]), $number is het getal in de kop. --}}
@php
    $field = fn (string $name) => "packages[{$index}][{$name}]";
@endphp

<x-card data-block class="mt-6 first:mt-0">
    <h2 class="text-2xl font-bold text-rust-brown">Pakket {{ $number }}</h2>

    <div class="mt-4 grid gap-x-6 gap-y-5 md:grid-cols-2">
        <x-field :name="$field('recipient_name')" label="Naam ontvanger" placeholder="M. Bakker" />
        <x-field :name="$field('recipient_email')" label="E-mail ontvanger (voor track & trace)" type="email" placeholder="m.bakker@mail.nl" />
    </div>

    <div class="mt-5 grid gap-x-6 gap-y-5 md:grid-cols-12">
        <div class="md:col-span-4">
            <x-field :name="$field('street')" label="Straat + huisnummer" placeholder="Dorpsstraat 4" />
        </div>
        <div class="md:col-span-3">
            <x-field :name="$field('postcode')" label="Postcode" placeholder="2801 AB" />
        </div>
        <div class="md:col-span-3">
            <x-field :name="$field('city')" label="Woonplaats" placeholder="Gouda" />
        </div>
        <div class="md:col-span-2">
            <x-field :name="$field('delivery_date')" label="Bezorgdatum" type="date" :min="today()->toDateString()" />
        </div>
    </div>

    <div class="mt-5 grid gap-x-6 gap-y-5 sm:grid-cols-2 md:grid-cols-5">
        <x-field :name="$field('weight_kg')" label="Gewicht (kg)" placeholder="2,4" inputmode="decimal" />
        <x-field :name="$field('length_cm')" label="Lengte (cm)" type="number" min="1" placeholder="30" />
        <x-field :name="$field('width_cm')" label="Breedte (cm)" type="number" min="1" placeholder="20" />
        <x-field :name="$field('height_cm')" label="Hoogte (cm)" type="number" min="1" placeholder="15" />
        {{-- Alleen ter informatie: de prijs wordt bij het aanmelden opnieuw uit de prijstabel bepaald --}}
        <x-field :name="$field('price')" label="Prijs (uit prijstabel)" placeholder="Volgt uit de prijstabel" :required="false" readonly tabindex="-1" class="bg-sand/20" />
    </div>
</x-card>
