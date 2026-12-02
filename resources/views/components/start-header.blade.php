@props(['user', 'intro' => null])

{{-- De begroeting bovenaan elk startscherm; de knoppen (snelkoppelingen) komen in de slot --}}
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold text-rust-brown sm:text-4xl">Welkom, {{ $user->name }}</h1>
        <p class="mt-2">
            <span class="rounded-full bg-autumn-gold px-3 py-1 font-bold text-rust-brown">{{ $user->role->label() }}</span>
            @if ($user->company_name)
                <span class="ms-2">{{ $user->company_name }}</span>
            @endif
        </p>
        @if ($intro)
            <p class="mt-3 max-w-2xl">{{ $intro }}</p>
        @endif
    </div>

    @if (! $slot->isEmpty())
        <div class="flex flex-wrap gap-3">{{ $slot }}</div>
    @endif
</div>
