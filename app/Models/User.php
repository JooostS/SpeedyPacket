<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'role_id', 'province_id', 'name', 'email', 'password', 'phone',
    'street', 'house_number', 'postcode', 'city', 'company_name',
])]
#[Hidden(['password', 'remember_token', 'two_factor_secret'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return HasMany<RecoveryCode, $this>
     */
    public function recoveryCodes(): HasMany
    {
        return $this->hasMany(RecoveryCode::class);
    }

    /**
     * Het rayon (provincie) van een koerier.
     *
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /**
     * Postcode met spatie, bijvoorbeeld "1234 AB".
     */
    public function formattedPostcode(): string
    {
        return substr($this->postcode, 0, 4).' '.substr($this->postcode, 4);
    }

    /**
     * Heeft de gebruiker een van deze rollen? Bijvoorbeeld hasRole(Role::SENDER, Role::ADMIN).
     * Gebruikt door: de middleware EnsureUserHasRole, PackagePolicy, StartPageService, StatusService en de views.
     */
    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role->name, $roles, true);
    }

    /**
     * Is de 2FA gekoppeld en bevestigd met een eerste code?
     * Gebruikt door: TwoFactorController (koppelen of alleen een code vragen) en TwoFactorService::attempt.
     */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /**
     * Gebruikers worden gedeactiveerd, nooit verwijderd (TO 4.1).
     * Gebruikt door: UserService::deactivate. Inloggen is daarna niet meer mogelijk (LoginRequest controleert is_active).
     */
    public function deactivate(): void
    {
        $this->forceFill(['is_active' => false])->save();
    }

    /**
     * Is dit de enige actieve beheerder? Die mag niet gedeactiveerd worden.
     * Gebruikt door: UserService::deactivate.
     */
    public function isLastAdmin(): bool
    {
        return $this->hasRole(Role::ADMIN)
            && ! static::query()
                ->whereKeyNot($this->getKey())
                ->where('is_active', true)
                ->whereRelation('role', 'name', Role::ADMIN)
                ->exists();
    }
}
