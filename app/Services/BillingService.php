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
 * Het facturatiesysteem leest bezorgde pakketten uit en meldt betalingen (UC-39 t/m UC-41, BR-02).
 * Statuswijzigingen lopen via de StatusService, als wijziging van het systeem.
 *
 * Gebruikt door: Api\BillingController (de facturatie-API met Bearer-token) en StartPageService (aantal te factureren).
 */
class BillingService
{
    public function __construct(private StatusService $statusService) {}

    /**
     * De afgeleverde pakketten (bij de klant of bij de buren) die nog niet zijn uitgelezen.
     * Zo werkt het: pakketten met een afleverstatus en zonder regel in billing_readouts.
     * Gebruikt door: Api\BillingController::index (GET-lijst voor facturatie).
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
     * Legt de uitlezing vast en zet de status op "Uitgelezen door facturatie", in één transactie (UC-40).
     * Bestaat de uitlezing al, dan geeft de database een unieke-sleutelfout en wordt alles teruggedraaid.
     *
     * Zo werkt het: voorkomt dubbele facturatie (BR-02) via de unieke sleutel op package_id in de database.
     * Gebruikt door: Api\BillingController (uitlezen van een pakket).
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
     * Rondt het pakket af nadat de factuur is betaald en legt het tijdstip vast (UC-41).
     *
     * Zo werkt het: zoekt de uitlezing, zet de status op "Afgerond" en slaat paid_at op.
     * Gebruikt door: Api\BillingController (betaling melden).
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
