<x-layouts.app title="Gebruikers">
    @php($filterClasses = 'w-full rounded-xl border-2 border-sand bg-white px-4 py-3 text-bark placeholder:text-bark/60 focus:border-burnt-orange focus:outline-none')

    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-4xl font-bold text-rust-brown">Gebruikers</h1>
        <x-button :href="route('admin.users.create')">Gebruiker aanmaken</x-button>
    </div>

    <form method="GET" action="{{ route('admin.users.index') }}" class="mt-8 grid gap-4 lg:grid-cols-[2fr_1fr_1fr_1fr_auto]">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Zoek op naam of e-mailadres…" aria-label="Zoeken" class="{{ $filterClasses }}">
        <select name="role" aria-label="Rol" class="{{ $filterClasses }}">
            <option value="">Rol: alle</option>
            @foreach ($roles as $role)
                <option value="{{ $role->id }}" @selected((int) request('role') === $role->id)>{{ $role->label() }}</option>
            @endforeach
        </select>
        <select name="two_factor" aria-label="2FA" class="{{ $filterClasses }}">
            <option value="">2FA: alle</option>
            <option value="yes" @selected(request('two_factor') === 'yes')>Ingesteld</option>
            <option value="no" @selected(request('two_factor') === 'no')>Niet ingesteld</option>
        </select>
        <select name="status" aria-label="Status" class="{{ $filterClasses }}">
            <option value="">Status: alle</option>
            <option value="active" @selected(request('status') === 'active')>Actief</option>
            <option value="inactive" @selected(request('status') === 'inactive')>Gedeactiveerd</option>
        </select>
        <x-button variant="outline">Filteren</x-button>
    </form>

    <div class="mt-6 overflow-x-auto rounded-2xl border border-sand/60 bg-white">
        <table class="stack-table w-full text-left md:min-w-[48rem]">
            <thead class="bg-rust-brown text-white">
                <tr>
                    <th scope="col" class="px-5 py-4">Naam</th>
                    <th scope="col" class="px-5 py-4">E-mailadres</th>
                    <th scope="col" class="px-5 py-4">Rol</th>
                    <th scope="col" class="px-5 py-4">2FA</th>
                    <th scope="col" class="px-5 py-4">Status</th>
                    <th scope="col" class="px-5 py-4"><span class="sr-only">Acties</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr class="border-t border-sand/60 odd:bg-cream/40">
                        <td data-label="Naam" class="px-5 py-4 font-bold">{{ $user->name }}</td>
                        <td data-label="E-mailadres" class="px-5 py-4">{{ $user->email }}</td>
                        <td data-label="Rol" class="px-5 py-4">{{ $user->role->label() }}</td>
                        <td data-label="2FA" class="px-5 py-4">
                            <x-status-badge :tone="$user->hasTwoFactor() ? 'mustard' : 'orange'">{{ $user->hasTwoFactor() ? 'Ingesteld' : 'Niet ingesteld' }}</x-status-badge>
                        </td>
                        <td data-label="Status" class="px-5 py-4">
                            <x-status-badge :tone="$user->is_active ? 'mustard' : 'blush'">{{ $user->is_active ? 'Actief' : 'Gedeactiveerd' }}</x-status-badge>
                        </td>
                        <td data-label="" class="space-x-4 px-5 py-4 text-right">
                            <a href="{{ route('admin.users.show', $user) }}" class="underline">Details</a>
                            <a href="{{ route('admin.users.edit', $user) }}" class="underline">Bewerken</a>
                        </td>
                    </tr>
                @empty
                    <tr class="border-t border-sand/60">
                        <td colspan="6" class="px-5 py-10 text-center">Geen gebruikers gevonden.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $users->links() }}</div>
</x-layouts.app>
