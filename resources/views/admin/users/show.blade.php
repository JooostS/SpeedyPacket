@php($labels = ['role_id' => 'Rol', 'province_id' => 'Rayon', 'company_name' => 'Bedrijfsnaam', 'name' => 'Naam', 'email' => 'E-mailadres', 'phone' => 'Telefoonnummer', 'street' => 'Straat', 'house_number' => 'Huisnummer', 'postcode' => 'Postcode', 'city' => 'Woonplaats', 'two_factor' => '2FA', 'is_active' => 'Status'])

<x-layouts.app :title="$user->name">
    <a href="{{ route('admin.users.index') }}" class="underline">‹ Alle gebruikers</a>

    <div class="mt-4 flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-4xl font-bold text-rust-brown">{{ $user->name }}</h1>
        <div class="flex flex-wrap gap-3">
            <x-button :href="route('admin.users.edit', $user)" variant="outline">Bewerken</x-button>
            @if ($user->is_active)
                <x-button :href="route('admin.users.deactivate', $user)" variant="outline">Deactiveren</x-button>
            @else
                <form method="POST" action="{{ route('admin.users.activate', $user) }}">
                    @csrf
                    <x-button variant="outline">Activeren</x-button>
                </form>
            @endif
        </div>
    </div>

    <x-card class="mt-6">
        <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
            <div><dt class="font-bold text-rust-brown">Rol</dt><dd>{{ $user->role->label() }}</dd></div>
            <div>
                <dt class="font-bold text-rust-brown">Status</dt>
                <dd>
                    <x-status-badge :tone="$user->is_active ? 'mustard' : 'blush'">{{ $user->is_active ? 'Actief' : 'Gedeactiveerd' }}</x-status-badge>
                    @if ($user->must_change_password)
                        <x-status-badge tone="orange">Tijdelijk wachtwoord</x-status-badge>
                    @endif
                </dd>
            </div>
            <div><dt class="font-bold text-rust-brown">E-mailadres</dt><dd>{{ $user->email }}</dd></div>
            <div><dt class="font-bold text-rust-brown">Telefoonnummer</dt><dd>{{ $user->phone }}</dd></div>
            <div><dt class="font-bold text-rust-brown">Adres</dt><dd>{{ $user->street }} {{ $user->house_number }}, {{ $user->formattedPostcode() }} {{ $user->city }}</dd></div>
            @if ($user->company_name)
                <div><dt class="font-bold text-rust-brown">Bedrijf</dt><dd>{{ $user->company_name }}</dd></div>
            @endif
            @if ($user->province)
                <div><dt class="font-bold text-rust-brown">Rayon</dt><dd>{{ $user->province->name }}</dd></div>
            @endif
            <div>
                <dt class="font-bold text-rust-brown">Tweestapsverificatie</dt>
                <dd class="flex flex-wrap items-center gap-3">
                    <x-status-badge :tone="$user->hasTwoFactor() ? 'mustard' : 'orange'">{{ $user->hasTwoFactor() ? 'Ingesteld' : 'Niet ingesteld' }}</x-status-badge>
                    @if ($user->hasTwoFactor())
                        <form method="POST" action="{{ route('admin.users.two-factor-reset', $user) }}">
                            @csrf
                            <button class="underline">2FA resetten</button>
                        </form>
                    @endif
                </dd>
            </div>
        </dl>
    </x-card>

    <h2 class="mt-10 text-2xl font-bold text-rust-brown">Wijzigingen</h2>
    <div class="mt-4 overflow-x-auto rounded-2xl border border-sand/60 bg-white">
        <table class="stack-table w-full text-left md:min-w-[40rem]">
            <thead class="bg-rust-brown text-white">
                <tr>
                    <th scope="col" class="px-5 py-4">Wanneer</th>
                    <th scope="col" class="px-5 py-4">Door</th>
                    <th scope="col" class="px-5 py-4">Veld</th>
                    <th scope="col" class="px-5 py-4">Was</th>
                    <th scope="col" class="px-5 py-4">Wordt</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($history as $change)
                    <tr class="border-t border-sand/60 odd:bg-cream/40">
                        <td data-label="Wanneer" class="px-5 py-3">{{ $change->created_at->format('d-m-Y H:i') }}</td>
                        <td data-label="Door" class="px-5 py-3">{{ $change->user->name }}</td>
                        <td data-label="Veld" class="px-5 py-3">{{ $labels[$change->field] ?? $change->field }}</td>
                        <td data-label="Was" class="px-5 py-3">{{ $names[$change->field][$change->old_value] ?? $change->old_value ?? '–' }}</td>
                        <td data-label="Wordt" class="px-5 py-3">{{ $names[$change->field][$change->new_value] ?? $change->new_value ?? '–' }}</td>
                    </tr>
                @empty
                    <tr class="border-t border-sand/60">
                        <td colspan="5" class="px-5 py-8 text-center">Nog geen wijzigingen.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
