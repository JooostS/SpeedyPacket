<?php

namespace App\Console\Commands;

use App\Models\ApiClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('api-client:create {name : De naam van het systeem, bijvoorbeeld Facturatie}')]
#[Description('Maak een API-client aan en toon zijn token (alleen nu, daarna is het niet meer op te vragen)')]
class CreateApiClient extends Command
{
    /**
     * Maakt een systeem (zoals Facturatie) aan dat de API mag gebruiken.
     *
     * Zo werkt het: maakt een willekeurig token, slaat alleen de hash op en toont het token één keer.
     * Gebruikt door: de beheerder met de hand, via `php artisan api-client:create Facturatie`.
     */
    public function handle(): int
    {
        $token = Str::random(40);

        ApiClient::create([
            'name' => $this->argument('name'),
            'token_hash' => hash('sha256', $token),
            'is_active' => true,
        ]);

        $this->info('API-client aangemaakt. Bewaar dit token nu: het wordt alleen als hash opgeslagen.');
        $this->line($token);

        return self::SUCCESS;
    }
}
