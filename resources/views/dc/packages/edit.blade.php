<x-layouts.app :title="'Pakket '.$package->package_number.' bewerken'">
    @php($selectClasses = 'mt-1 w-full rounded-xl border-2 border-sand bg-white px-4 py-3 text-bark focus:border-burnt-orange focus:outline-none')
    @php($lockedClasses = 'mt-1 w-full rounded-xl border-2 border-sand bg-sand/20 px-4 py-3 text-bark/70')

    <div class="grid items-start gap-8 lg:grid-cols-[1fr_32rem]">
        <div>@include('dc.packages._summary')</div>

        <x-card>
            <h1 class="text-2xl font-bold text-rust-brown">Pakket {{ $package->package_number }} bewerken</h1>

            <form method="POST" action="{{ route('dc.packages.update', $package) }}" class="mt-4 space-y-5">
                @csrf
                @method('PUT')

                <x-field name="weight_kg" label="Gewicht (kg)" :value="$package->weightInKg()" inputmode="decimal" :required="false" />

                <div class="grid grid-cols-3 gap-4">
                    <x-field name="length_cm" label="Lengte" type="number" min="1" :value="$package->length_cm" :required="false" />
                    <x-field name="width_cm" label="Breedte" type="number" min="1" :value="$package->width_cm" :required="false" />
                    <x-field name="height_cm" label="Hoogte" type="number" min="1" :value="$package->height_cm" :required="false" />
                </div>

                <div>
                    <label for="status" class="block font-bold text-rust-brown">Status</label>
                    <select id="status" name="status" class="{{ $selectClasses }}">
                        <option value="{{ $package->status->code }}">{{ $package->status->name }}</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->code }}" @selected(old('status') === $status->code)>{{ $status->name }}</option>
                        @endforeach
                    </select>
                    @error('status')
                        <p class="mt-1 text-sm text-autumn-red">{{ $message }}</p>
                    @enderror
                </div>

                <x-field name="reason" label="Reden (verplicht bij een terugstap)" :required="false" />

                <div>
                    <label for="province_id" class="block font-bold text-rust-brown">Provincie</label>
                    <select id="province_id" name="province_id" class="{{ $selectClasses }}">
                        @foreach ($provinces as $province)
                            <option value="{{ $province->id }}" @selected((int) old('province_id', $package->province_id) === $province->id)>{{ $province->name }}</option>
                        @endforeach
                    </select>
                    @error('province_id')
                        <p class="mt-1 text-sm text-autumn-red">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="storage_location_id" class="block font-bold text-rust-brown">Opslagplek</label>
                    <select id="storage_location_id" name="storage_location_id" class="{{ $selectClasses }}">
                        <option value="">Geen plek</option>
                        @foreach ($provinces as $province)
                            <optgroup label="{{ $province->name }}">
                                @foreach ($locations[$province->id] ?? [] as $location)
                                    {{-- bezette plekken (van een ander pakket) zijn niet te kiezen --}}
                                    <option
                                        value="{{ $location->id }}"
                                        @selected((int) old('storage_location_id', $package->storage_location_id) === $location->id)
                                        @disabled($location->package && $location->package->id !== $package->id)
                                    >{{ $location->label }}{{ $location->package && $location->package->id !== $package->id ? ' (bezet)' : '' }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('storage_location_id')
                        <p class="mt-1 text-sm text-autumn-red">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Alleen de ontvanger (of de beheerder) wijzigt datum en adres (BR-06) --}}
                <div>
                    <p class="font-bold text-rust-brown"><span aria-hidden="true">🔒</span> Bezorgdatum</p>
                    <p class="{{ $lockedClasses }}">{{ $package->delivery_date->format('d-m-Y') }}</p>
                </div>
                <div>
                    <p class="font-bold text-rust-brown"><span aria-hidden="true">🔒</span> Afleveradres</p>
                    <p class="{{ $lockedClasses }}">{{ $package->deliveryAddress() }}</p>
                </div>
                <p class="rounded-xl border-2 border-dashed border-burnt-orange px-4 py-3 text-rust-brown">
                    <span aria-hidden="true">🔒</span> Alleen de ontvanger (of de beheerder) wijzigt datum en adres.
                </p>

                <div class="flex flex-wrap gap-4">
                    <x-button>Opslaan</x-button>
                    @if (auth()->user()->hasRole(\App\Models\Role::ADMIN))
                        <x-button :href="route('my-packages.edit', $package)" variant="outline">Datum en adres wijzigen</x-button>
                    @endif
                    <x-button :href="route('dc.packages.index')" variant="outline">Annuleren</x-button>
                </div>
            </form>
        </x-card>
    </div>
</x-layouts.app>
