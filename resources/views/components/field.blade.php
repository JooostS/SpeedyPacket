@props(['name', 'label', 'type' => 'text', 'autocomplete' => null, 'required' => true, 'placeholder' => null, 'value' => null])

{{-- Veldnamen als "packages[0][postcode]" horen bij de foutsleutel "packages.0.postcode" --}}
@php($key = str_replace(['[', ']'], ['.', ''], rtrim($name, ']')))

<div>
    <label for="{{ $key }}" class="block font-bold text-rust-brown">
        {{ $label }}@if ($required) <span aria-hidden="true">*</span>@endif
    </label>
    <input
        id="{{ $key }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @if ($type !== 'password') value="{{ old($key, $value) }}" @endif
        @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        @if ($placeholder) placeholder="{{ $placeholder }}" @endif
        {{ $attributes->class([
            'mt-1 w-full rounded-xl border-2 bg-white px-4 py-3 text-bark placeholder:text-bark/50 focus:border-burnt-orange focus:outline-none',
            'border-sand' => ! $errors->has($key),
            'border-autumn-red' => $errors->has($key),
        ]) }}
    >
    @error($key)
        <p class="mt-1 text-sm text-autumn-red">{{ $message }}</p>
    @enderror
</div>
