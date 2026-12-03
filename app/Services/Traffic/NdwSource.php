<?php

namespace App\Services\Traffic;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;

/**
 * Haalt het verkeer op bij NDW (opendata.ndw.nu, gratis en zonder sleutel): een gezipt XML-bestand (DATEX II).
 *
 * Gebruikt door: TrafficImportService, via de interface TrafficSource.
 */
class NdwSource implements TrafficSource
{
    /** Een rijbaan- of rijstrookafsluiting die langer duurt dan dit aantal dagen is een geplande werkzaamheid en geen hinder van vandaag. */
    private const MAX_CLOSURE_DAYS = 7;

    private const XSI = 'http://www.w3.org/2001/XMLSchema-instance';

    /** @var array<string, string> prefix => namespace van DATEX II versie 3 */
    private const NAMESPACES = [
        'sit' => 'http://datex2.eu/schema/3/situation',
        'com' => 'http://datex2.eu/schema/3/common',
        'loc' => 'http://datex2.eu/schema/3/locationReferencing',
    ];

    /** @var array<string, array{string, string}> DATEX-recordtype => [ons type, tekst]; andere records (snelheidsborden, omleidingen) zijn geen hinder voor de koerier */
    private const TYPES = [
        'Accident' => ['accident', 'Ongeval'],
        'AbnormalTraffic' => ['jam', 'File'],
        'VehicleObstruction' => ['obstruction', 'Obstakel op de weg'],
        'GeneralObstruction' => ['obstruction', 'Obstakel op de weg'],
        'MaintenanceWorks' => ['roadworks', 'Wegwerkzaamheden'],
        'WeatherRelatedRoadConditions' => ['other', 'Verkeershinder'],
    ];

    /** @var array<string, string> soort afsluiting => tekst; andere soorten (spitsstrook, rijstroken verlegd) laten we weg */
    private const CLOSURES = [
        'roadClosed' => 'Weg afgesloten',
        'carriagewayClosures' => 'Rijbaan afgesloten',
        'laneClosures' => 'Rijstrook afgesloten',
    ];

    /**
     * Naam van de bron, zoals die in traffic_reports.source komt.
     */
    public function name(): string
    {
        return 'ndw';
    }

    /**
     * Stappen: downloaden → uitpakken → XML lezen → elk record door parse().
     * Gaat er iets mis, dan volgt een fout en blijven de oude meldingen staan.
     */
    public function fetch(): array
    {
        $response = Http::timeout(30)->retry(2, 1000, throw: false)->get(config('services.traffic.ndw_url'));

        if ($response->failed()) {
            throw new RuntimeException("NDW gaf status {$response->status()}.");
        }

        $body = $response->body();
        $xml = str_starts_with($body, "\x1f\x8b") ? gzdecode($body) : $body;

        // LIBXML_NONET: een bestand van buiten mag geen andere bronnen laden
        $feed = $xml === false ? false : @simplexml_load_string($xml, options: LIBXML_NONET);

        // === false: een SimpleXMLElement zonder kinderen in de standaardnamespace telt anders als "leeg"
        if ($feed === false) {
            throw new RuntimeException('NDW gaf geen geldig XML-bestand.');
        }

        $records = $this->xpath($feed, '//sit:situationRecord');

        // Een leeg bestand is een storing, geen schone lei: de oude meldingen blijven dan staan
        if (! $records) {
            throw new RuntimeException('NDW gaf een bestand zonder meldingen.');
        }

        return array_values(array_filter(array_map($this->parse(...), $records)));
    }

    /**
     * Zet één XML-record om naar een melding, of null als het geen hinder voor de koerier is.
     *
     * @return array{external_id: string, type: string, road: null, description: string, latitude: ?float, longitude: ?float, valid_from: ?Carbon, valid_until: ?Carbon}|null
     */
    private function parse(SimpleXMLElement $record): ?array
    {
        $recordType = Str::after((string) $record->attributes(self::XSI)['type'], ':');
        $closureKind = null;

        if ($recordType === 'RoadOrCarriagewayOrLaneManagement') {
            $closureKind = $this->text($record, 'sit:roadOrCarriagewayOrLaneManagementType');
            [$type, $label] = isset(self::CLOSURES[$closureKind]) ? ['closure', self::CLOSURES[$closureKind]] : [null, null];
        } else {
            [$type, $label] = self::TYPES[$recordType] ?? [null, null];
        }

        $id = (string) $record['id'];

        if ($label === null || $id === '') {
            return null;
        }

        $validFrom = $this->time($record, 'overallStartTime');
        $validUntil = $this->time($record, 'overallEndTime');

        // Langlopende werkzaamheden zitten al in de navigatie van de koerier; een volledig afgesloten weg tonen we altijd
        if ($type === 'closure' && $closureKind !== 'roadClosed' && $validFrom && $validUntil && $validUntil->gt($validFrom->copy()->addDays(self::MAX_CLOSURE_DAYS))) {
            return null;
        }

        [$latitude, $longitude] = $this->coordinates($record);

        return [
            'external_id' => $id,
            'type' => $type,
            'road' => null,
            'description' => $this->description($label, $record),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'valid_from' => $validFrom,
            'valid_until' => $validUntil,
        ];
    }

    /**
     * Bouwt de tekst, bijvoorbeeld "File, ca. 3 min vertraging (toelichting van NDW)", maximaal 500 tekens.
     */
    private function description(string $label, SimpleXMLElement $record): string
    {
        $delaySeconds = (float) $this->text($record, 'sit:impact/sit:delays/sit:delayTimeValue');
        $detail = $this->text($record, 'sit:generalPublicComment/sit:comment/com:values/com:value')
            ?? $this->text($record, 'sit:cause/sit:causeDescription/com:values/com:value');

        return Str::limit(
            $label
            .($delaySeconds >= 60 ? ', ca. '.round($delaySeconds / 60).' min vertraging' : '')
            .($detail ? " ({$detail})" : ''),
            500,
            '',
        );
    }

    /**
     * Het eerste punt van de melding (of het begin van een lijn); hiermee wordt later de provincie bepaald.
     *
     * @return array{?float, ?float}
     */
    private function coordinates(SimpleXMLElement $record): array
    {
        if (($latitude = $this->text($record, './/loc:pointCoordinates/loc:latitude')) !== null) {
            return [(float) $latitude, (float) $this->text($record, './/loc:pointCoordinates/loc:longitude')];
        }

        $line = preg_split('/\s+/', trim($this->text($record, './/loc:posList') ?? ''));

        return count($line) >= 2 && is_numeric($line[0]) && is_numeric($line[1]) ? [(float) $line[0], (float) $line[1]] : [null, null];
    }

    /**
     * Leest een begin- of eindtijd en zet die om naar onze tijdzone.
     */
    private function time(SimpleXMLElement $record, string $field): ?Carbon
    {
        $value = $this->text($record, "sit:validity/com:validityTimeSpecification/com:{$field}");

        return $value ? Carbon::parse($value)->setTimezone(config('app.timezone')) : null;
    }

    /**
     * De tekst op een plek in de XML, of null als die leeg is of ontbreekt.
     */
    private function text(SimpleXMLElement $record, string $query): ?string
    {
        $value = trim((string) ($this->xpath($record, $query)[0] ?? ''));

        return $value === '' ? null : $value;
    }

    /**
     * Zoekt in de XML, met de namespaces van DATEX II geregistreerd.
     *
     * @return list<SimpleXMLElement>
     */
    private function xpath(SimpleXMLElement $node, string $query): array
    {
        foreach (self::NAMESPACES as $prefix => $uri) {
            $node->registerXPathNamespace($prefix, $uri);
        }

        return $node->xpath($query) ?: [];
    }
}
