<?php

namespace App\Services;

use App\Exceptions\StatusTransitionNotAllowed;
use App\Models\ChangeLog;
use App\Models\Package;
use App\Models\PostcodeRange;
use App\Models\PriceClass;
use App\Models\Status;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pakketten aanmelden (UC-04 t/m UC-07): rayon bepalen, prijs uit de prijstabel, QR-token en beginstatussen.
 * Ook het wijzigen van een pakket door de DC-coördinator (UC-22) en door de ontvanger (UC-13).
 *
 * Gebruikt door: PackageController (verzender), DcPackageController (coördinator), RecipientPackageController
 * (ontvanger) en de PackageSeeder (testdata).
 */
class PackageService
{
    public function __construct(private StatusService $statusService, private TrackingCodeService $trackingCodes) {}

    /**
     * Meld alle blokken aan in één transactie: is er één ongeldig, dan wordt er niets opgeslagen (UC-07 3a).
     *
     * Zo werkt het: elk blok van het formulier is één pakket en gaat door register().
     * Gebruikt door: PackageController::store, na het formulier "Pakket aanmelden".
     *
     * @param  array<int|string, array<string, mixed>>  $blocks  gevalideerde invoer, zie StorePackagesRequest
     * @return Collection<int, Package>
     *
     * @throws ValidationException als een postcode of formaat niet past, met de sleutel van het blok
     */
    public function registerMany(User $sender, array $blocks): Collection
    {
        return DB::transaction(
            fn () => collect($blocks)->map(fn (array $block, int|string $index) => $this->register($sender, $block, $index))->values()
        );
    }

    /**
     * De DC-coördinator bewerkt een pakket (UC-22). Bezorgdatum en afleveradres zitten hier bewust niet bij.
     * Oude en nieuwe waarden komen in het wijzigingslog, de prijs volgt uit gewicht en afmetingen, en een
     * nieuwe status loopt via de StatusService. Mislukt er iets, dan wordt niets opgeslagen.
     *
     * Zo werkt het: de nieuwe waarden worden eerst alleen ingevuld (fill), daarna schrijft ChangeLog per veranderd veld
     * een regel weg en pas dan wordt het pakket opgeslagen.
     * Gebruikt door: DcPackageController::update.
     *
     * @param  array{weight_kg: numeric-string|float|int, length_cm: int|string, width_cm: int|string, height_cm: int|string, province_id: int|string, storage_location_id?: int|string|null, status?: string|null, reason?: string|null}  $data
     *
     * @throws ValidationException als het pakket niet meer in de prijstabel past
     * @throws StatusTransitionNotAllowed als de nieuwe status niet mag, geen reden heeft of er geen plek vrij is
     */
    public function updateDetails(Package $package, array $data, User $actor): void
    {
        DB::transaction(function () use ($package, $data, $actor) {
            $package->fill([
                ...$this->sizeAndPrice($data, 'weight_kg'),
                'province_id' => (int) $data['province_id'],
                'storage_location_id' => filled($data['storage_location_id'] ?? null) ? (int) $data['storage_location_id'] : null,
            ]);

            ChangeLog::recordDirty('package', $package, $actor);
            $package->save();

            if (filled($data['status'] ?? null) && $data['status'] !== $package->status->code) {
                $this->statusService->set($package, $data['status'], $actor, 'manual', $data['reason'] ?? null);
            }
        });
    }

    /**
     * De ontvanger (of de beheerder) wijzigt bezorgdatum en afleveradres (UC-13). Oude en nieuwe waarden komen in het
     * wijzigingslog, bij een andere provincie krijgt het pakket een nieuwe plek en elke wijziging geeft een nieuwe
     * track-and-tracecode (BR-07). Mislukt er iets, dan wordt niets opgeslagen.
     *
     * Zo werkt het: het pakket wordt vergrendeld, we controleren of de ontvanger nog mag wijzigen, zetten de nieuwe
     * waarden erin en bepalen het rayon opnieuw uit de postcode. Is er niets veranderd, dan stopt de functie. Anders:
     * een veranderd adres wist de kaartplek (die wordt opnieuw opgezocht), de wijzigingen komen in het log en er komt
     * een nieuwe trackcode.
     * Gebruikt door: RecipientPackageController::update.
     *
     * @param  array{delivery_date: string, street: string, postcode: string, city: string}  $data
     * @return bool false als er niets is veranderd
     *
     * @throws ValidationException als het pakket al in bezorging of afgeleverd is, of de postcode buiten ons gebied valt
     * @throws StatusTransitionNotAllowed als er in de nieuwe provincie geen opslagplek vrij is
     */
    public function updateDelivery(Package $package, array $data, User $actor): bool
    {
        $changed = DB::transaction(function () use ($package, $data, $actor): bool {
            // vergrendeld, zodat de koerier het pakket niet net meekrijgt terwijl de ontvanger wijzigt
            $current = Package::query()->with('status')->lockForUpdate()->findOrFail($package->id);

            if (! $current->canRecipientEdit()) {
                throw ValidationException::withMessages([
                    'delivery_date' => 'Dit pakket is al in bezorging of afgeleverd. Wijzigen is niet meer mogelijk.',
                ]);
            }

            [$street, $houseNumber] = $this->splitStreet($data['street']);

            $current->fill([
                'delivery_date' => $data['delivery_date'],
                'delivery_street' => $street,
                'delivery_house_number' => $houseNumber,
                'delivery_postcode' => $data['postcode'],
                'delivery_city' => $data['city'],
                'province_id' => $this->provinceIdFor($data['postcode'], 'postcode'),
            ]);

            if (! $current->isDirty()) {
                return false;
            }

            $provinceChanged = $current->isDirty('province_id');

            // Een ander adres staat ergens anders op de kaart: het wordt opnieuw opgezocht zodra een koerier de kaart opent
            if ($current->isDirty(['delivery_street', 'delivery_house_number', 'delivery_postcode', 'delivery_city'])) {
                $current->forceFill(['latitude' => null, 'longitude' => null, 'geocoded_at' => null]);
            }

            ChangeLog::recordDirty('package', $current, $actor, ['latitude', 'longitude', 'geocoded_at']);
            $current->save();

            if ($provinceChanged) {
                $this->statusService->reassignStorageLocation($current);
            }

            $this->trackingCodes->issue($current);

            return true;
        });

        $package->refresh();

        return $changed;
    }

    /**
     * Het rayon bij een postcode.
     *
     * Zo werkt het: de eerste 4 cijfers van de postcode worden opgezocht in de tabel postcode_ranges.
     * Gebruikt door: register() en updateDelivery().
     *
     * @throws ValidationException met de opgegeven sleutel als wij daar niet bezorgen
     */
    private function provinceIdFor(string $postcode, string $errorKey): int
    {
        $postcodeDigits = (int) substr($postcode, 0, 4);

        return PostcodeRange::query()
            ->where('postcode_from', '<=', $postcodeDigits)
            ->where('postcode_to', '>=', $postcodeDigits)
            ->value('province_id')
            ?? throw ValidationException::withMessages([$errorKey => 'Wij bezorgen niet in dit postcodegebied.']);
    }

    /**
     * De afmetingen, het gewicht in gram en de prijsklasse met prijs voor één pakket.
     *
     * Zo werkt het: het gewicht gaat van kilo's naar gram, daarna zoekt PriceClass::forPackage de klasse die bij het
     * gewicht en de grootste afmeting past.
     * Gebruikt door: register() en updateDetails().
     *
     * @throws ValidationException met de opgegeven sleutel als het pakket niet in de prijstabel past
     */
    private function sizeAndPrice(array $data, string $errorKey): array
    {
        $weightInGrams = (int) round((float) $data['weight_kg'] * 1000);
        $largestDimension = max((int) $data['length_cm'], (int) $data['width_cm'], (int) $data['height_cm']);

        $priceClass = PriceClass::forPackage($weightInGrams, $largestDimension)
            ?? throw ValidationException::withMessages([$errorKey => 'Dit pakket is te zwaar of te groot voor onze prijstabel.']);

        return [
            'weight_g' => $weightInGrams,
            'length_cm' => (int) $data['length_cm'],
            'width_cm' => (int) $data['width_cm'],
            'height_cm' => (int) $data['height_cm'],
            'price_class_id' => $priceClass->id,
            'price' => $priceClass->price,
        ];
    }

    /**
     * Meldt één pakket aan.
     *
     * Zo werkt het: rayon en prijs bepalen, pakket opslaan met status "Besteld", pakketnummer maken (SP-000123),
     * status "Aangemeld bij verzender" zetten en een trackcode uitgeven.
     * Gebruikt door: registerMany().
     *
     * @param  array<string, mixed>  $block
     */
    private function register(User $sender, array $block, int|string $index): Package
    {
        $provinceId = $this->provinceIdFor($block['postcode'], "packages.{$index}.postcode");

        $sizeAndPrice = $this->sizeAndPrice($block, "packages.{$index}.weight_kg");

        [$street, $houseNumber] = $this->splitStreet($block['street']);

        $package = Package::create([
            'qr_token' => $this->newQrToken(),
            'sender_id' => $sender->id,
            'recipient_name' => $block['recipient_name'],
            'recipient_email' => $block['recipient_email'],
            'delivery_street' => $street,
            'delivery_house_number' => $houseNumber,
            'delivery_postcode' => $block['postcode'],
            'delivery_city' => $block['city'],
            'province_id' => $provinceId,
            'delivery_date' => $block['delivery_date'],
            ...$sizeAndPrice,
            'status_id' => Status::withCode('ordered')->id,
        ]);

        $package->update(['package_number' => sprintf('SP-%06d', $package->id)]);

        // UC-04 stap 5: "Besteld" is het begin, "Aangemeld bij verzender" volgt direct door het systeem
        $package->statusLogs()->create(['status_id' => $package->status_id, 'user_id' => $sender->id, 'method' => 'system']);
        $this->statusService->set($package, 'registered_at_sender', null, 'system');

        // UC-14: een aangemeld pakket krijgt meteen zijn track-and-tracecode
        $this->trackingCodes->issue($package);

        return $package;
    }

    /**
     * Een willekeurige token die bij precies één pakket hoort; bij een botsing volgt een nieuwe (UC-06 2a).
     * De token staat in de QR-code op het label.
     * Gebruikt door: register().
     */
    private function newQrToken(): string
    {
        do {
            $token = Str::random(32);
        } while (Package::where('qr_token', $token)->exists());

        return $token;
    }

    /**
     * "Dorpsstraat 4a" wordt ["Dorpsstraat", "4a"]. De validatie garandeert dat het huisnummer achteraan staat.
     * Zo werkt het: een reguliere expressie pakt het laatste woord met een cijfer als huisnummer.
     * Gebruikt door: register() en updateDelivery().
     *
     * @return array{string, string}
     */
    private function splitStreet(string $street): array
    {
        preg_match('/^(.+)\s+(\d+[A-Za-z0-9\-]*)$/', trim($street), $matches);

        return [$matches[1], $matches[2]];
    }
}
