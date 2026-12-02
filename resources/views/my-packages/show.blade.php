<x-layouts.app :title="$package->package_number">
    <div class="mx-auto max-w-xl">
        @include('my-packages._tabs')

        <p>Pakket {{ $package->package_number }} · van {{ $package->sender->company_name ?? $package->sender->name }}</p>

        <x-card class="mt-4">
            <p>Verwachte bezorgdatum</p>
            <p class="mt-1 text-4xl font-bold text-burnt-orange">{{ $package->delivery_date->format('d-m-Y') }}</p>
            <p class="mt-4">{{ $package->delivery_street }} {{ $package->delivery_house_number }}, {{ $package->formattedPostcode() }} {{ $package->delivery_city }}</p>
        </x-card>

        {{-- De code staat hier ook voor als de e-mail niet aankomt (UC-14 2a) --}}
        @if ($package->activeTrackingCode)
            <p class="mt-4">Track-and-tracecode: <strong class="font-mono text-lg">{{ $package->activeTrackingCode->code }}</strong></p>
        @endif

        <p class="mt-6">Huidige status: <x-status-badge :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge></p>

        {{-- Behaald: een stap voor de huidige status. Huidig: de stap waar het pakket nu is. Anders nog te komen. --}}
        <ol class="mt-4 space-y-4">
            @foreach ($milestones as $milestone)
                @php
                    $state = match (true) {
                        $milestone->id === $package->status_id => 'current',
                        $milestone->sort_order < $package->status->sort_order => 'done',
                        default => 'upcoming',
                    };
                @endphp
                <li class="flex items-center gap-4 text-xl" @if ($state === 'current') aria-current="step" @endif>
                    <span @class([
                        'grid size-8 shrink-0 place-items-center rounded-full border-4',
                        'border-mustard bg-mustard/40' => $state === 'done',
                        'border-warm-orange bg-warm-orange' => $state === 'current',
                        'border-sand bg-white' => $state === 'upcoming',
                    ])></span>
                    <span @class(['font-bold text-rust-brown' => $state === 'current'])>
                        {{ $milestone->name }}
                        <span class="sr-only">({{ ['done' => 'behaald', 'current' => 'huidige stap', 'upcoming' => 'nog te komen'][$state] }})</span>
                    </span>
                </li>
            @endforeach
        </ol>

        <p class="mt-8"><a href="{{ route('my-packages.index') }}" class="underline">Terug naar mijn pakketten</a></p>
    </div>
</x-layouts.app>
