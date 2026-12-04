<x-layouts.app title="Pakketten in het DC">
    @php($filterClasses = 'w-full rounded-xl border-2 border-sand bg-white px-4 py-3 text-bark placeholder:text-bark/60 focus:border-burnt-orange focus:outline-none')
    @php($canEdit = auth()->user()->hasRole(\App\Models\Role::DC_COORDINATOR, \App\Models\Role::ADMIN))

    <h1 class="text-4xl font-bold text-rust-brown">Pakketten in het DC</h1>
    <p class="mt-2">Sorteer per rayon (provincie). De opslagplek volgt uit de provincie.</p>

    <form method="GET" action="{{ route('dc.packages.index') }}" class="mt-8 grid gap-4 lg:grid-cols-[2fr_1fr_1fr_1fr_auto]">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Zoek pakketnummer of plek…" aria-label="Zoeken" class="{{ $filterClasses }}">
        <select name="province" aria-label="Provincie" class="{{ $filterClasses }}">
            <option value="">Provincie: alle</option>
            @foreach ($provinces as $province)
                <option value="{{ $province->id }}" @selected((int) request('province') === $province->id)>{{ $province->name }}</option>
            @endforeach
        </select>
        <select name="location" aria-label="Plek" class="{{ $filterClasses }}">
            <option value="">Plek: alle</option>
            @foreach ($locations as $location)
                <option value="{{ $location->id }}" @selected((int) request('location') === $location->id)>{{ $location->label }}</option>
            @endforeach
        </select>
        <select name="status" aria-label="Status" class="{{ $filterClasses }}">
            <option value="">Status: alle</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->id }}" @selected((int) request('status') === $status->id)>{{ $status->name }}</option>
            @endforeach
        </select>
        <x-button variant="outline">Filteren</x-button>
    </form>

    <div class="mt-6 overflow-x-auto rounded-2xl border border-sand/60 bg-white">
        <table class="stack-table w-full text-left md:min-w-[44rem]">
            <thead class="bg-rust-brown text-white">
                <tr>
                    <th scope="col" class="px-5 py-4">Pakketnr.</th>
                    <th scope="col" class="px-5 py-4">Provincie</th>
                    <th scope="col" class="px-5 py-4">Plek</th>
                    <th scope="col" class="px-5 py-4">Status</th>
                    <th scope="col" class="px-5 py-4"><span class="sr-only">Acties</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($packages as $package)
                    <tr class="border-t border-sand/60 odd:bg-cream/40">
                        <td data-label="Pakketnr." class="px-5 py-4">{{ $package->package_number }}</td>
                        <td data-label="Provincie" class="px-5 py-4">{{ $package->province->name }}</td>
                        <td data-label="Plek" class="px-5 py-4">{{ $package->storageLocation?->label ?? '–' }}</td>
                        <td data-label="Status" class="px-5 py-4"><x-status-badge :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge></td>
                        <td data-label="" class="space-x-4 px-5 py-4 text-right">
                            <a href="{{ route('dc.packages.show', $package) }}" class="underline">Details</a>
                            @if ($canEdit)
                                <a href="{{ route('dc.packages.edit', $package) }}" class="underline">Bewerken</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr class="border-t border-sand/60">
                        <td colspan="5" class="px-5 py-10 text-center">Geen pakketten gevonden.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $packages->links() }}</div>
</x-layouts.app>
