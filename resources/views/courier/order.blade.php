<x-layouts.app title="Volgorde" :share-location="$round->isActive()">
    <div class="mx-auto max-w-3xl">
        <h1 class="text-3xl font-bold text-rust-brown">Volgorde</h1>

        @if ($stops->isEmpty())
            <x-card class="mt-6">
                <p class="text-lg">Er zijn geen openstaande stops.</p>
            </x-card>
        @else
            <p class="mt-2">Sleep de adressen in de volgorde die u wilt rijden.</p>

            <form method="POST" action="{{ route('courier.order.update') }}" class="mt-4">
                @csrf
                @method('PUT')

                {{-- De volgorde van de lijst is de volgorde van de verborgen velden (resources/js/stop-order.js) --}}
                <ol data-stop-list class="space-y-3">
                    @foreach ($stops as $stop)
                        <li class="flex select-none items-center gap-4 rounded-2xl border-2 border-sand bg-white p-4">
                            <input type="hidden" name="stops[]" value="{{ $stop->id }}">
                            <span data-handle class="cursor-grab touch-none px-2 text-3xl leading-none text-bark" role="img" aria-label="Versleep dit adres">≡</span>
                            <span data-number class="flex size-12 shrink-0 items-center justify-center rounded-full bg-burnt-orange text-xl font-bold text-white">{{ $loop->iteration }}</span>
                            <span>
                                <span class="block text-xl font-bold text-rust-brown">{{ $stop->package->delivery_street }} {{ $stop->package->delivery_house_number }}</span>
                                <span class="block">{{ $stop->package->delivery_city }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>

                {{-- Dit formulier heeft alleen de volgorde als invoer, dus elke fout gaat daarover --}}
                @if ($errors->any())
                    <p class="mt-3 rounded-lg bg-blush px-3 py-2 font-bold text-autumn-red">{{ $errors->first() }}</p>
                @endif

                <div class="mt-6 space-y-3 md:flex md:space-y-0 md:gap-3">
                    <x-button class="w-full md:w-auto">Volgorde bevestigen</x-button>
                    <x-button :href="route('courier.index')" variant="outline" class="w-full md:w-auto">Annuleren</x-button>
                </div>
            </form>
        @endif
    </div>
</x-layouts.app>
