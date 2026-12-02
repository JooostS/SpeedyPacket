<x-layouts.app title="Start">
    <x-start-header :user="$user" intro="Gebruikers, prijzen en de prestaties van het systeem." />

    <div class="mt-8 grid gap-4 sm:grid-cols-3">
        <x-stat-tile label="Actieve gebruikers" :value="$users" :href="route('admin.users.index')" />
        <x-stat-tile
            label="Zonder 2FA"
            :value="$withoutTwoFactor"
            :hint="$withoutTwoFactor ? 'hebben nog niet gekoppeld' : 'iedereen heeft 2FA'"
            :href="route('admin.users.index')"
            :tone="$withoutTwoFactor ? 'alert' : 'default'"
        />
        <x-stat-tile label="Te factureren" :value="$unbilled" hint="afgeleverd, nog niet uitgelezen" />
    </div>

    @include('start._dashboard')
</x-layouts.app>
