<?php

namespace App\Services;

use App\Models\Province;
use App\Models\TrafficReport;
use App\Services\Traffic\TrafficSource;
use Illuminate\Support\Facades\DB;

/**
 * Zet de meldingen van een bron in traffic_reports (TO 6.2).
 * Mislukt het ophalen, dan verandert er niets.
 *
 * Gebruikt door: het commando traffic:import, elke 5 minuten.
 */
class TrafficImportService
{
    /** Breedte en lengte van het midden van elke provincie. */
    private const CENTRES = [
        'GR' => [53.25, 6.75],
        'FR' => [53.10, 5.85],
        'DR' => [52.85, 6.60],
        'OV' => [52.45, 6.45],
        'FL' => [52.50, 5.45],
        'GE' => [52.05, 5.85],
        'UT' => [52.10, 5.15],
        'NH' => [52.60, 4.85],
        'ZH' => [52.00, 4.45],
        'ZE' => [51.45, 3.80],
        'NB' => [51.55, 5.20],
        'LI' => [51.20, 5.95],
    ];

    /** Verder dan dit (in graden, ongeveer 75 km) van alle provinciemiddens telt een melding niet mee. */
    private const MAX_DISTANCE = 0.7;

    /**
     * Stappen: ophalen → alleen meldingen die nu gelden → provincie bepalen → opslaan of bijwerken (upsert) →
     * verwijderen wat de bron niet meer geeft.
     *
     * @return int het aantal meldingen dat nu geldt
     */
    public function import(TrafficSource $source): int
    {
        $reports = $source->fetch();
        $now = now();
        $provinceIds = Province::pluck('id', 'code');

        $rows = collect($reports)
            // een toekomstige melding volgt bij een volgende import; een verlopen melding komt er niet in
            ->filter(fn (array $report) => ($report['valid_from'] === null || $report['valid_from']->lte($now))
                && ($report['valid_until'] === null || $report['valid_until']->gt($now)))
            ->map(fn (array $report) => [
                ...$report,
                'source' => $source->name(),
                'province_id' => $provinceIds[$this->provinceCode($report['latitude'], $report['longitude'])] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values();

        DB::transaction(function () use ($rows, $source, $now) {
            foreach ($rows->chunk(500) as $chunk) {
                TrafficReport::upsert(
                    $chunk->all(),
                    ['source', 'external_id'],
                    ['province_id', 'type', 'road', 'description', 'latitude', 'longitude', 'valid_from', 'valid_until', 'updated_at'],
                );
            }

            // wat in deze import niet is bijgewerkt, staat niet meer in de bron
            TrafficReport::where('source', $source->name())->where('updated_at', '<', $now)->delete();
        });

        return $rows->count();
    }

    /**
     * De provincie waarvan het midden het dichtst bij het punt ligt, of null als alles te ver is (zee, buitenland).
     * Dit is een benadering: vlak bij een grens kan het afwijken.
     */
    public function provinceCode(?float $latitude, ?float $longitude): ?string
    {
        if ($latitude === null || $longitude === null) {
            return null;
        }

        $nearest = null;
        $shortest = self::MAX_DISTANCE;

        foreach (self::CENTRES as $code => [$centreLatitude, $centreLongitude]) {
            // een graad lengte is hier korter dan een graad breedte, daarom de 0,62
            $distance = hypot($latitude - $centreLatitude, ($longitude - $centreLongitude) * 0.62);

            if ($distance < $shortest) {
                $shortest = $distance;
                $nearest = $code;
            }
        }

        return $nearest;
    }
}
