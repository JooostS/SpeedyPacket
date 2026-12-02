<x-layouts.app title="Bezorglijst" :share-location="$round->isActive()" refresh="60">
    <div class="mx-auto max-w-5xl">
        <h1 class="text-3xl font-bold text-rust-brown">Bezorglijst</h1>

        {{-- Alleen de drie ergste, anders schuiven de adressen uit beeld; de rest staat op de pagina Verkeer --}}
        @if ($reports->isNotEmpty())
            <aside class="mt-4 rounded-xl border-l-4 border-autumn-red bg-autumn-gold/40 px-4 py-3" aria-label="Verkeershinder">
                <ul class="space-y-1">
                    @foreach ($reports->take(3) as $report)
                        <li><span aria-hidden="true">⚠</span> <strong>{{ $report->typeLabel() }}:</strong> {{ $report->description }}</li>
                    @endforeach
                </ul>
                <a href="{{ route('traffic') }}" class="mt-2 inline-block font-bold text-rust-brown underline">Alle verkeersmeldingen ({{ $reports->count() }})</a>
            </aside>
        @endif

        @if ($stops->isEmpty())
            <x-card class="mt-6">
                <p class="text-lg">Geen bezorgingen vandaag</p>
            </x-card>
        @else
            <ol class="mt-6 grid gap-3 lg:grid-cols-2">
                @foreach ($stops as $stop)
                    @php($package = $stop->package)
                    <li>
                        <a
                            href="{{ route('courier.stops.show', $stop) }}"
                            @class([
                                'flex items-center gap-4 rounded-2xl border-2 border-sand bg-white p-4 hover:border-burnt-orange',
                                'opacity-75' => $stop->isCompleted(),
                            ])
                        >
                            <span @class([
                                'flex size-12 shrink-0 items-center justify-center rounded-full text-xl font-bold text-white',
                                'bg-burnt-orange' => ! $stop->isCompleted(),
                                'bg-mustard' => $stop->isCompleted(),
                            ])>{{ $stop->isCompleted() ? '✓' : $loop->iteration }}</span>

                            <span class="min-w-0 flex-1">
                                <span class="block text-xl font-bold text-rust-brown">{{ $package->delivery_street }} {{ $package->delivery_house_number }}</span>
                                <span class="block">{{ $package->formattedPostcode() }} {{ $package->delivery_city }} · {{ $package->recipient_name }}</span>
                                @if ($stop->isCompleted())
                                    <x-status-badge class="mt-1" :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge>
                                @endif
                            </span>

                            <span aria-hidden="true" class="text-2xl text-bark">›</span>
                        </a>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($round->isActive())
            <div class="mt-6 space-y-3 md:flex md:space-y-0 md:gap-3">
                @if ($stops->whereNull('completed_at')->count() > 1)
                    <x-button :href="route('courier.order')" variant="outline" class="w-full md:w-auto">Volgorde aanpassen</x-button>
                @endif

                <form method="POST" action="{{ route('courier.finish') }}">
                    @csrf
                    <x-button variant="outline" class="w-full md:w-auto">Ronde afronden</x-button>
                </form>
            </div>

            <p class="mt-4 text-sm text-bark/80">Als u toestemming geeft, deelt uw telefoon uw locatie met de ontvangers tot u de ronde afrondt.</p>
        @else
            <p class="mt-6 font-bold text-rust-brown">De ronde van vandaag is afgerond.</p>
            <form method="POST" action="{{ route('courier.resume') }}" class="mt-3">
                @csrf
                <x-button variant="outline" class="w-full md:w-auto">Ronde hervatten</x-button>
            </form>
        @endif
    </div>
</x-layouts.app>
