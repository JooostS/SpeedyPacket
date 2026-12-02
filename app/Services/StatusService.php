<?php

namespace App\Services;

use App\Exceptions\StatusTransitionNotAllowed;
use App\Models\Package;
use App\Models\Role;
use App\Models\Status;
use App\Models\StatusTransition;
use App\Models\StorageLocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Alle statuswijzigingen lopen hierlangs (TO 3): de overgang wordt gecontroleerd tegen de tabel
 * status_transitions, de nieuwe status wordt opgeslagen en elke wijziging krijgt een regel in status_logs (BR-08).
 *
 * Gebruikt door: PackageController en ScanController (verzender, DC en koerier), PackageService (aanmelden en
 * bewerken door de coördinator), DeliveryRoundService (aflevering), PackageReturnService (retour) en BillingService
 * (facturatie-API).
 */
class StatusService
{
    /**
     * Zet een pakket op een nieuwe status.
     *
     * Zo werkt het: (1) het pakket wordt vergrendeld, (2) we zoeken de overgang van de huidige naar de nieuwe status
     * die deze gebruiker mag doen, (3) een correctie heeft een reden nodig, (4) de status wordt opgeslagen, de
     * opslagplek wordt bijgewerkt en er komt een regel in de statusgeschiedenis. Alles gebeurt in één transactie.
     *
     * Gebruikt door: ScanController::scan en PackageController::updateStatus (handmatig of via QR), en door de services
     * die zelf een status zetten (met $actor = null als het systeem het doet).
     *
     * @param  User|null  $actor  de gebruiker, of null als het systeem of de facturatie-API de wijziging doet
     * @param  string  $method  'scan', 'manual' of 'system'
     * @param  string|null  $reason  verplicht bij een correctie door de DC-coördinator
     *
     * @throws StatusTransitionNotAllowed als de overgang niet mag, of een correctie geen reden heeft
     */
    public function set(Package $package, Status|string $to, ?User $actor, string $method, ?string $reason = null): void
    {
        $to = $to instanceof Status ? $to : Status::withCode($to);

        DB::transaction(function () use ($package, $to, $actor, $method, $reason) {
            // vergrendel de rij, zodat twee gelijktijdige wijzigingen niet allebei de oude status zien
            $current = Package::query()->lockForUpdate()->findOrFail($package->id);

            $transition = $this->transitionsFrom($current, $actor)->where('to_status_id', $to->id)->first()
                ?? throw new StatusTransitionNotAllowed('Deze statuswijziging is niet toegestaan.');

            if ($transition->type === 'correction' && blank($reason)) {
                throw new StatusTransitionNotAllowed('Geef een reden voor de correctie.');
            }

            $current->update(['status_id' => $to->id]);
            $this->syncStorageLocation($current, $to);
            $current->statusLogs()->create([
                'status_id' => $to->id,
                'user_id' => $actor?->id,
                'method' => $method,
                'reason' => $reason,
            ]);
        });

        $package->refresh();
    }

    /**
     * De statussen die deze gebruiker het pakket nu als gewone stap mag geven (UC-09 stap 1).
     * Met $withCorrections ook de terugstappen van de coördinator (UC-20).
     *
     * Zo werkt het: dezelfde regels als set(), maar dan als lijst in plaats van een wijziging.
     * Gebruikt door: de keuzelijst met statussen in ScanController (scan en handmatig), PackageController::show en
     * DcPackageController::edit (met correcties).
     *
     * @return Collection<int, Status>
     */
    public function nextStatuses(Package $package, User $user, bool $withCorrections = false): Collection
    {
        $transitions = $this->transitionsFrom($package, $user);

        if (! $withCorrections) {
            $transitions->normal();
        }

        return Status::whereIn('id', $transitions->pluck('to_status_id'))->orderBy('sort_order')->get();
    }

    /**
     * Een pakket krijgt een opslagplek zodra het in het DC komt en geeft die vrij zodra het naar het verzamelpunt,
     * de koerier of verder gaat (UC-19, BR-05). Een plek bevat één pakket tegelijk.
     *
     * Zo werkt het: kijkt naar de fase van de nieuwe status en kent een plek toe of maakt hem leeg.
     * Gebruikt door: set(), na elke statuswijziging.
     *
     * @throws StatusTransitionNotAllowed als er in de provincie van het pakket geen plek vrij is
     */
    private function syncStorageLocation(Package $package, Status $to): void
    {
        if ($to->phase === 'distribution_center' && $package->storage_location_id === null) {
            $this->assignStorageLocation($package);
        } elseif (! in_array($to->phase, ['sender', 'distribution_center', 'return'], true) && $package->storage_location_id !== null) {
            $package->update(['storage_location_id' => null]);
        }
    }

    /**
     * Staat het pakket in het DC en is zijn provincie veranderd, dan krijgt het een plek in de nieuwe provincie (UC-13 stap 4).
     * De oude plek komt vrij. Een pakket dat nog niet in het DC is heeft geen plek en krijgt er ook geen.
     *
     * Gebruikt door: PackageService::updateDelivery, als de ontvanger een adres in een andere provincie kiest.
     *
     * @throws StatusTransitionNotAllowed als er in de nieuwe provincie geen plek vrij is
     */
    public function reassignStorageLocation(Package $package): void
    {
        if ($package->storage_location_id === null) {
            return;
        }

        $package->update(['storage_location_id' => null]);
        $this->assignStorageLocation($package);
    }

    /**
     * Zoekt de eerste vrije opslagplek in de provincie van het pakket en geeft die aan het pakket.
     * Gebruikt door: syncStorageLocation() en reassignStorageLocation().
     *
     * @throws StatusTransitionNotAllowed als er in de provincie van het pakket geen plek vrij is
     */
    private function assignStorageLocation(Package $package): void
    {
        $spot = StorageLocation::query()
            ->where('province_id', $package->province_id)
            ->where('location_type', 'distribution_center')
            ->whereDoesntHave('package')
            ->orderBy('id')
            ->lockForUpdate()
            ->first()
            ?? throw new StatusTransitionNotAllowed("Er is geen vrije opslagplek in {$package->province->name}.");

        $package->update(['storage_location_id' => $spot->id]);
    }

    /**
     * De overgangen vanaf de huidige status die deze gebruiker mag uitvoeren.
     * De beheerder mag alles, de coördinator erft de rechten van de medewerker, het systeem doet de overgangen zonder rol.
     *
     * Gebruikt door: set() en nextStatuses(); dit is de plek waar de rechten per rol worden bepaald.
     *
     * @return Builder<StatusTransition>
     */
    private function transitionsFrom(Package $package, ?User $actor): Builder
    {
        $query = StatusTransition::query()->where('from_status_id', $package->status_id);

        return match (true) {
            $actor === null => $query->whereNull('role_id')->normal(),
            $actor->hasRole(Role::ADMIN) => $query,
            default => $query->whereHas('role', fn (Builder $role) => $role->whereIn('name', $this->rolesOf($actor))),
        };
    }

    /**
     * De rollen waarvan de overgangen deze gebruiker mag uitvoeren; een coördinator mag ook alles van een medewerker.
     * Gebruikt door: transitionsFrom().
     *
     * @return list<string>
     */
    private function rolesOf(User $user): array
    {
        return $user->hasRole(Role::DC_COORDINATOR) ? [Role::DC_COORDINATOR, Role::DC_EMPLOYEE] : [$user->role->name];
    }
}
