<?php

namespace App\Policies;

use App\Models\Package;
use App\Models\Role;
use App\Models\User;

/**
 * Wie welk pakket mag zien en bewerken (BR-10). De beheerder mag alles via Gate::before.
 */
class PackagePolicy
{
    /**
     * Zien: de eigen verzender, de eigen ontvanger (zelfde e-mailadres) en het DC.
     */
    public function view(User $user, Package $package): bool
    {
        return $package->sender_id === $user->id
            || $user->hasRole(Role::DC_EMPLOYEE, Role::DC_COORDINATOR)
            || ($user->hasRole(Role::RECIPIENT) && Package::forRecipient($user)->whereKey($package->id)->exists());
    }

    /**
     * Bewerken: alleen de DC-coördinator (BR-06).
     */
    public function update(User $user, Package $package): bool
    {
        return $user->hasRole(Role::DC_COORDINATOR);
    }
}
