<?php

namespace App\Services;

use App\Mail\UserInvitationMail;
use App\Models\ChangeLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gebruikersbeheer door de beheerder (UC-35 t/m UC-37). Wijzigingen komen in het wijzigingslog.
 *
 * Gebruikt door: Admin\UserController.
 */
class UserService
{
    /**
     * Maakt een account met een tijdelijk wachtwoord en mailt de uitnodiging. Bij de eerste login kiest de
     * gebruiker een eigen wachtwoord en koppelt 2FA (UC-35).
     *
     * @param  array<string, mixed>  $data  gevalideerde invoer, zie SaveUserRequest
     */
    public function create(array $data): User
    {
        $password = Str::password(12, symbols: false);

        // forceFill: deze velden staan bewust niet in de #[Fillable] van User, zodat een formulier ze nooit kan zetten
        $user = DB::transaction(fn () => tap(new User, fn (User $user) => $user->forceFill([
            ...$this->attributes($data),
            'password' => $password,
            'must_change_password' => true,
            'email_verified_at' => now(),
        ])->save()));

        // Direct versturen, niet via de wachtrij: het tijdelijke wachtwoord hoort niet in de jobs-tabel te staan
        Mail::to($user)->send(new UserInvitationMail($user, $password));

        return $user;
    }

    /**
     * Wijzigt een gebruiker en logt elke verandering. De beheerder kan zijn eigen rol niet wijzigen.
     *
     * @param  array<string, mixed>  $data  gevalideerde invoer, zie SaveUserRequest
     *
     * @throws ValidationException als de beheerder zijn eigen rol wijzigt (UC-36 1a)
     */
    public function update(User $user, array $data, User $actor): void
    {
        $user->fill($this->attributes($data));

        if ($user->isDirty('role_id') && $user->is($actor)) {
            throw ValidationException::withMessages(['role' => 'U kunt uw eigen rol niet wijzigen, zodat er altijd een beheerder overblijft.']);
        }

        DB::transaction(function () use ($user, $actor) {
            ChangeLog::recordDirty('user', $user, $actor);
            $user->save();
        });
    }

    /**
     * Wist de 2FA en herstelcodes en logt de gebruiker uit; bij de volgende login koppelt hij opnieuw (UC-36).
     */
    public function resetTwoFactor(User $user, User $actor): void
    {
        DB::transaction(function () use ($user, $actor) {
            ChangeLog::record('user', $user, $actor, 'two_factor', $user->hasTwoFactor() ? 'ingesteld' : 'niet ingesteld', 'gereset');

            $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
            $user->recoveryCodes()->delete();
            $this->endSessions($user);
        });
    }

    /**
     * Zet het account op niet-actief in plaats van verwijderen, zodat pakketten en logs bewaard blijven (UC-37).
     * De laatste beheerder kan niet.
     *
     * @throws ValidationException als dit de laatste beheerder is (UC-37 2a)
     */
    public function deactivate(User $user, User $actor): void
    {
        if ($user->isLastAdmin()) {
            throw ValidationException::withMessages(['user' => 'Dit is de laatste beheerder. Maak eerst een andere beheerder aan.']);
        }

        DB::transaction(function () use ($user, $actor) {
            ChangeLog::record('user', $user, $actor, 'is_active', 'actief', 'gedeactiveerd');

            $user->deactivate();
            $this->endSessions($user);
        });
    }

    /**
     * Zet een gedeactiveerd account weer op actief. Wachtwoord en 2FA blijven zoals ze waren.
     */
    public function activate(User $user, User $actor): void
    {
        DB::transaction(function () use ($user, $actor) {
            ChangeLog::record('user', $user, $actor, 'is_active', 'gedeactiveerd', 'actief');

            $user->forceFill(['is_active' => true])->save();
        });
    }

    /**
     * Logt de gebruiker overal uit: nieuw remember_token en sessies uit de database wissen.
     */
    private function endSessions(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $user->id)->delete();
        }
    }

    /**
     * Formuliervelden naar kolommen. Rayon alleen bij een koerier, bedrijfsnaam alleen bij een verzender.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'role_id' => Role::where('name', $data['role'])->value('id'),
            'province_id' => $data['role'] === Role::COURIER ? $data['province_id'] : null,
            'company_name' => $data['role'] === Role::SENDER ? $data['company_name'] : null,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'street' => $data['street'],
            'house_number' => $data['house_number'],
            'postcode' => $data['postcode'],
            'city' => $data['city'],
        ];
    }
}
