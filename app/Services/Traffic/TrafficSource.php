<?php

namespace App\Services\Traffic;

use Illuminate\Support\Carbon;

/**
 * Een bron van verkeersmeldingen (TO 6.2). Een nieuwe bron, zoals ANWB, vraagt alleen een nieuwe klasse.
 *
 * Nu is er één bron: NdwSource. In AppServiceProvider staat welke klasse bij deze interface hoort.
 * Gebruikt door: TrafficImportService, die alleen deze twee functies nodig heeft.
 */
interface TrafficSource
{
    /**
     * Korte naam van de bron, zoals die in traffic_reports.source komt.
     */
    public function name(): string;

    /**
     * Alle meldingen die de bron nu geeft.
     *
     * @return list<array{external_id: string, type: string, road: ?string, description: string, latitude: ?float, longitude: ?float, valid_from: ?Carbon, valid_until: ?Carbon}>
     *
     * @throws \RuntimeException als de bron niet bereikbaar is of geen geldig bestand geeft
     */
    public function fetch(): array;
}
