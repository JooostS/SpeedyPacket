<?php

namespace App\Models;

use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description'])]
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    public const SENDER = 'sender';

    public const RECIPIENT = 'recipient';

    public const DC_EMPLOYEE = 'dc_employee';

    public const DC_COORDINATOR = 'dc_coordinator';

    public const COURIER = 'courier';

    public const ADMIN = 'admin';

    /**
     * De naam van de rol zoals de gebruiker hem ziet.
     */
    public function label(): string
    {
        return match ($this->name) {
            self::SENDER => 'Verzender',
            self::RECIPIENT => 'Ontvanger',
            self::DC_EMPLOYEE => 'DC-medewerker',
            self::DC_COORDINATOR => 'DC-coördinator',
            self::COURIER => 'Koerier',
            self::ADMIN => 'Beheerder',
            default => $this->name,
        };
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
