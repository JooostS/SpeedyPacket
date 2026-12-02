@php($isNew = ! $user->exists)
@php($selectClasses = 'mt-1 w-full rounded-xl border-2 border-sand bg-white px-4 py-3 text-bark focus:border-burnt-orange focus:outline-none')

<x-layouts.app :title="$isNew ? 'Gebruiker aanmaken' : 'Gebruiker bewerken'">
    <x-card class="mx-auto max-w-2xl">
        <h1 class="text-3xl font-bold text-rust-brown">{{ $isNew ? 'Gebruiker aanmaken' : 'Gebruiker bewerken' }}</h1>
        @if ($isNew)
            <p class="mt-2">De gebruiker krijgt een e-mail met een tijdelijk wachtwoord en kiest bij de eerste login een eigen wachtwoord en koppelt 2FA.</p>
        @endif

        <form method="POST" action="{{ $isNew ? route('admin.users.store') : route('admin.users.update', $user) }}" class="mt-6 space-y-5">
            @csrf
            @unless ($isNew)
                @method('PUT')
            @endunless

            <div>
                <label for="role" class="block font-bold text-rust-brown">Rol <span aria-hidden="true">*</span></label>
                <select id="role" name="role" class="{{ $selectClasses }} @error('role') border-autumn-red @enderror">
                    <option value="">Kies een rol</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->name }}" @selected(old('role', $user->role?->name) === $role->name)>{{ $role->label() }}</option>
                    @endforeach
                </select>
                @error('role')<p class="mt-1 text-sm text-autumn-red">{{ $message }}</p>@enderror
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="province_id" class="block font-bold text-rust-brown">Rayon (alleen koerier)</label>
                    <select id="province_id" name="province_id" class="{{ $selectClasses }} @error('province_id') border-autumn-red @enderror">
                        <option value="">Geen rayon</option>
                        @foreach ($provinces as $province)
                            <option value="{{ $province->id }}" @selected((int) old('province_id', $user->province_id) === $province->id)>{{ $province->name }}</option>
                        @endforeach
                    </select>
                    @error('province_id')<p class="mt-1 text-sm text-autumn-red">{{ $message }}</p>@enderror
                </div>
                <x-field name="company_name" label="Bedrijfsnaam (alleen verzender)" :required="false" :value="$user->company_name" />
            </div>

            <x-field name="name" label="Naam" autocomplete="off" :value="$user->name" />
            <x-field name="email" label="E-mailadres" type="email" autocomplete="off" :value="$user->email" />
            <x-field name="phone" label="Telefoonnummer" type="tel" autocomplete="off" :value="$user->phone" />

            <div class="grid gap-5 sm:grid-cols-[2fr_1fr]">
                <x-field name="street" label="Straat" autocomplete="off" :value="$user->street" />
                <x-field name="house_number" label="Huisnummer" autocomplete="off" :value="$user->house_number" />
            </div>
            <div class="grid gap-5 sm:grid-cols-[1fr_2fr]">
                <x-field name="postcode" label="Postcode" autocomplete="off" placeholder="1234 AB" :value="$user->exists ? $user->formattedPostcode() : null" />
                <x-field name="city" label="Woonplaats" autocomplete="off" :value="$user->city" />
            </div>

            <div class="flex flex-wrap gap-3">
                <x-button>{{ $isNew ? 'Account aanmaken' : 'Opslaan' }}</x-button>
                <x-button :href="$isNew ? route('admin.users.index') : route('admin.users.show', $user)" variant="outline">Annuleren</x-button>
            </div>
        </form>
    </x-card>
</x-layouts.app>
