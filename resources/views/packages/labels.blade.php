<x-layouts.app title="Label printen">
    <div class="grid items-start gap-8 lg:grid-cols-[1fr_34rem]">
        <div class="print:hidden">
            <h1 class="text-4xl font-bold text-rust-brown">Label printen</h1>
            <p class="mt-2">Print het label en plak het op het pakket. De QR-code hoort bij precies één pakket.</p>

            @if ($packages->isNotEmpty())
                <div class="mt-6 flex flex-wrap gap-4">
                    <x-button type="button" onclick="window.print()">
                        {{ $packages->count() > 1 ? 'Alle labels printen' : 'Label printen' }}
                    </x-button>
                </div>
            @endif

            <p class="mt-6 rounded-xl border-2 border-dashed border-burnt-orange px-4 py-3 text-rust-brown">
                Op het label staan: wie verzendt, aan welke klant, gewicht in kilo en afmetingen.
            </p>
        </div>

        <div class="space-y-8">
            @forelse ($packages as $package)
                {{-- Het label zelf: wit, dikke donkere rand en een schaduw zoals een geprint etiket --}}
                <article class="border-4 border-bark bg-white p-6 text-bark shadow-[10px_10px_0_0_var(--color-sand)] print:break-inside-avoid print:shadow-none" aria-label="Verzendlabel {{ $package->package_number }}">
                    <header class="flex items-center justify-between">
                        <img src="{{ asset('images/logo.png') }}" alt="{{ config('app.name') }}" class="h-14 w-auto">
                        <p class="text-3xl font-bold">{{ $package->package_number }}</p>
                    </header>

                    <hr class="my-4 border-t-4 border-bark">

                    <div class="grid grid-cols-[1fr_auto] gap-6">
                        <div>
                            <p class="font-bold">Van:</p>
                            <p class="mt-1">
                                {{ $sender->company_name ?? $sender->name }}<br>
                                {{ $sender->street }} {{ $sender->house_number }}<br>
                                {{ $sender->formattedPostcode() }} {{ $sender->city }}
                            </p>

                            <p class="mt-6 font-bold">Aan:</p>
                            <p class="mt-1 text-2xl font-bold">{{ $package->recipient_name }}</p>
                            <p>
                                {{ $package->delivery_street }} {{ $package->delivery_house_number }}<br>
                                {{ $package->formattedPostcode() }} {{ $package->delivery_city }}
                            </p>
                        </div>

                        {{-- De QR-code met alleen de token (BR-01); koerier en DC scannen hem met de camera of een scanner --}}
                        <img src="{{ $qrCodes[$package->id] }}" alt="QR-code van pakket {{ $package->package_number }}" class="size-44">
                    </div>

                    <hr class="my-4 border-t-4 border-bark">

                    <footer class="flex flex-wrap justify-between gap-x-4 gap-y-1 text-base font-bold">
                        <span>{{ $package->weightInKg() }} kg</span>
                        <span>{{ $package->length_cm }} × {{ $package->width_cm }} × {{ $package->height_cm }} cm</span>
                        <span>Bezorgdatum {{ $package->delivery_date->format('d-m-Y') }}</span>
                    </footer>
                </article>
            @empty
                <x-card class="print:hidden">
                    Er zijn geen labels om te printen. <a href="{{ route('packages.create') }}" class="font-bold underline">Pakket aanmelden</a>
                </x-card>
            @endforelse
        </div>
    </div>
</x-layouts.app>
