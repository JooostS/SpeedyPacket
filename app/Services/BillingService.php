<?php

namespace App\Services;

use App\Exceptions\StatusTransitionNotAllowed;
use App\Models\ApiClient;
use App\Models\BillingReadout;
use App\Models\Package;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Facturatie leest bezorgde pakketten uit en meldt betalingen (UC-39 t/m UC-41, BR-02).
 *
 * Gebruikt door: Api\BillingController en StartPageService.
 */
class BillingService
{
    public function __construct(private StatusService $statusService) {}

    /**
     * Afgeleverde pakketten die nog niet zijn uitgelezen.
     *
     * @return Collection<int, Package>
     */
    public function pendingPackages(): Collection
    {
        return Package::query()
            ->with('sender', 'province', 'priceClass', 'status')
            ->whereHas('status', fn (Builder $status) => $status->whereIn('code', ['delivered_to_customer', 'delivered_to_neighbours']))
            ->whereDoesntHave('billingReadout')
            ->orderBy('id')
            ->get();
    }

    /**
     * Legt de uitlezing vast en zet de status, in één transactie (UC-40). Dubbel factureren kan niet (BR-02):
     * package_id is uniek in billing_readouts, een tweede poging wordt teruggedraaid.
     *
     * @throws StatusTransitionNotAllowed als het pakket al is uitgelezen of nog niet is afgeleverd
     */
    public function markRead(Package $package, ApiClient $client): BillingReadout
    {
        try {
            return DB::transaction(function () use ($package, $client) {
                // eerst de registratie: de unieke sleutel beslist of dit pakket al is uitgelezen
                $readout = BillingReadout::create([
                    'package_id' => $package->id,
                    'api_client_id' => $client->id,
                    'read_at' => now(),
                ]);

                $this->statusService->set($package, 'read_by_billing', null, 'system');

                return $readout;
            });
        } catch (UniqueConstraintViolationException) {
            throw new StatusTransitionNotAllowed('Dit pakket is al uitgelezen.');
        }
    }

    /**
     * Na betaling: status "Afgerond" en het tijdstip vastleggen (UC-41).
     *
     * @throws StatusTransitionNotAllowed als het pakket niet de status "Uitgelezen door facturatie" heeft
     */
    public function markPaid(Package $package): BillingReadout
    {
        return DB::transaction(function () use ($package) {
            $readout = BillingReadout::query()->where('package_id', $package->id)->lockForUpdate()->first()
                ?? throw new StatusTransitionNotAllowed('Dit pakket is nog niet uitgelezen.');

            $this->statusService->set($package, 'completed', null, 'system');
            $readout->update(['paid_at' => now()]);

            return $readout;
        });
    }
}
