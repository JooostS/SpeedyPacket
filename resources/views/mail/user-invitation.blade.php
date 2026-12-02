<p>Beste {{ $user->name }},</p>

<p>Er is een account voor u aangemaakt bij {{ config('app.name') }} als {{ mb_strtolower($user->role->label()) }}.</p>

<p>
    Inloggen kan op <a href="{{ route('login') }}">{{ route('login') }}</a> met uw e-mailadres
    <strong>{{ $user->email }}</strong> en dit tijdelijke wachtwoord: <strong>{{ $temporaryPassword }}</strong>
</p>

<p>Bij de eerste keer inloggen koppelt u uw authenticator-app (tweestapsverificatie) en kiest u een eigen wachtwoord.</p>

<p>Met vriendelijke groet,<br>{{ config('app.name') }}</p>
