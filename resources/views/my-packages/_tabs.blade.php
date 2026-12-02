{{-- De drie tabbladen van een pakket voor de ontvanger: volgen, wijzigen en retour (S-07, S-08, S-09) --}}
<nav class="mb-6 grid grid-cols-3 border-b-2 border-sand text-center" aria-label="Pakket {{ $package->package_number }}">
    @foreach ([['my-packages.show', 'Status', '📦'], ['my-packages.edit', 'Wijzigen', '✏️'], ['my-packages.return', 'Retour', '↩']] as [$route, $label, $icon])
        <a
            href="{{ route($route, $package) }}"
            @class([
                '-mb-0.5 border-b-4 py-3 font-bold',
                'border-burnt-orange text-burnt-orange' => request()->routeIs($route.'*'),
                'border-transparent text-bark hover:text-burnt-orange' => ! request()->routeIs($route.'*'),
            ])
            @if (request()->routeIs($route.'*')) aria-current="page" @endif
        >
            <span aria-hidden="true">{{ $icon }}</span> {{ $label }}
        </a>
    @endforeach
</nav>
