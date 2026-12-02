<x-layouts.app title="Mijn pakketten">
    @php($filterClasses = 'w-full rounded-xl border-2 border-sand bg-white px-4 py-3 text-bark placeholder:text-bark/60 focus:border-burnt-orange focus:outline-none')

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-4xl font-bold text-rust-brown">Mijn pakketten</h1>
            <p class="mt-2">U ziet alleen het afleveradres, uw eigen adres en de afleverdatum.</p>
        </div>
        <x-button :href="route('packages.create')">+ Pakket aanmelden</x-button>
    </div>

    <form method="GET" action="{{ route('packages.index') }}" class="mt-8 grid gap-4 md:grid-cols-[2fr_1fr_1fr_auto]">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Zoek op pakketnummer of naam…" aria-label="Zoeken" class="{{ $filterClasses }}">
        <select name="status" aria-label="Status" class="{{ $filterClasses }}">
            <option value="">Status: alle</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->id }}" @selected((int) request('status') === $status->id)>{{ $status->name }}</option>
            @endforeach
        </select>
        <select name="date" aria-label="Datum" class="{{ $filterClasses }}">
            <option value="">Datum: alle</option>
            <option value="today" @selected(request('date') === 'today')>Datum: vandaag</option>
            <option value="week" @selected(request('date') === 'week')>Datum: deze week</option>
        </select>
        <x-button variant="outline">Filteren</x-button>
    </form>

    <div class="mt-6 overflow-x-auto rounded-2xl border border-sand/60 bg-white">
        <table class="stack-table w-full text-left md:min-w-[56rem]">
            <thead class="bg-rust-brown text-white">
                <tr>
                    <th scope="col" class="px-5 py-4">Pakketnr.</th>
                    <th scope="col" class="px-5 py-4">Ontvanger</th>
                    <th scope="col" class="px-5 py-4">Afleveradres</th>
                    <th scope="col" class="px-5 py-4">Bezorgdatum</th>
                    <th scope="col" class="px-5 py-4">Status</th>
                    <th scope="col" class="px-5 py-4"><span class="sr-only">Acties</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($packages as $package)
                    <tr class="border-t border-sand/60 odd:bg-cream/40">
                        <td data-label="Pakketnr." class="px-5 py-4">{{ $package->package_number }}</td>
                        <td data-label="Ontvanger" class="px-5 py-4">{{ $package->recipient_name }}</td>
                        <td data-label="Afleveradres" class="px-5 py-4">{{ $package->deliveryAddress() }}</td>
                        <td data-label="Bezorgdatum" class="px-5 py-4">{{ $package->delivery_date->format('d-m-Y') }}</td>
                        <td data-label="Status" class="px-5 py-4"><x-status-badge :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge></td>
                        <td data-label="" class="space-x-4 px-5 py-4 text-right">
                            <a href="{{ route('packages.labels', ['pakketten' => [$package->id]]) }}" class="underline">Label</a>
                            <a href="{{ route('packages.show', $package) }}" class="underline">Details</a>
                        </td>
                    </tr>
                @empty
                    <tr class="border-t border-sand/60">
                        <td colspan="6" class="px-5 py-10 text-center">
                            @if (request()->hasAny(['q', 'status', 'date']))
                                Geen pakketten gevonden met deze filters.
                            @else
                                U hebt nog geen pakketten. <a href="{{ route('packages.create') }}" class="font-bold underline">Pakket aanmelden</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $packages->links() }}</div>
</x-layouts.app>
