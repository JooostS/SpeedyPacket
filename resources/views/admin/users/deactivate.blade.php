<x-layouts.app title="Gebruiker deactiveren">
    <x-card class="mx-auto max-w-lg">
        <h1 class="text-3xl font-bold text-rust-brown">Gebruiker deactiveren?</h1>
        <p class="mt-3">
            <strong>{{ $user->name }}</strong> ({{ $user->role->label() }}, {{ $user->email }}) kan daarna niet meer inloggen en wordt nu uitgelogd.
            Pakketten en logs blijven bewaard.
        </p>

        @error('user')
            <p class="mt-4 rounded-lg bg-blush px-3 py-2 font-bold text-autumn-red">{{ $message }}</p>
        @enderror

        <form method="POST" action="{{ route('admin.users.deactivate.store', $user) }}" class="mt-6 flex flex-wrap gap-3">
            @csrf
            <x-button>Ja, deactiveren</x-button>
            <x-button :href="route('admin.users.show', $user)" variant="outline">Annuleren</x-button>
        </form>
    </x-card>
</x-layouts.app>
