{{-- Elke minuut opnieuw laden: meldingen die voorbij zijn verdwijnen dan vanzelf van het scherm --}}
<x-layouts.app title="Verkeer" refresh="60">
    <div class="mx-auto max-w-5xl">
        <h1 class="text-3xl font-bold text-rust-brown">Verkeer</h1>
        <p class="mt-2">Afsluitingen, files en ongevallen{{ $province ? ' in '.$province->name : '' }}.</p>

        @if (! $province)
            <x-card class="mt-6">
                <p class="text-lg">Uw account heeft nog geen rayon. Vraag de beheerder om een provincie.</p>
            </x-card>
        @elseif ($reports->isEmpty())
            <x-card class="mt-6">
                <p class="text-lg">Geen meldingen in {{ $province->name }}</p>
            </x-card>
        @else
            <ul class="mt-6 grid gap-3 md:grid-cols-2">
                @foreach ($reports as $report)
                    <li class="rounded-2xl border-2 border-sand bg-white p-4">
                        <x-status-badge :tone="$report->tone()">{{ $report->typeLabel() }}</x-status-badge>
                        <p class="mt-2 text-lg font-bold text-rust-brown">{{ $report->description }}</p>
                        @if ($report->valid_until)
                            <p class="text-sm text-bark/80">Tot {{ $report->valid_until->format('d-m H:i') }}</p>
                        @endif
                        @if ($report->latitude)
                            <a
                                href="https://www.google.com/maps?q={{ $report->latitude }},{{ $report->longitude }}"
                                target="_blank"
                                rel="noopener"
                                class="mt-2 inline-block font-bold text-burnt-orange underline"
                            >Bekijk op de kaart</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($updatedAt)
            <p class="mt-4 text-sm text-bark/80">Bron: NDW. Laatst bijgewerkt om {{ \Illuminate\Support\Carbon::parse($updatedAt)->format('H:i') }}.</p>
        @endif
    </div>
</x-layouts.app>
