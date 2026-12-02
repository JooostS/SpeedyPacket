<?php

namespace App\Policies;

use App\Models\Package;
use App\Models\Role;
use App\Models\User;

/**
 * Een verzender ziet uitsluitend zijn eigen pakketten en een ontvanger uitsluitend de zijne (BR-10).
 * Het DC raadpleegt alle pakketten. De beheerder mag alles via Gate::before.
 *
 * Gebruikt door: Gate::authorize('view' of 'update', $package) in PackageController, RecipientPackageController,
 * DcPackageController en PackageReturnController.
 */
class PackagePolicy
{
    /**
     * Mag deze gebruiker dit pakket zien? Ja als hij de verzender is, bij het DC werkt, of de ontvanger is
     * (zijn e-mailadres staat op het pakket).
     */
    public function view(User $user, Package $package): bool
    {
        return $package->sender_id === $user->id
            || $user->hasRole(Role::DC_EMPLOYEE, Role::DC_COORDINATOR)
            || ($user->hasRole(Role::RECIPIENT) && Package::forRecipient($user)->whereKey($package->id)->exists());
    }

    /**
     * Gegevens bewerken (behalve bezorgdatum en adres) mag alleen de DC-coördinator (BR-06).
     * Gebruikt door: DcPackageController::edit en update.
     */
    public function update(User $user, Package $package): bool
    {
        return $user->hasRole(Role::DC_COORDINATOR);
    }
}
