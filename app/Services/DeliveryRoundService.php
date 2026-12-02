<?php

namespace App\Services;

use App\Exceptions\DeliveryRoundException;
use App\Exceptions\StatusTransitionNotAllowed;
use App\Models\DeliveryRound;
use App\Models\DeliveryStop;
use App\Models\Package;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * De bezorgronde van een koerier: de stops van vandaag, de volgorde, het afleveren en de gedeelde locatie (TO 5.2).
 *
 * Gebruikt door: DeliveryRoundController (lijst, volgorde, locatie, afronden), DeliveryController (afleveren),
 * CourierMapController (kaart) en StartPageService (startpagina van de koerier).
 */
class DeliveryRoundService
{
    /** Pakketten staan pas in de bezorglijst als de koerier ze heeft meegekregen. */
    private const STATUS_IN_DELIVERY = 'handed_to_delivery_courier';

    public function __construct(private StatusService $statusService) {}

    /**
     * De ronde van vandaag. Wordt hij voor het eerst geopend, dan start hij; zolang hij loopt komen
     * nieuwe pakketten voor het rayon van de koerier er achteraan bij (BR-10).
     *
     * Zo werkt het: zoekt de ronde van vandaag, maakt hem aan als hij er nog niet is en voegt nog niet getoonde
     * pakketten toe via addNewStops() zolang de ronde loopt.
     * Gebruikt door: de bezorglijst (DeliveryRoundController) en de kaart (CourierMapController).
     */
    public function todayFor(User $courier): DeliveryRound
    {
        $round = $this->findToday($courier) ?? DeliveryRound::create([
            'courier_id' => $courier->id,
            'round_date' => today(),
            'started_at' => now(),
        ]);

        if ($round->isActive()) {
            $this->addNewStops($round, $courier);
        }

        return $round;
    }

    /**
     * De ronde van vandaag zonder hem te starten of bij te werken.
     * Gebruikt door: todayFor() en StartPageService, die alleen wil kijken en niets mag aanmaken.
     */
    public function findToday(User $courier): ?DeliveryRound
    {
        return DeliveryRound::query()->where('courier_id', $courier->id)->whereDate('round_date', today())->first();
    }

    /**
     * Slaat de volgorde op die de koerier koos (UC-26). De afgeronde stops blijven onderaan.
     *
     * Zo werkt het: controleert eerst of de lijst nog klopt met de open stops en nummert dan alle stops opnieuw.
     * Gebruikt door: DeliveryRoundController::updateOrder (scherm "Volgorde").
     *
     * @param  list<int>  $stopIds  alle nog open stops van de ronde, in de gewenste volgorde
     *
     * @throws DeliveryRoundException als de lijst niet meer klopt, bijvoorbeeld omdat een stop net is afgerond
     */
    public function reorder(DeliveryRound $round, array $stopIds): void
    {
        $open = $round->stops()->whereNull('completed_at')->pluck('id')->all();

        if (array_diff($open, $stopIds) !== [] || array_diff($stopIds, $open) !== []) {
            throw new DeliveryRoundException('De lijst is gewijzigd. Open de volgorde opnieuw.');
        }

        DB::transaction(function () use ($round, $stopIds) {
            $completed = $round->stops()->whereNotNull('completed_at')->pluck('id')->all();

            foreach ([...$stopIds, ...$completed] as $index => $id) {
                DeliveryStop::whereKey($id)->update(['sequence' => $index + 1]);
            }
        });
    }

    /**
     * Rondt een stop af met de gescande QR-code: afgeleverd, bij de buren of niet thuis (UC-30 en UC-31).
     * De statuswijziging loopt via de StatusService, dus ook hier gelden de overgangen en de log.
     *
     * Zo werkt het: de stop wordt vergrendeld, de gescande code moet bij het pakket horen, dan wordt de status gezet
     * en de stop afgerond.
     * Gebruikt door: DeliveryController::store en storeNotHome.
     *
     * @throws DeliveryRoundException bij een verkeerde QR-code of een stop die al is afgerond
     * @throws StatusTransitionNotAllowed als het pakket niet bij de koerier in bezorging is
     */
    public function complete(DeliveryStop $stop, string $statusCode, User $courier, string $code): void
    {
        DB::transaction(function () use ($stop, $statusCode, $courier, $code) {
            $stop = DeliveryStop::query()->lockForUpdate()->with('package')->findOrFail($stop->id);

            if ($stop->isCompleted()) {
                throw new DeliveryRoundException('Deze stop is al afgerond.');
            }

            if (! $stop->package->matchesCode($code)) {
                throw new DeliveryRoundException('Verkeerde QR-code: dit pakket hoort niet bij dit adres. Er is niets gewijzigd.');
            }

            $this->statusService->set($stop->package, $statusCode, $courier, 'scan');
            $stop->update(['completed_at' => now()]);
        });
    }

    /**
     * Bewaart de laatste positie van de koerier, alleen zolang de ronde loopt (BR-11).
     * Gebruikt door: DeliveryRoundController::updateLocation; de browser van de koerier stuurt de positie door.
     * De ontvanger ziet die positie bij het volgen van zijn pakket.
     */
    public function updateLocation(DeliveryRound $round, float $latitude, float $longitude): void
    {
        if ($round->isActive()) {
            $round->update(['last_latitude' => $latitude, 'last_longitude' => $longitude, 'location_at' => now()]);
        }
    }

    /**
     * Sluit de ronde af; het delen stopt en de positie wordt gewist (UC-33 stap 4).
     * Gebruikt door: DeliveryRoundController::finish (knop "Ronde afronden").
     */
    public function finish(DeliveryRound $round): void
    {
        $round->update([
            'finished_at' => now(),
            'last_latitude' => null,
            'last_longitude' => null,
            'location_at' => null,
        ]);
    }

    /**
     * Heropent de ronde van vandaag, bijvoorbeeld voor een tweede lading in de middag.
     * Zo werkt het: haalt de afrondtijd weg; todayFor() voegt dan weer nieuwe pakketten toe.
     * Gebruikt door: DeliveryRoundController::resume (knop "Ronde hervatten").
     */
    public function resume(DeliveryRound $round): void
    {
        $round->update(['finished_at' => null]);
    }

    /**
     * Zet de pakketten van het rayon die vandaag bezorgd worden en nog geen stop hebben achteraan de lijst.
     * Zo werkt het: zoekt pakketten in de provincie van de koerier met bezorgdatum vandaag of eerder (een pakket dat gisteren niet is bezorgd, blijft op de lijst) en de status "Bij
     * bezorgkoerier", en maakt voor elk een stop.
     * Gebruikt door: todayFor().
     */
    private function addNewStops(DeliveryRound $round, User $courier): void
    {
        $sequence = (int) $round->stops()->max('sequence');

        $packageIds = Package::query()
            ->where('province_id', $courier->province_id)
            ->whereDate('delivery_date', '<=', $round->round_date)
            ->whereRelation('status', 'code', self::STATUS_IN_DELIVERY)
            ->whereNotIn('id', $round->stops()->select('package_id'))
            ->orderBy('id')
            ->pluck('id');

        foreach ($packageIds as $packageId) {
            $round->stops()->create(['package_id' => $packageId, 'sequence' => ++$sequence]);
        }
    }
}
