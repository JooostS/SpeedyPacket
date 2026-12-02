{{-- Gegevens en statusgeschiedenis van een pakket, voor het DC (S-13) --}}
<x-card>
    <p class="text-2xl font-bold text-rust-brown">{{ $package->package_number }}</p>
    <p class="mt-1"><x-status-badge :tone="$package->status->tone()">{{ $package->status->name }}</x-status-badge></p>

    <dl class="mt-4 space-y-1">
        <div><dt class="inline font-bold">Van:</dt> <dd class="inline">{{ $package->sender->company_name ?? $package->sender->name }}</dd></div>
        <div><dt class="inline font-bold">Aan:</dt> <dd class="inline">{{ $package->recipient_name }}, {{ $package->delivery_city }}</dd></div>
        <div><dt class="inline font-bold">Gewicht:</dt> <dd class="inline">{{ $package->weightInKg() }} kg · {{ $package->length_cm }}×{{ $package->width_cm }}×{{ $package->height_cm }} cm</dd></div>
        <div><dt class="inline font-bold">Bezorgdatum:</dt> <dd class="inline">{{ $package->delivery_date->format('d-m-Y') }}</dd></div>
        <div><dt class="inline font-bold">Provincie:</dt> <dd class="inline">{{ $package->province->name }}</dd></div>
        <div><dt class="inline font-bold">Plek:</dt> <dd class="inline text-xl font-bold text-burnt-orange">{{ $package->storageLocation?->label ?? '–' }}</dd></div>
    </dl>
</x-card>

<h2 class="mt-8 text-2xl font-bold text-rust-brown">Statusgeschiedenis</h2>
<ol class="mt-4 space-y-3">
    @foreach ($package->statusLogs as $log)
        <li class="rounded-xl border border-sand/60 bg-white px-5 py-3">
            <span class="font-bold">{{ $log->status->name }}</span>
            · {{ $log->created_at->format('d-m-Y H:i') }} · {{ $log->methodLabel() }}
            @if ($log->reason)
                <span class="block text-sm">Reden: {{ $log->reason }}</span>
            @endif
        </li>
    @endforeach
</ol>
