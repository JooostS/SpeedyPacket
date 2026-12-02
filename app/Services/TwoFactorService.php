<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Tweestapsverificatie met TOTP (RFC 6238) en eenmalige herstelcodes (TO 2.1).
 * De codeberekening doet de bibliotheek pragmarx/google2fa.
 *
 * Gebruikt door: Auth\TwoFactorController (het scherm /2fa, bij elke login).
 */
class TwoFactorService
{
    private const RECOVERY_CODE_COUNT = 8;

    public function __construct(private Google2FA $google2fa) {}

    /**
     * Klopt de code van de app nu, en is hij nog niet eerder gebruikt? Alleen de code van dit moment (30 seconden)
     * telt; een oude of al gebruikte code wordt geweigerd (TC-01.5).
     * Zo werkt het: de bibliotheek geeft de 30-secondenstap van de code terug, en die moet nieuwer zijn dan de
     * laatste stap die voor deze gebruiker is gebruikt. Die stap wordt dan onthouden.
     * Gebruikt door: attempt().
     */
    public function verify(User $user, string $code): bool
    {
        $step = $this->google2fa->verifyKeyNewer($user->two_factor_secret, $code, $user->two_factor_last_step ?? 0, 0);

        if ($step === false) {
            return false;
        }

        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }

    /**
     * De link waarmee een telefoon de authenticator-app opent (staat ook in de QR-code).
     * Gebruikt door: Auth\TwoFactorController::show, bij het koppelen van de authenticator-app.
     */
    public function otpauthUri(User $user): string
    {
        return $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $user->two_factor_secret);
    }

    /**
     * Begint het koppelen: maakt een sleutel als de gebruiker er nog geen heeft en geeft nieuwe herstelcodes.
     * De herstelcodes zijn alleen nu leesbaar; in de database staan ze als hash.
     *
     * Zo werkt het: maakt een geheime sleutel (32 tekens) en 8 herstelcodes van het type "abcde-fghij".
     * Gebruikt door: Auth\TwoFactorController::show, de eerste keer dat de gebruiker inlogt.
     *
     * @return list<string>
     */
    public function startSetup(User $user): array
    {
        if ($user->two_factor_secret === null) {
            $user->forceFill(['two_factor_secret' => $this->google2fa->generateSecretKey(32)])->save();
        }

        $user->recoveryCodes()->delete();

        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $code = Str::lower(Str::random(5).'-'.Str::random(5));
            $user->recoveryCodes()->create(['code' => $code]);
            $codes[] = $code;
        }

        return $codes;
    }

    /**
     * Controleert de code bij het inloggen. Bij het eerste gebruik bevestigt een juiste code de koppeling;
     * daarna kan ook een herstelcode, die dan niet meer geldt.
     *
     * Zo werkt het: zonder bevestigde koppeling telt alleen de code uit de app en wordt de koppeling bevestigd; met
     * koppeling mag het de code uit de app of een herstelcode zijn.
     * Gebruikt door: Auth\TwoFactorController::store.
     */
    public function attempt(User $user, string $code): bool
    {
        if ($user->two_factor_secret === null) {
            return false;
        }

        if (! $user->hasTwoFactor()) {
            if (! $this->verify($user, $code)) {
                return false;
            }

            $user->forceFill(['two_factor_confirmed_at' => now()])->save();

            return true;
        }

        return $this->verify($user, $code) || $this->useRecoveryCode($user, $code);
    }

    /**
     * Controleert een herstelcode en markeert die als gebruikt, zodat hij maar één keer werkt.
     * Gebruikt door: attempt().
     */
    private function useRecoveryCode(User $user, string $code): bool
    {
        $code = Str::lower(trim($code));

        foreach ($user->recoveryCodes()->whereNull('used_at')->get() as $recoveryCode) {
            if (Hash::check($code, $recoveryCode->code)) {
                $recoveryCode->update(['used_at' => now()]);

                return true;
            }
        }

        return false;
    }
}
