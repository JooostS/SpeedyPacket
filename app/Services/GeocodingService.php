<?php

namespace App\Services;

use App\Models\Package;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Zet afleveradressen op de kaart met de Locatieserver van PDOK (gratis, zonder sleutel). De uitkomst wordt bij het
 * pakket bewaard, dus elk adres wordt hooguit één keer opgezocht.
 *
 * Gebruikt door: CourierMapController, vlak voordat de kaart van de koerier wordt getoond.
 */
class GeocodingService
{
    private const URL = 'https://api.pdok.nl/bzk/locatieserver/search/v3_1/free';

    /**
     * Zoekt de pakketten op die nog niet zijn opgezocht. Is PDOK niet bereikbaar, dan blijft het pakket "nog niet
     * opgezocht" en volgt een nieuwe poging bij de volgende keer, zonder dat de kaart er stuk van gaat.
     *
     * Zo werkt het: (1) alleen pakketten zonder geocoded_at, (2) alle adressen tegelijk opvragen bij PDOK op postcode
     * en huisnummer, (3) lukt dat niet, dan één keer op straat, nummer en plaats, (4) coördinaten en tijdstip
     * opslaan bij het pakket.
     * Gebruikt door: CourierMapController.
     *
     * @param  Collection<int, Package>  $packages
     */
    public function locate(Collection $packages): void
    {
        $todo = $packages->filter(fn (Package $package) => $package->geocoded_at === null)->keyBy('id');

        if ($todo->isEmpty()) {
            return;
        }

        // Eerst alle adressen tegelijk met postcode en huisnummer, dat is het nauwkeurigst
        $responses = Http::pool(fn (Pool $pool) => $todo
            ->map(fn (Package $package) => $pool->as((string) $package->id)->timeout(5)->get($this->url($this->exactQuery($package))))
            ->all());

        foreach ($todo as $package) {
            $response = $responses[$package->id] ?? null;

            if (! $this->answered($response)) {
                continue;
            }

            $point = $this->point($response);

            // Klopt de postcode niet, dan nog een keer op straat, nummer en plaats (zonder postcode)
            if ($point === null) {
                $fallback = $this->fallback($package);

                if ($fallback === false) {
                    continue;
                }

                $point = $fallback;
            }

            $package->forceFill([
                'latitude' => $point[0] ?? null,
                'longitude' => $point[1] ?? null,
                'geocoded_at' => now(),
            ])->save();
        }
    }

    /**
     * De nauwkeurige zoekopdracht: postcode en huisnummer moeten precies kloppen. Gebruikt door: locate().
     *
     * @return list<string> de zoekopdracht in de vorm van losse "sleutel=waarde"-paren (fq mag meerdere keren)
     */
    private function exactQuery(Package $package): array
    {
        $number = $this->houseNumber($package);

        return [
            'q='.rawurlencode("{$package->delivery_postcode} {$number}"),
            'fq='.rawurlencode('type:adres'),
            'fq='.rawurlencode("postcode:{$package->delivery_postcode}"),
            'fq='.rawurlencode("huisnummer:{$number}"),
            'rows=1',
            'fl=centroide_ll',
        ];
    }

    /**
     * Tweede poging als de postcode niet bekend is: zoekt op straat, huisnummer en plaats.
     * Gebruikt door: locate(), alleen als de eerste zoekopdracht niets vond.
     *
     * @return array{float, float}|array{}|false de coördinaten, een lege lijst als er niets is gevonden, false bij een storing
     */
    private function fallback(Package $package): array|false
    {
        $number = $this->houseNumber($package);

        try {
            $response = Http::timeout(5)->get($this->url([
                'q='.rawurlencode("{$package->delivery_street} {$number} {$package->delivery_city}"),
                'fq='.rawurlencode('type:adres'),
                'fq='.rawurlencode('straatnaam:"'.str_replace('"', '', $package->delivery_street).'"'),
                'fq='.rawurlencode('woonplaatsnaam:"'.str_replace('"', '', $package->delivery_city).'"'),
                'fq='.rawurlencode("huisnummer:{$number}"),
                'rows=1',
                'fl=centroide_ll',
            ]));
        } catch (ConnectionException) {
            return false;
        }

        return $response->successful() ? ($this->point($response) ?? []) : false;
    }

    /**
     * Het huisnummer zonder toevoeging: "4a" en "12-H" zoeken we op 4 en 12.
     * Gebruikt door: exactQuery() en fallback().
     */
    private function houseNumber(Package $package): int
    {
        return (int) $package->delivery_house_number;
    }

    /**
     * Plakt de zoekparameters achter het adres van PDOK. Gebruikt door: locate() en fallback().
     *
     * @param  list<string>  $parameters
     */
    private function url(array $parameters): string
    {
        return self::URL.'?'.implode('&', $parameters);
    }

    /**
     * Heeft PDOK netjes geantwoord? Bij een storing of time-out is het antwoord geen geldige response.
     * Gebruikt door: locate().
     */
    private function answered(mixed $response): bool
    {
        return $response instanceof Response && $response->successful();
    }

    /**
     * Haalt de coördinaten uit het antwoord van PDOK. Gebruikt door: locate() en fallback().
     *
     * @return array{float, float}|null breedtegraad en lengtegraad van het eerste adres, of null als er geen is
     */
    private function point(Response $response): ?array
    {
        $centre = $response->json('response.docs.0.centroide_ll');

        // PDOK geeft "POINT(5.1171 52.0931)": eerst de lengte, dan de breedte
        if (is_string($centre) && preg_match('/POINT\(\s*(-?[\d.]+)\s+(-?[\d.]+)\s*\)/', $centre, $matches)) {
            return [(float) $matches[2], (float) $matches[1]];
        }

        return null;
    }
}
