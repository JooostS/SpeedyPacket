<?php

namespace App\Services;

use App\Exceptions\DeliveryRoundException;
use App\Exceptions\StatusTransitionNotAllowed;
use App\Models\DeliveryRound;
use App\Models\DeliveryStop;
use App\Models\Package;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * De bezorgronde van een koerier: stops van vandaag, volgorde, afleveren en locatie (TO 5.2).
 *
 * Gebruikt door: de koerierschermen en StartPageService.
 */
class DeliveryRoundService
{
    /** Pakketten staan pas in de bezorglijst als de koerier ze heeft meegekregen. */
    private const STATUS_IN_DELIVERY = 'handed_to_delivery_courier';

    public function __construct(private StatusService $statusService) {}

    /**
     * Geeft de ronde van vandaag en start hem als hij nog niet bestaat. Zolang hij loopt komen
     * nieuwe pakketten achteraan erbij (BR-10).
     *
     * Gebruikt door: bezorglijst, volgorde en kaart.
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
     * De ronde van vandaag, zonder iets aan te maken.
     */
    public function findToday(User $courier): ?DeliveryRound
    {
        return DeliveryRound::query()->where('courier_id', $courier->id)->whereDate('round_date', today())->first();
    }

    /**
     * De pakketten die klaarstaan voor de koerier: in zijn rayon, aan hem meegegeven en met bezorgdatum vandaag
     * of eerder (gisteren niet bezorgd blijft dus staan).
     *
     * Gebruikt door: addNewStops() en StartPageService, zodat beide hetzelfde tellen.
     *
     * @return Builder<Package>
     */
    public function readyPackages(User $courier): Builder
    {
        return Package::query()
            ->where('province_id', $courier->province_id)
            ->whereDate('delivery_date', '<=', today())
            ->whereRelation('status', 'code', self::STATUS_IN_DELIVERY);
    }

    /**
     * Slaat de volgorde van de koerier op (UC-26); afgeronde stops blijven onderaan.
     * Klopt de lijst niet meer met de open stops, dan volgt een fout.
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
     * Rondt een stop af: afgeleverd, bij de buren of niet thuis (UC-30, UC-31).
     * Stappen: stop vergrendelen → hoort de QR-code bij dit pakket? → status zetten → stop afronden.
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
     * Bewaart de positie van de koerier, alleen zolang de ronde loopt (BR-11).
     * De ontvanger ziet die bij het volgen.
     */
    public function updateLocation(DeliveryRound $round, float $latitude, float $longitude): void
    {
        if ($round->isActive()) {
            $round->update(['last_latitude' => $latitude, 'last_longitude' => $longitude, 'location_at' => now()]);
        }
    }

    /**
     * Sluit de ronde af en wist de positie (UC-33).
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
     * Heropent de ronde, bijvoorbeeld voor een tweede lading.
     */
    public function resume(DeliveryRound $round): void
    {
        $round->update(['finished_at' => null]);
    }

    /**
     * Voegt de klaarstaande pakketten die nog geen stop hebben achteraan toe.
     */
    private function addNewStops(DeliveryRound $round, User $courier): void
    {
        $sequence = (int) $round->stops()->max('sequence');

        $packageIds = $this->readyPackages($courier)
            ->whereNotIn('id', $round->stops()->select('package_id'))
            ->orderBy('id')
            ->pluck('id');

        foreach ($packageIds as $packageId) {
            $round->stops()->create(['package_id' => $packageId, 'sequence' => ++$sequence]);
        }
    }
}
