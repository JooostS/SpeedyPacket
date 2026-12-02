<x-layouts.app title="Tweestapsverificatie">
    <x-card class="mx-auto max-w-md">
        <h1 class="text-center text-3xl font-bold text-rust-brown">Tweestapsverificatie</h1>

        @isset($secret)
            {{-- Eerste keer: koppelen (FO UC-03) --}}
            <p class="mt-6">Koppel uw authenticator-app (bijvoorbeeld Google Authenticator) met deze sleutel:</p>
            <p class="mt-2 break-all rounded-xl bg-autumn-gold/30 p-4 font-mono font-bold text-rust-brown">{{ $secret }}</p>
            <p class="mt-2 text-sm">Op een telefoon kunt u ook <a href="{{ $otpauthUri }}" class="font-bold underline">hier tikken</a> om de app te openen.</p>

            <p class="mt-6">Bewaar deze herstelcodes op een veilige plek. Elke code werkt één keer, voor als u de app niet bij de hand hebt.</p>
            <ul class="mt-2 grid grid-cols-2 gap-1 rounded-xl bg-autumn-gold/30 p-4 font-mono text-rust-brown">
                @foreach ($recoveryCodes as $recoveryCode)
                    <li>{{ $recoveryCode }}</li>
                @endforeach
            </ul>

            <p class="mt-6">Vul daarna de 6-cijferige code uit de app in om te bevestigen.</p>
        @else
            <p class="mt-4 text-center">Vul de 6-cijferige code uit uw authenticator-app in.</p>
        @endisset

        <form method="POST" action="{{ route('two-factor.store') }}" class="mt-6 space-y-5">
            @csrf
            {{-- Eén veld in plaats van zes vakjes, want hier kan ook een herstelcode in --}}
            <x-field name="code" label="Code" autocomplete="one-time-code" autofocus :required="false" class="text-center text-2xl tracking-[0.3em]" />

            <x-button class="w-full">Inloggen</x-button>
        </form>

        @empty($secret)
            <p class="mt-6 text-center">Code kwijt? Gebruik een herstelcode.</p>
        @endempty
    </x-card>
</x-layouts.app>
