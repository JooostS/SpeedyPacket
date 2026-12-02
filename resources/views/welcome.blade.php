@php($stops = [
    ['Verzender', 'Ingepakt en aangemeld'],
    ['Distributiecentrum', 'Gescand en gesorteerd'],
    ['Provincie', 'Klaargezet voor de koerier'],
    ['Koerier', 'Onderweg naar u'],
    ['Voordeur', 'Bezorgd'],
])

<x-layouts.app title="Welkom">
    <section class="rounded-3xl bg-rust-brown p-6 text-white sm:p-10 lg:p-14">
        <h1 class="max-w-3xl text-4xl font-bold leading-tight sm:text-5xl lg:text-6xl">Van uw magazijn tot de deurmat.</h1>
        <p class="mt-5 max-w-xl text-lg text-cream">
            SpeedyPacket brengt pakketten naar alle twaalf provincies. In elke stap ziet u waar uw pakket is en wanneer de koerier aanbelt.
        </p>

        <div class="mt-8 flex flex-wrap gap-3">
            @auth
                <a href="{{ route('start') }}" class="inline-flex w-full items-center justify-center rounded-xl bg-warm-orange px-7 py-3 sm:w-auto text-lg font-bold text-rust-brown hover:bg-autumn-gold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Naar uw overzicht</a>
            @else
                <a href="{{ route('login') }}" class="inline-flex w-full items-center justify-center rounded-xl bg-warm-orange px-7 py-3 sm:w-auto text-lg font-bold text-rust-brown hover:bg-autumn-gold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Inloggen</a>
                <a href="{{ route('register') }}" class="inline-flex w-full items-center justify-center rounded-xl border-2 border-white/60 px-7 py-3 sm:w-auto text-lg font-bold text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Account aanmaken</a>
            @endauth
        </div>

        {{-- De reis van een pakket: dezelfde stappen als in het echte proces, het pakketje rijdt er langs (zie app.css).
             Niet op een telefoon: daar is het te groot en het kost alleen scrollen. --}}
        <div class="relative mt-14 hidden pt-14 md:block">
            <div aria-hidden="true" class="absolute inset-x-[10%] top-16 h-1 rounded-full bg-white/20">
                <div class="journey-fill h-full w-full rounded-full bg-warm-orange"></div>
            </div>

            <svg aria-hidden="true" viewBox="0 0 48 44" class="journey-parcel absolute left-[90%] top-1 w-12 -translate-x-1/2">
                <rect x="2" y="14" width="44" height="28" rx="3" fill="#FFA624" />
                <path d="M2 17 4 6a3 3 0 0 1 3-2h34a3 3 0 0 1 3 2l2 11Z" fill="#F6C26C" />
                <rect x="20" y="4" width="8" height="38" fill="#CA5B0A" />
            </svg>

            <ol aria-label="De reis van een pakket" class="grid grid-cols-5">
                @foreach ($stops as [$station, $note])
                    <li class="flex flex-col items-center text-center" style="--i: {{ $loop->index }}">
                        <span class="journey-dot size-5 rounded-full bg-warm-orange ring-4 ring-rust-brown"></span>
                        <div class="mt-4">
                            <p class="font-bold">{{ $station }}</p>
                            <p class="journey-note text-autumn-gold">{{ $note }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section id="prijzen" aria-labelledby="prices-heading" class="mt-14 grid gap-8 lg:grid-cols-2">
        <div>
            <h2 id="prices-heading" class="text-3xl font-bold text-rust-brown">Wat kost uw pakket?</h2>
            <p class="mt-3 max-w-md text-lg">Vul het gewicht en de langste zijde in. Wij kiezen de goedkoopste klasse waar uw pakket in past.</p>

            <form method="GET" action="{{ route('home') }}#prijzen" class="mt-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="weight_kg" label="Gewicht (kg)" placeholder="2,4" :value="request('weight_kg')" autocomplete="off" />
                    <x-field name="longest_cm" label="Langste zijde (cm)" type="number" placeholder="30" :value="request('longest_cm')" min="1" autocomplete="off" />
                </div>
                <x-button class="mt-5 w-full sm:w-auto">Bereken de prijs</x-button>
            </form>

            <div aria-live="polite" class="mt-6">
                @if ($quote && $quote['class'])
                    <div class="rounded-2xl border-2 border-warm-orange bg-white p-5">
                        <p>Uw pakket valt in klasse</p>
                        <p class="text-2xl font-bold text-rust-brown">{{ $quote['class']->name }}</p>
                        <p class="mt-1 text-4xl font-bold text-burnt-orange">€ {{ number_format((float) $quote['class']->price, 2, ',', '.') }}</p>
                        <p class="mt-1 text-sm">Tot {{ $quote['class']->maxWeightInKg() }} kg en {{ $quote['class']->max_dimension_cm }} cm langste zijde.</p>
                    </div>
                @elseif ($quote)
                    <p class="rounded-xl bg-blush px-4 py-3 font-bold text-autumn-red">
                        Dat is te zwaar of te groot voor onze klassen. Het grootste pakket mag {{ $quote['largest']->maxWeightInKg() }} kg wegen en {{ $quote['largest']->max_dimension_cm }} cm lang zijn.
                    </p>
                @endif
            </div>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-sand/60 bg-white self-start">
            <table class="w-full text-left text-sm sm:text-base">
                <caption class="sr-only">Prijzen per klasse</caption>
                <thead class="bg-rust-brown text-white">
                    <tr>
                        <th scope="col" class="px-3 py-3 sm:px-5 sm:py-4">Klasse</th>
                        <th scope="col" class="px-3 py-3 sm:px-5 sm:py-4">Tot (kg)</th>
                        <th scope="col" class="px-3 py-3 sm:px-5 sm:py-4"><span class="sm:hidden">Zijde</span><span class="hidden sm:inline">Langste zijde</span> (cm)</th>
                        <th scope="col" class="px-3 py-3 sm:px-5 sm:py-4">Prijs</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($priceClasses as $priceClass)
                        <tr @class(['border-t border-sand/60', 'bg-autumn-gold/40' => $quote && $quote['class']?->is($priceClass)])>
                            <th scope="row" class="px-3 py-3 sm:px-5 sm:py-4 font-bold">{{ $priceClass->name }}</th>
                            <td class="px-3 py-3 sm:px-5 sm:py-4">{{ $priceClass->maxWeightInKg() }}</td>
                            <td class="px-3 py-3 sm:px-5 sm:py-4">{{ $priceClass->max_dimension_cm }}</td>
                            <td class="whitespace-nowrap px-3 py-3 sm:px-5 sm:py-4">€ {{ number_format((float) $priceClass->price, 2, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="mt-14 grid gap-10 border-t-2 border-sand pt-10 md:grid-cols-2">
        <div>
            <h2 class="text-2xl font-bold text-rust-brown">Heeft u pakketten te versturen?</h2>
            <p class="mt-3 max-w-md text-lg">
                Meld er één of meer tegelijk aan. Elk pakket krijgt een label met een eigen QR-code, en u ziet per pakket in welke stap het zit.
            </p>
            @guest
                <p class="mt-3"><a href="{{ route('register') }}" class="font-bold text-burnt-orange underline">Maak een account aan</a></p>
            @endguest
        </div>

        <div>
            <h2 class="text-2xl font-bold text-rust-brown">Wacht u op een pakket?</h2>
            <p class="mt-3 max-w-md text-lg">
                Volg het met de code uit de e-mail. Past de bezorgdatum niet? Pas datum of adres aan tot de koerier het pakket meekrijgt. Terugsturen kan tot 30 dagen na aflevering.
            </p>
        </div>
    </section>

    <p class="mt-10 max-w-2xl">
        Werkt u als koerier of in het distributiecentrum? De beheerder maakt uw account aan en mailt u een tijdelijk wachtwoord.
        Inloggen gaat bij ons altijd met tweestapsverificatie.
    </p>
</x-layouts.app>
