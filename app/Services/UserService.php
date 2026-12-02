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
 * Gebruikersbeheer door de beheerder (UC-35 t/m UC-37). Elke wijziging komt met wie en wanneer in het wijzigingslog.
 *
 * Gebruikt door: Admin\UserController (alle schermen onder /beheer/gebruikers).
 */
class UserService
{
    /**
     * Maakt het account met een tijdelijk wachtwoord en mailt de uitnodiging. De gebruiker moet bij de
     * eerste login een eigen wachtwoord kiezen en 2FA koppelen (UC-35 stap 4).
     *
     * Zo werkt het: maakt een willekeurig wachtwoord, slaat het account op met must_change_password = true en mailt de
     * uitnodiging.
     * Gebruikt door: Admin\UserController::store.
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
     * Wijzigt een gebruiker.
     *
     * Zo werkt het: de nieuwe waarden worden ingevuld, de eigen rol van de beheerder wordt geweigerd, daarna schrijft
     * ChangeLog elke verandering weg en wordt de gebruiker opgeslagen.
     * Gebruikt door: Admin\UserController::update.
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
     * De gebruiker moet bij de volgende login opnieuw koppelen (UC-36 stap 3) en wordt nu uitgelogd.
     *
     * Zo werkt het: wist het geheim en de herstelcodes, logt het in het wijzigingslog en beëindigt de sessies.
     * Gebruikt door: Admin\UserController::resetTwoFactor (knop "2FA resetten").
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
     * Het account kan niet meer inloggen en lopende sessies stoppen; pakketten en logs blijven bewaard (UC-37).
     *
     * Zo werkt het: de gebruiker wordt niet verwijderd maar op niet-actief gezet. De laatste beheerder kan dat niet.
     * Gebruikt door: Admin\UserController::deactivate.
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
     * Wist de sessies van de gebruiker, zodat hij opnieuw moet inloggen.
     * Zo werkt het: een nieuw remember_token en alle sessie-rijen van de gebruiker in de database verwijderen.
     * Gebruikt door: resetTwoFactor() en deactivate().
     */
    private function endSessions(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $user->id)->delete();
        }
    }

    /**
     * De velden van het formulier als kolommen. Het rayon hoort alleen bij een koerier en de bedrijfsnaam alleen bij een verzender.
     * Gebruikt door: create() en update().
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
