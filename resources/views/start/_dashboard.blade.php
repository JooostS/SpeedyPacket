{{-- De prestaties (UC-42) onderaan het startscherm van de beheerder en de DC-coördinator; verwacht $figures, $from en $to --}}
@php($filterClasses = 'rounded-xl border-2 border-sand bg-white px-4 py-3 text-bark focus:border-burnt-orange focus:outline-none')
@php($days = $figures['perDay'])
@php($max = max($days->max() ?? 0, 1))
@php($minutes = $figures['averageDeliveryMinutes'])
@php($isEmpty = $figures['total'] === 0 && $figures['delivered'] === 0)

<section aria-labelledby="performance-heading" class="mt-10">
    <h2 id="performance-heading" class="text-2xl font-bold text-rust-brown">Prestaties</h2>

    <form method="GET" action="{{ route('start') }}" class="mt-4 flex flex-wrap items-end gap-4">
        <div>
            <label for="from" class="block font-bold text-rust-brown">Van</label>
            <input id="from" type="date" name="from" value="{{ $from->toDateString() }}" max="{{ today()->toDateString() }}" class="mt-1 {{ $filterClasses }}">
        </div>
        <div>
            <label for="to" class="block font-bold text-rust-brown">Tot en met</label>
            <input id="to" type="date" name="to" value="{{ $to->toDateString() }}" max="{{ today()->toDateString() }}" class="mt-1 {{ $filterClasses }}">
        </div>
        <x-button variant="outline">Toon periode</x-button>
    </form>
    @if ($errors->any())
        <p role="alert" class="mt-4 rounded-lg bg-blush px-3 py-2 font-bold text-autumn-red">{{ $errors->first() }}</p>
    @endif

    @if ($isEmpty)
        <x-card class="mt-6">
            <p class="text-lg">Er zijn nog geen gegevens in deze periode. Kies een andere periode of meld eerst pakketten aan.</p>
        </x-card>
    @else
        <div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
            <x-stat-tile label="Pakketten aangemeld" :value="$figures['total']" :hint="'gemiddeld '.number_format($figures['total'] / $days->count(), 1, ',', '').' per dag'" />
            <x-stat-tile label="Afgeleverd" :value="$figures['delivered']" hint="in deze periode" />
            <x-stat-tile
                label="Afleversnelheid"
                :value="match (true) {
                    $minutes === null => '–',
                    $minutes >= 2880 => number_format($minutes / 1440, 1, ',', '').' dagen',
                    default => number_format($minutes / 60, 1, ',', '').' uur',
                }"
                hint="gemiddeld van aanmelden tot aflevering"
            />
            <x-stat-tile
                label="Breuk"
                :value="$figures['breakagePercentage'] === null ? '–' : number_format($figures['breakagePercentage'], 1, ',', '').'%'"
                :hint="$figures['damagedReturns'].' retour(en) als beschadigd, ten opzichte van het aantal afleveringen'"
            />
        </div>

        <x-card class="mt-6">
            <h3 class="text-xl font-bold text-rust-brown">Pakketten per dag</h3>

            <figure class="mt-6" role="img" aria-label="Staafdiagram: {{ $figures['total'] }} pakketten aangemeld tussen {{ $from->format('d-m-Y') }} en {{ $to->format('d-m-Y') }}, ten hoogste {{ $max }} op één dag. De cijfers per dag staan in de tabel hieronder.">
                <div class="flex h-48 items-end gap-px border-b-2 border-sand">
                    @foreach ($days as $date => $count)
                        <div class="flex h-full min-w-px flex-1 items-end" title="{{ \Illuminate\Support\Carbon::parse($date)->format('d-m') }}: {{ $count }}">
                            <div class="w-full rounded-t bg-burnt-orange" style="height: {{ round($count / $max * 100) }}%"></div>
                        </div>
                    @endforeach
                </div>
                <figcaption class="mt-2 flex justify-between text-sm">
                    <span>{{ $from->format('d-m-Y') }}</span>
                    <span>hoogste dag: {{ $max }}</span>
                    <span>{{ $to->format('d-m-Y') }}</span>
                </figcaption>
            </figure>

            <details class="mt-4">
                <summary class="cursor-pointer font-bold underline">Cijfers per dag</summary>
                <table class="mt-3 w-full max-w-sm text-left">
                    <thead><tr><th scope="col" class="py-1">Datum</th><th scope="col" class="py-1">Pakketten</th></tr></thead>
                    <tbody>
                        @foreach ($days as $date => $count)
                            <tr class="border-t border-sand/60"><td class="py-1">{{ \Illuminate\Support\Carbon::parse($date)->format('d-m-Y') }}</td><td class="py-1">{{ $count }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </details>
        </x-card>
    @endif
</section>
