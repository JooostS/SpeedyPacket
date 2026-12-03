<?php

namespace App\Services\Traffic;

use Illuminate\Support\Carbon;

/**
 * Een bron van verkeersmeldingen (TO 6.2). Nu alleen NdwSource (gekoppeld in AppServiceProvider);
 * een andere bron vraagt alleen een nieuwe klasse.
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
