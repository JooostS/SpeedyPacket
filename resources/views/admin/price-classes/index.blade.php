<x-layouts.app title="Prijsklassen">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-4xl font-bold text-rust-brown">Prijsklassen</h1>
        <x-button :href="route('admin.price-classes.create')">Klasse toevoegen</x-button>
    </div>
    <p class="mt-2">Een pakket krijgt de goedkoopste klasse waar het in past. Een gewijzigde prijs geldt alleen voor nieuwe aanmeldingen; bestaande pakketten houden hun prijs.</p>

    @error('price_class')
        <p role="alert" class="mt-6 rounded-lg bg-blush px-3 py-2 font-bold text-autumn-red">{{ $message }}</p>
    @enderror

    <div class="mt-6 overflow-x-auto rounded-2xl border border-sand/60 bg-white">
        <table class="stack-table w-full text-left md:min-w-[40rem]">
            <thead class="bg-rust-brown text-white">
                <tr>
                    <th scope="col" class="px-5 py-4">Klasse</th>
                    <th scope="col" class="px-5 py-4">Tot (kg)</th>
                    <th scope="col" class="px-5 py-4">Grootste zijde (cm)</th>
                    <th scope="col" class="px-5 py-4">Prijs</th>
                    <th scope="col" class="px-5 py-4">Pakketten</th>
                    <th scope="col" class="px-5 py-4"><span class="sr-only">Acties</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($priceClasses as $priceClass)
                    <tr class="border-t border-sand/60 odd:bg-cream/40">
                        <td data-label="Klasse" class="px-5 py-4 font-bold">{{ $priceClass->name }}</td>
                        <td data-label="Tot (kg)" class="px-5 py-4">{{ rtrim(rtrim(number_format($priceClass->max_weight_g / 1000, 3, ',', ''), '0'), ',') }}</td>
                        <td data-label="Grootste zijde (cm)" class="px-5 py-4">{{ $priceClass->max_dimension_cm }}</td>
                        <td data-label="Prijs" class="px-5 py-4">€ {{ number_format((float) $priceClass->price, 2, ',', '.') }}</td>
                        <td data-label="Pakketten" class="px-5 py-4">{{ $priceClass->packages_count }}</td>
                        <td data-label="" class="space-x-4 px-5 py-4 text-right">
                            <a href="{{ route('admin.price-classes.edit', $priceClass) }}" class="underline">Bewerken</a>
                            <form method="POST" action="{{ route('admin.price-classes.destroy', $priceClass) }}" class="inline">
                                @csrf
                                @method('DELETE')
                                <button class="underline">Verwijderen</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-layouts.app>
