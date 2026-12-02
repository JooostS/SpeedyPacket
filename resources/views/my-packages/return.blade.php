<x-layouts.app :title="'Retour '.$package->package_number">
    @php($selectClasses = 'mt-1 w-full rounded-xl border-2 bg-white px-4 py-3 text-bark focus:border-burnt-orange focus:outline-none')

    <div class="mx-auto max-w-xl">
        @include('my-packages._tabs')

        <p>Pakket {{ $package->package_number }}@if ($deadline) · afgeleverd {{ $deadline->copy()->subDays(\App\Models\PackageReturn::TERM_DAYS)->format('d-m-Y') }}@endif</p>

        @if ($package->packageReturn)
            <x-card class="mt-4">
                <p class="text-lg">Voor dit pakket is een retour aangemeld.</p>
                <x-button :href="route('my-packages.return-slip', $package)" class="mt-4 w-full">Retourbon bekijken</x-button>
            </x-card>
        @elseif (! $deadline)
            <x-card class="mt-4">
                <p class="text-lg">Retour is pas mogelijk nadat het pakket is afgeleverd.</p>
            </x-card>
        @elseif ($deadline->copy()->endOfDay()->isPast())
            <x-card class="mt-4">
                <p class="text-lg">De retourtermijn van {{ \App\Models\PackageReturn::TERM_DAYS }} dagen is verlopen.</p>
            </x-card>
        @else
            @php($daysLeft = (int) today()->diffInDays($deadline))
            <x-card class="mt-4">
                <p class="text-2xl font-bold">Retour mogelijk t/m {{ $deadline->format('d-m-Y') }}</p>
                <p class="mt-1">Nog {{ $daysLeft }} {{ $daysLeft === 1 ? 'dag' : 'dagen' }}</p>
            </x-card>

            <form method="POST" action="{{ route('my-packages.return.store', $package) }}" class="mt-6 space-y-5">
                @csrf

                <div>
                    <label for="reason" class="block font-bold text-rust-brown">Reden</label>
                    <select id="reason" name="reason" @class([$selectClasses, 'border-sand' => ! $errors->has('reason'), 'border-autumn-red' => $errors->has('reason')])>
                        @foreach (\App\Models\PackageReturn::REASONS as $value => $label)
                            <option value="{{ $value }}" @selected(old('reason') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('reason')
                        <p class="mt-1 text-sm text-autumn-red">{{ $message }}</p>
                    @enderror
                </div>

                <x-field name="remarks" label="Opmerking" :required="false" maxlength="255" />

                <p class="rounded-xl border-2 border-dashed border-burnt-orange px-4 py-3 text-rust-brown">
                    Wilt u het pakket niet houden, dan zijn de retourkosten voor u omdat het pakket is afgeleverd
                    (€ {{ number_format((float) $package->price, 2, ',', '.') }}). Bij een andere reden wordt de kostendrager later bepaald.
                </p>

                <x-button class="w-full text-xl">Retourbon maken</x-button>
            </form>
        @endif
    </div>
</x-layouts.app>
