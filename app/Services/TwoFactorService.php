<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * 2FA met een code uit een authenticator-app (TOTP) en eenmalige herstelcodes (TO 2.1),
 * met de bibliotheek pragmarx/google2fa.
 *
 * Gebruikt door: Auth\TwoFactorController.
 */
class TwoFactorService
{
    private const RECOVERY_CODE_COUNT = 8;

    public function __construct(private Google2FA $google2fa) {}

    /**
     * Alleen de code van dit moment (30 seconden) telt, en maar één keer (TC-01.5): de tijdstap moet nieuwer zijn
     * dan de laatst gebruikte.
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
     * De link om de authenticator-app te openen (staat ook in de QR-code).
     */
    public function otpauthUri(User $user): string
    {
        return $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $user->two_factor_secret);
    }

    /**
     * Begint het koppelen: geheime sleutel (als die er nog niet is) en 8 nieuwe herstelcodes.
     * De codes zijn alleen nu leesbaar; in de database staat een hash.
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
     * Controleert de code bij het inloggen. Nog niet gekoppeld: alleen de app-code, die de koppeling bevestigt.
     * Wel gekoppeld: app-code of herstelcode.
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
     * Een herstelcode werkt maar één keer.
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
