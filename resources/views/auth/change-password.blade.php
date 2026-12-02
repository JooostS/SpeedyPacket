<x-layouts.app title="Wachtwoord kiezen">
    <x-card class="mx-auto max-w-md">
        <h1 class="text-center text-3xl font-bold text-rust-brown">Kies uw eigen wachtwoord</h1>
        <p class="mt-3 text-center">U logde in met een tijdelijk wachtwoord. Kies nu een wachtwoord dat alleen u kent.</p>

        <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-5">
            @csrf
            @method('PUT')
            <x-field name="password" label="Nieuw wachtwoord" type="password" autocomplete="new-password" />
            <x-field name="password_confirmation" label="Herhaal het wachtwoord" type="password" autocomplete="new-password" />

            <x-button class="w-full">Wachtwoord opslaan</x-button>
        </form>
    </x-card>
</x-layouts.app>
