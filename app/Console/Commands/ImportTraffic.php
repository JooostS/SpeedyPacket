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
     * Importeert het verkeer; bij een fout blijven de oude meldingen staan.
     * Draait elke 5 minuten via de scheduler, of met de hand: php artisan traffic:import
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
