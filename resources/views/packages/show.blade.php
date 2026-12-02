<x-layouts.app :title="$package->package_number">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-4xl font-bold text-rust-brown">{{ $package->package_number }}</h1>
            <p class="mt-2"><x-status-badge :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge></p>
        </div>
        <div class="flex flex-wrap gap-4">
            <x-button :href="route('packages.labels', ['pakketten' => [$package->id]])">Label printen</x-button>
            <x-button :href="route('packages.index')" variant="outline">Terug naar mijn pakketten</x-button>
        </div>
    </div>

    <x-card class="mt-6">
        <dl class="grid gap-x-8 gap-y-5 md:grid-cols-3">
            <div>
                <dt class="font-bold text-rust-brown">Ontvanger</dt>
                <dd>{{ $package->recipient_name }}<br>{{ $package->recipient_email }}</dd>
            </div>
            <div>
                <dt class="font-bold text-rust-brown">Afleveradres</dt>
                <dd>{{ $package->delivery_street }} {{ $package->delivery_house_number }}<br>{{ $package->formattedPostcode() }} {{ $package->delivery_city }}</dd>
            </div>
            <div>
                <dt class="font-bold text-rust-brown">Bezorgdatum</dt>
                <dd>{{ $package->delivery_date->format('d-m-Y') }}</dd>
            </div>
            <div>
                <dt class="font-bold text-rust-brown">Gewicht en afmetingen</dt>
                <dd>{{ $package->weightInKg() }} kg<br>{{ $package->length_cm }} × {{ $package->width_cm }} × {{ $package->height_cm }} cm</dd>
            </div>
            <div>
                <dt class="font-bold text-rust-brown">Prijsklasse</dt>
                <dd>{{ $package->priceClass->name }}<br>€ {{ number_format($package->price, 2, ',', '.') }} excl. btw</dd>
            </div>
        </dl>
    </x-card>

    @if ($nextStatuses->isNotEmpty())
        {{-- UC-09: de verzender zet het pakket zelf op de eerstvolgende voorbereidingsstatus --}}
        <x-card class="mt-6">
            <h2 class="text-2xl font-bold text-rust-brown">Voorbereiding</h2>
            <p class="mt-2">Zet het pakket op de volgende stap zodra u die hebt afgerond.</p>

            <div class="mt-4 flex flex-wrap gap-4">
                @foreach ($nextStatuses as $next)
                    <form method="POST" action="{{ route('packages.status', $package) }}">
                        @csrf
                        <input type="hidden" name="status" value="{{ $next->code }}">
                        <x-button>Markeer als "{{ $next->name }}"</x-button>
                    </form>
                @endforeach
            </div>

            @error('status')
                <p class="mt-3 text-autumn-red">{{ $message }}</p>
            @enderror
        </x-card>
    @endif

    <h2 class="mt-8 text-2xl font-bold text-rust-brown">Statusgeschiedenis</h2>
    <ol class="mt-4 space-y-3">
        @foreach ($package->statusLogs as $log)
            <li class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-xl border border-sand/60 bg-white px-5 py-3">
                <span class="font-bold">{{ $log->status->name }}</span>
                <span>{{ $log->created_at->format('d-m-Y H:i') }}</span>
            </li>
        @endforeach
    </ol>
</x-layouts.app>
