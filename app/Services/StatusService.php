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
 * Elke statuswijziging loopt hierlangs (TO 3): de overgang wordt gecontroleerd in status_transitions
 * en elke wijziging komt in status_logs (BR-08).
 *
 * Gebruikt door: PackageController, ScanController en de andere services.
 */
class StatusService
{
    /**
     * Zet een pakket op een nieuwe status, in één transactie.
     * Stappen: pakket vergrendelen → mag deze gebruiker deze overgang? → bij een correctie is een reden verplicht →
     * status opslaan, opslagplek bijwerken en loggen.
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
     * De statussen die deze gebruiker nu aan het pakket mag geven (UC-09), voor de keuzelijsten en het scannen.
     * Met $withCorrections ook de terugstappen van de coördinator (UC-20).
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
     * Een pakket krijgt een opslagplek zodra het in het DC komt en geeft die vrij zodra het verder gaat (UC-19, BR-05).
     *
     * Gebruikt door: set().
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
     * Nieuwe provincie, nieuwe plek (UC-13). Een pakket zonder plek (nog niet in het DC) krijgt er ook geen.
     *
     * Gebruikt door: PackageService::updateDelivery.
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
     * Geeft het pakket de eerste vrije plek in zijn provincie.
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
     * Hier worden de rechten per rol bepaald: de beheerder mag alles, het systeem (geen gebruiker) doet de gewone
     * overgangen zonder rol, en ieder ander alleen de overgangen van zijn rol.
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
     * Een coördinator mag ook alles wat een DC-medewerker mag.
     *
     * @return list<string>
     */
    private function rolesOf(User $user): array
    {
        return $user->hasRole(Role::DC_COORDINATOR) ? [Role::DC_COORDINATOR, Role::DC_EMPLOYEE] : [$user->role->name];
    }
}
