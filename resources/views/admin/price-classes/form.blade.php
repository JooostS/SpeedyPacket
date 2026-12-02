@php($isNew = ! $priceClass->exists)

<x-layouts.app :title="$isNew ? 'Klasse toevoegen' : 'Klasse bewerken'">
    <x-card class="mx-auto max-w-lg">
        <h1 class="text-3xl font-bold text-rust-brown">{{ $isNew ? 'Klasse toevoegen' : 'Klasse bewerken' }}</h1>
        <p class="mt-2">Een zwaardere klasse moet ook minstens zo groot en duurder zijn dan de klasse daarvoor, anders sluiten de klassen niet op elkaar aan.</p>

        <form method="POST" action="{{ $isNew ? route('admin.price-classes.store') : route('admin.price-classes.update', $priceClass) }}" class="mt-6 space-y-5">
            @csrf
            @unless ($isNew)
                @method('PUT')
            @endunless

            <x-field name="name" label="Naam" :value="$priceClass->name" />
            <x-field name="max_weight_kg" label="Maximumgewicht (kg)" placeholder="2,5" :value="$isNew ? null : rtrim(rtrim(number_format($priceClass->max_weight_g / 1000, 3, ',', ''), '0'), ',')" />
            <x-field name="max_dimension_cm" label="Grootste zijde (cm)" type="number" :value="$priceClass->max_dimension_cm" min="1" />
            <x-field name="price" label="Prijs (€)" placeholder="6,95" :value="$isNew ? null : number_format((float) $priceClass->price, 2, ',', '')" />

            <div class="flex flex-wrap gap-3">
                <x-button>Opslaan</x-button>
                <x-button :href="route('admin.price-classes.index')" variant="outline">Annuleren</x-button>
            </div>
        </form>
    </x-card>
</x-layouts.app>
