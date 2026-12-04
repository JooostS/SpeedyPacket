<x-layouts.app :title="'Retourbon '.$package->package_number">
    <div class="mx-auto max-w-3xl">
        <div class="print:hidden">
            @include('my-packages._tabs')

            <p>Print de retourbon, of sla hem op als PDF via het afdrukvenster. Plak hem op het pakket en lever het in bij SpeedyPacket.</p>

            <x-button type="button" onclick="window.print()" class="mt-4">Retourbon printen of opslaan als PDF</x-button>
        </div>

        {{-- De bon zelf, zoals in het ontwerp (S-10): inhoud is "eigen invulling" volgens het PvE --}}
        <article class="mt-6 border border-sand bg-white p-8 text-bark print:mt-0 print:break-inside-avoid print:border-0" aria-label="Retourbon {{ $package->package_number }}">
            <header class="flex items-start justify-between gap-4">
                <img src="{{ asset('images/logo.png') }}" alt="{{ config('app.name') }}" class="h-16 w-auto">
                <div class="text-right">
                    <p class="text-4xl font-bold text-rust-brown">RETOURBON</p>
                    <p>Pakketnummer {{ $package->package_number }}</p>
                </div>
            </header>

            <hr class="my-6 border-t-4 border-rust-brown">

            <div class="grid gap-6 sm:grid-cols-2">
                <div>
                    <p class="text-lg font-bold">Retour naar (verzender)</p>
                    <p class="mt-1">
                        {{ $package->sender->company_name ?? $package->sender->name }}<br>
                        {{ $package->sender->street }} {{ $package->sender->house_number }}<br>
                        {{ $package->sender->formattedPostcode() }} {{ $package->sender->city }}
                    </p>
                </div>
                <div>
                    <p class="text-lg font-bold">Van (ontvanger)</p>
                    <p class="mt-1">
                        {{ $package->recipient_name }}<br>
                        {{ $package->delivery_street }} {{ $package->delivery_house_number }}<br>
                        {{ $package->formattedPostcode() }} {{ $package->delivery_city }}
                    </p>
                </div>
            </div>

            <div class="mt-8 grid grid-cols-[1fr_auto] items-end gap-6">
                <div class="space-y-1">
                    <p><strong>Afgeleverd op:</strong> {{ $deliveredAt->format('d-m-Y') }}</p>
                    <p><strong>Retour aangemeld op:</strong> {{ $return->created_at->format('d-m-Y') }}</p>
                    <p><strong>Retour mogelijk t/m:</strong> {{ $return->return_deadline->format('d-m-Y') }} ({{ \App\Models\PackageReturn::TERM_DAYS }} dagen)</p>
                    <p><strong>Reden:</strong> {{ $return->reasonLabel() }}@if ($return->remarks) – {{ $return->remarks }}@endif</p>
                    <p><strong>Retourkosten:</strong> {{ $return->costLabel() }}</p>
                </div>

                {{-- De QR-code met alleen de token van deze retour (BR-01) --}}
                <img src="{{ $qrCode }}" alt="QR-code van de retourbon van pakket {{ $package->package_number }}" class="size-44">
            </div>

            <p class="mt-8">1. Doe het pakket terug in de verpakking · 2. Plak deze bon erop · 3. Lever het in bij {{ config('app.name') }}.</p>
        </article>
    </div>
</x-layouts.app>
