<x-layouts.app title="Registreren">
    <x-card class="mx-auto max-w-4xl">
        <h1 class="text-4xl font-bold text-rust-brown">Account aanmaken</h1>
        <p class="mt-2">Verzenders en ontvangers registreren zichzelf. Alle velden met * zijn verplicht.</p>

        {{-- "group" laat het bedrijfsveld verdwijnen zodra "ontvanger" is gekozen, zonder JavaScript --}}
        <form method="POST" action="{{ route('register.store') }}" class="group mt-6">
            @csrf

            <fieldset>
                <legend class="sr-only">Ik ben</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach (['sender' => 'Ik ben verzender (webshop)', 'recipient' => 'Ik ben ontvanger'] as $value => $text)
                        <label class="cursor-pointer">
                            <input
                                type="radio" id="role-{{ $value }}" name="role" value="{{ $value }}"
                                class="peer sr-only" @checked(old('role', 'sender') === $value)
                            >
                            <span class="block rounded-xl border-2 border-burnt-orange bg-white px-4 py-3 text-center text-lg font-bold text-rust-brown peer-checked:bg-burnt-orange peer-checked:text-white peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-warm-orange">{{ $text }}</span>
                        </label>
                    @endforeach
                </div>
                @error('role')
                    <p class="mt-1 text-sm text-autumn-red">{{ $message }}</p>
                @enderror
            </fieldset>

            <div class="mt-6 grid gap-x-6 gap-y-5 md:grid-cols-2">
                <x-field name="name" label="Naam" autocomplete="name" placeholder="Jan de Vries" />
                <div class="group-has-[#role-recipient:checked]:hidden">
                    <x-field name="company_name" label="Bedrijfsnaam (webshop)" autocomplete="organization" placeholder="Webshop B.V." />
                </div>

                <div class="grid gap-x-4 gap-y-5 sm:grid-cols-12 md:col-span-2">
                    <div class="sm:col-span-5">
                        <x-field name="street" label="Straat" autocomplete="address-line1" placeholder="Hoofdstraat" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-field name="house_number" label="Nr." placeholder="12" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-field name="postcode" label="Postcode" autocomplete="postal-code" placeholder="1234 AB" />
                    </div>
                    <div class="sm:col-span-3">
                        <x-field name="city" label="Woonplaats" autocomplete="address-level2" placeholder="Amsterdam" />
                    </div>
                </div>

                <x-field name="phone" label="Telefoonnummer" type="tel" autocomplete="tel" placeholder="06 12345678" />
                <x-field name="email" label="E-mailadres" type="email" autocomplete="email" placeholder="jan@webshop.nl" />
                <x-field name="password" label="Wachtwoord" type="password" autocomplete="new-password" />
                <x-field name="password_confirmation" label="Herhaal wachtwoord" type="password" autocomplete="new-password" />
            </div>

            <x-button class="mt-8">Account aanmaken en 2FA instellen</x-button>
        </form>

        <p class="mt-6">Heeft u al een account? <a href="{{ route('login') }}" class="underline">Inloggen</a></p>
    </x-card>
</x-layouts.app>
