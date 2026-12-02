@props(['title' => null, 'shareLocation' => false, 'refresh' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Pagina's met actuele gegevens laden zichzelf opnieuw na dit aantal seconden --}}
    @if ($refresh)
        <meta http-equiv="refresh" content="{{ $refresh }}">
    @endif
    <title>{{ $title ? $title.' – ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- data-share-location: de telefoon van de koerier geeft zijn positie door tijdens een lopende ronde (UC-33) --}}
<body class="min-h-screen bg-cream font-sans text-bark antialiased" @if ($shareLocation) data-share-location="{{ route('courier.location') }}" @endif>
    @php($user = auth()->user())
    {{-- Het menu en de rol tonen we pas na geslaagde 2FA (BR-09) --}}
    @php($twoFactorPassed = $user && session('two_factor_passed'))

    <header class="bg-rust-brown print:hidden">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 gap-y-3 px-4 py-4 sm:px-6">
            {{-- Logo op een witte achtergrond voor contrast (FO 8.1) --}}
            <a href="{{ $user ? route('start') : '/' }}" class="rounded-lg bg-white px-2 py-1">
                <img src="{{ asset('images/logo.png') }}" alt="{{ config('app.name') }}" class="h-12 w-auto">
            </a>

            <nav class="flex flex-wrap items-center gap-x-6 gap-y-1" aria-label="Hoofdmenu">
                @if ($twoFactorPassed && $user->hasRole(\App\Models\Role::SENDER))
                    <x-nav-link :href="route('packages.index')" :active="request()->routeIs('packages.index', 'packages.show')">Mijn pakketten</x-nav-link>
                    <x-nav-link :href="route('packages.create')" :active="request()->routeIs('packages.create')">Pakket aanmelden</x-nav-link>
                    <x-nav-link :href="route('packages.labels')" :active="request()->routeIs('packages.labels')">Labels</x-nav-link>
                @elseif ($twoFactorPassed && $user->hasRole(\App\Models\Role::DC_EMPLOYEE, \App\Models\Role::DC_COORDINATOR))
                    <x-nav-link :href="route('scan')" :active="request()->routeIs('scan')">Scannen</x-nav-link>
                    <x-nav-link :href="route('manual')" :active="request()->routeIs('manual')">Handmatig</x-nav-link>
                    <x-nav-link :href="route('dc.packages.index')" :active="request()->routeIs('dc.packages.*')">Pakketten</x-nav-link>
                @elseif ($twoFactorPassed && $user->hasRole(\App\Models\Role::ADMIN))
                    <x-nav-link :href="route('start')" :active="request()->routeIs('start')">Overzicht</x-nav-link>
                    <x-nav-link :href="route('dc.packages.index')" :active="request()->routeIs('dc.packages.*')">Pakketten</x-nav-link>
                    <x-nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')">Gebruikers</x-nav-link>
                    <x-nav-link :href="route('admin.price-classes.index')" :active="request()->routeIs('admin.price-classes.*')">Prijsklassen</x-nav-link>
                @elseif ($twoFactorPassed && $user->hasRole(\App\Models\Role::COURIER))
                    <x-nav-link :href="route('start')" :active="request()->routeIs('start')">Overzicht</x-nav-link>
                    <x-nav-link :href="route('courier.index')" :active="request()->routeIs('courier.*') && ! request()->routeIs('courier.map')">Bezorglijst</x-nav-link>
                    <x-nav-link :href="route('courier.map')" :active="request()->routeIs('courier.map')">Kaart</x-nav-link>
                    <x-nav-link :href="route('traffic')" :active="request()->routeIs('traffic')">Verkeer</x-nav-link>
                    <x-nav-link :href="route('scan')" :active="request()->routeIs('scan')">Scannen</x-nav-link>
                @elseif ($twoFactorPassed && $user->hasRole(\App\Models\Role::RECIPIENT))
                    <x-nav-link :href="route('my-packages.index')" :active="request()->routeIs('my-packages.*')">Mijn pakketten</x-nav-link>
                @elseif (! $user)
                    <x-nav-link :href="route('login')" :active="request()->routeIs('login')">Inloggen</x-nav-link>
                    <x-nav-link :href="route('register')" :active="request()->routeIs('register')">Registreren</x-nav-link>
                @endif
            </nav>

            <div class="ms-auto flex items-center gap-5 text-white">
                @if ($twoFactorPassed)
                    <span class="rounded-full bg-white/15 px-4 py-1">
                        {{ $user->role->label() }}@if ($user->company_name) · {{ $user->company_name }}@elseif ($user->hasRole(\App\Models\Role::DC_EMPLOYEE, \App\Models\Role::DC_COORDINATOR)) · {{ $user->name }}@endif
                    </span>
                @elseif (! $user)
                    {{-- Op een telefoon is dit alleen ruimte kwijt; de menulinks zeggen al dat u kunt inloggen --}}
                    <span class="hidden rounded-full bg-white/15 px-4 py-1 sm:inline">Niet ingelogd</span>
                @endif

                @if ($user)
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-lg hover:underline">Uitloggen</button>
                    </form>
                @endif
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
        @if (session('flash'))
            <p role="status" class="mb-6 rounded-xl bg-mustard/30 px-5 py-3 font-bold text-rust-brown">{{ session('flash') }}</p>
        @endif

        {{ $slot }}
    </main>

</body>
</html>
