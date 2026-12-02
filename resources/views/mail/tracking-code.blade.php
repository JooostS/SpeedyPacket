<p>Beste {{ $package->recipient_name }},</p>

<p>
    Er is een pakket van {{ $package->sender->company_name ?? $package->sender->name }} onderweg naar u.
    Pakket {{ $package->package_number }} wordt op {{ $package->delivery_date->format('d-m-Y') }} bezorgd
    aan {{ $package->deliveryAddress() }}.
</p>

<p>Uw track-and-tracecode: <strong>{{ $trackingCode->code }}</strong></p>

<p><a href="{{ route('my-packages.index') }}">Volg uw pakket</a>. Log in en voer daar de code in.</p>

<p>Wijzigt u de bezorgdatum of het adres, dan krijgt u een nieuwe code en vervalt deze.</p>

<p>Met vriendelijke groet,<br>{{ config('app.name') }}</p>
