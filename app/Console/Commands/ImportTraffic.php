<?php

namespace App\Console\Commands;

use App\Services\Traffic\TrafficSource;
use App\Services\TrafficImportService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('traffic:import')]
#[Description('Haal de actuele verkeersmeldingen op en werk traffic_reports bij (elke 5 minuten via de scheduler)')]
class ImportTraffic extends Command
{
    /**
     * Voert de import uit en meldt hoeveel meldingen er zijn bijgewerkt. Bij een fout blijven de oude meldingen staan.
     *
     * Zo werkt het: TrafficImportService::import haalt de meldingen op bij de bron (NdwSource) en slaat ze op.
     * Gebruikt door: de scheduler in routes/console.php (elke 5 minuten), of met de hand via `php artisan traffic:import`.
     */
    public function handle(TrafficImportService $import, TrafficSource $source): int
    {
        try {
            $count = $import->import($source);
        } catch (Throwable $exception) {
            // bij een storing blijven de oude meldingen staan
            Log::warning('Verkeersimport mislukt: '.$exception->getMessage());
            $this->error('Verkeersimport mislukt: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info("{$count} verkeersmeldingen bijgewerkt.");

        return self::SUCCESS;
    }
}
