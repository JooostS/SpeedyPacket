<x-layouts.app title="Inloggen">
    <x-card class="mx-auto max-w-md">
        <img src="{{ asset('images/logo.png') }}" alt="" class="mx-auto h-28 w-auto">

        <h1 class="mt-6 text-center text-3xl font-bold text-rust-brown">Inloggen</h1>

        <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-5">
            @csrf
            <x-field name="email" label="E-mailadres" type="email" autocomplete="username" placeholder="naam@voorbeeld.nl" :required="false" />
            <x-field name="password" label="Wachtwoord" type="password" autocomplete="current-password" :required="false" />

            <x-button class="w-full">Volgende</x-button>
        </form>

        <p class="mt-6 text-center">Nog geen account? <a href="{{ route('register') }}" class="underline">Registreren</a></p>
    </x-card>
</x-layouts.app>
