<x-layouts.app :title="$package->package_number">
    <div class="mx-auto max-w-2xl">
        <p class="mb-4">Alleen raadplegen</p>

        @include('dc.packages._summary')

        <div class="mt-8 flex flex-wrap gap-4">
            @can('update', $package)
                <x-button :href="route('dc.packages.edit', $package)">Bewerken</x-button>
            @endcan
            <x-button :href="route('dc.packages.index')" variant="outline">Terug naar pakketten</x-button>
        </div>
    </div>
</x-layouts.app>
