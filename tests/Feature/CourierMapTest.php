<?php

use App\Models\ChangeLog;
use App\Models\DeliveryRound;
use App\Models\DeliveryStop;
use App\Models\Package;
use App\Models\Province;
use App\Models\Role;
use App\Models\User;
use App\Services\GeocodingService;
use App\Services\PackageService;
use Database\Seeders\PostcodeRangeSeeder;
use Database\Seeders\PriceClassSeeder;
use Database\Seeders\ProvinceSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StatusSeeder;
use Database\Seeders\StatusTransitionSeeder;
use Database\Seeders\StorageLocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed([
    RoleSeeder::class, ProvinceSeeder::class, PostcodeRangeSeeder::class, StorageLocationSeeder::class,
    PriceClassSeeder::class, StatusSeeder::class, StatusTransitionSeeder::class,
]));

/**
 * Een antwoord van PDOK met één adres op deze plek (PDOK geeft eerst de lengte, dan de breedte).
 */
function pdokFound(float $latitude, float $longitude): array
{
    return ['response' => ['numFound' => 1, 'docs' => [['centroide_ll' => "POINT({$longitude} {$latitude})"]]]];
}

function pdokEmpty(): array
{
    return ['response' => ['numFound' => 0, 'docs' => []]];
}

function mapCourier(): User
{
    $courier = User::factory()->withRole(Role::COURIER)->create(['province_id' => Province::firstWhere('code', 'UT')->id]);
    test()->actingAs($courier)->withSession(['two_factor_passed' => true]);

    return $courier;
}

/**
 * Een pakket dat vandaag in Utrecht bezorgd wordt.
 *
 * @param  array<string, mixed>  $attributes
 */
function utrechtPackage(array $attributes = []): Package
{
    return Package::factory()->withStatus('handed_to_delivery_courier')->create([
        'province_id' => Province::firstWhere('code', 'UT')->id,
        'delivery_date' => today(),
        'delivery_street' => 'Oudegracht',
        'delivery_house_number' => '112',
        'delivery_postcode' => '3511AW',
        'delivery_city' => 'Utrecht',
        ...$attributes,
    ]);
}

it('looks up an address with postcode and house number and keeps the coordinates', function () {
    Http::fake(['api.pdok.nl/*' => Http::response(pdokFound(52.09310073, 5.11751586))]);
    $package = utrechtPackage();

    app(GeocodingService::class)->locate(collect([$package]));

    // MySQL bewaart 6 decimalen (ca. 10 cm), de test-database meer; een marge van 1 m is ruim voldoende
    expect((float) $package->fresh()->latitude)->toEqualWithDelta(52.09310073, 0.00001)
        ->and((float) $package->fresh()->longitude)->toEqualWithDelta(5.11751586, 0.00001)
        ->and($package->fresh()->geocoded_at)->not->toBeNull();

    // strikt op postcode en huisnummer: de Locatieserver zoekt anders vaag en zet de pin bij het verkeerde huis
    Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), 'fq=postcode:3511AW')
        && str_contains(urldecode($request->url()), 'fq=huisnummer:112'));
});

it('searches a house number with an addition on the number only', function () {
    Http::fake(['api.pdok.nl/*' => Http::response(pdokFound(52.0, 5.0))]);

    app(GeocodingService::class)->locate(collect([utrechtPackage(['delivery_house_number' => '12-H'])]));

    Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), 'fq=huisnummer:12&'));
});

it('falls back on street, number and city when the postcode is not known', function () {
    Http::fake(fn (Request $request) => Http::response(
        str_contains(urldecode($request->url()), 'fq=postcode:') ? pdokEmpty() : pdokFound(52.0931, 5.1175)
    ));
    $package = utrechtPackage(['delivery_postcode' => '1000AA']);

    app(GeocodingService::class)->locate(collect([$package]));

    expect((float) $package->fresh()->latitude)->toBe(52.0931);
    Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), 'fq=straatnaam:"Oudegracht"')
        && str_contains(urldecode($request->url()), 'fq=woonplaatsnaam:"Utrecht"'));
});

it('does not search an unknown address again and does not guess a place', function () {
    Http::fake(['api.pdok.nl/*' => Http::response(pdokEmpty())]);
    $package = utrechtPackage(['delivery_street' => 'Nergensstraat']);

    app(GeocodingService::class)->locate(collect([$package]));

    expect($package->fresh()->hasLocation())->toBeFalse()->and($package->fresh()->geocoded_at)->not->toBeNull();

    Http::fake(['api.pdok.nl/*' => Http::response(pdokFound(52.0, 5.0))]);
    app(GeocodingService::class)->locate(collect([$package->fresh()]));

    Http::assertNothingSent();
});

it('does not search addresses that were already found', function () {
    Http::fake();
    $package = utrechtPackage();
    $package->forceFill(['latitude' => 52.0931, 'longitude' => 5.1175, 'geocoded_at' => now()])->save();

    app(GeocodingService::class)->locate(collect([$package->fresh()]));

    Http::assertNothingSent();
});

it('tries again next time when PDOK is down', function (callable $fake) {
    // $fake is een functie, zodat Http::response() pas in de test wordt aangemaakt
    Http::fake($fake());
    $package = utrechtPackage();

    app(GeocodingService::class)->locate(collect([$package]));

    expect($package->fresh()->hasLocation())->toBeFalse()->and($package->fresh()->geocoded_at)->toBeNull();
})->with([
    'server error' => [fn () => ['api.pdok.nl/*' => Http::response('', 503)]],
    'no connection' => [fn () => ['api.pdok.nl/*' => fn () => throw new ConnectionException('geen verbinding')]],
]);

it('clears the place of a package when the recipient moves the address but not for a new date', function () {
    $recipient = User::factory()->withRole(Role::RECIPIENT)->create();
    $package = Package::factory()->withStatus('registered_at_sender')->create([
        'recipient_email' => $recipient->email,
        'delivery_date' => today()->addDays(2),
        'delivery_postcode' => '3511AX', // een vaste postcode in een bezorgd gebied; een willekeurige viel soms erbuiten
    ]);
    $package->forceFill(['latitude' => 52.0931, 'longitude' => 5.1175, 'geocoded_at' => now()])->save();

    $change = fn (array $data) => app(PackageService::class)->updateDelivery($package->fresh(), [
        'delivery_date' => today()->addDays(2)->toDateString(),
        'street' => "{$package->delivery_street} {$package->delivery_house_number}",
        'postcode' => $package->delivery_postcode,
        'city' => $package->delivery_city,
        ...$data,
    ], $recipient);

    $change(['delivery_date' => today()->addDays(4)->toDateString()]);
    expect($package->fresh()->hasLocation())->toBeTrue();

    $change(['street' => 'Oudegracht 112', 'postcode' => '3511AW', 'city' => 'Utrecht']);
    expect($package->fresh()->hasLocation())->toBeFalse()->and($package->fresh()->geocoded_at)->toBeNull();

    // de wijzigingslog gaat over wat de ontvanger veranderde, niet over de coördinaten
    expect(ChangeLog::where('subject_type', 'package')->pluck('field')->all())
        ->not->toContain('latitude', 'longitude', 'geocoded_at');
});

it('shows a courier the stops of today on the map, numbered like the list', function () {
    Http::fake(['api.pdok.nl/*' => Http::sequence()->push(pdokFound(52.0931, 5.1175))->push(pdokFound(52.0899, 5.1183))]);
    $courier = mapCourier();
    $first = utrechtPackage(['recipient_name' => 'Lotte Meijer']);
    $second = utrechtPackage(['recipient_name' => 'Emma de Boer', 'delivery_street' => 'Mariaplaats', 'delivery_house_number' => '3', 'delivery_postcode' => '3511LH']);

    $this->get('/koerier/kaart')
        ->assertOk()
        ->assertSee('data-courier-map', false)
        ->assertSee('Naar de bezorglijst')
        ->assertViewHas('mapStops', fn ($stops) => $stops->pluck('number')->all() === [1, 2]
            && $stops->pluck('name')->all() === ['Lotte Meijer', 'Emma de Boer']
            && $stops->pluck('address')->all() === ['Oudegracht 112', 'Mariaplaats 3']
            && $stops->every(fn (array $stop) => $stop['lat'] > 52 && $stop['lng'] > 5 && $stop['done'] === false)
            && str_contains($stops[0]['url'], '/koerier/stops/'));

    expect(DeliveryRound::where('courier_id', $courier->id)->exists())->toBeTrue();
});

it('lists the stops it could not find instead of leaving them out silently', function () {
    Http::fake(['api.pdok.nl/*' => Http::response(pdokEmpty())]);
    mapCourier();
    utrechtPackage(['delivery_street' => 'Nergensstraat', 'delivery_house_number' => '1']);

    $this->get('/koerier/kaart')
        ->assertOk()
        ->assertSee('Niet op de kaart gevonden')
        ->assertSee('Nergensstraat 1')
        ->assertViewHas('mapStops', fn ($stops) => $stops->isEmpty());
});

it('still shows the page when PDOK is down', function () {
    Http::fake(['api.pdok.nl/*' => Http::response('', 503)]);
    mapCourier();
    utrechtPackage();

    $this->get('/koerier/kaart')->assertOk()->assertSee('Niet op de kaart gevonden');
});

it('marks a finished stop as done on the map', function () {
    Http::fake(['api.pdok.nl/*' => Http::response(pdokFound(52.0931, 5.1175))]);
    $courier = mapCourier();
    $package = utrechtPackage();
    $round = DeliveryRound::create(['courier_id' => $courier->id, 'round_date' => today(), 'started_at' => now()]);
    $round->stops()->create(['package_id' => $package->id, 'sequence' => 1, 'completed_at' => now()]);

    $this->get('/koerier/kaart')->assertViewHas('mapStops', fn ($stops) => $stops[0]['done'] === true);
});

it('shows a courier only the stops in their own rayon and day', function () {
    Http::fake(['api.pdok.nl/*' => Http::response(pdokFound(52.0931, 5.1175))]);
    mapCourier();
    utrechtPackage(['recipient_name' => 'Mijn Stop']);
    utrechtPackage(['recipient_name' => 'Ander Rayon', 'province_id' => Province::firstWhere('code', 'ZH')->id]);
    utrechtPackage(['recipient_name' => 'Morgen', 'delivery_date' => today()->addDay()]);

    $this->get('/koerier/kaart')
        ->assertViewHas('mapStops', fn ($stops) => $stops->pluck('name')->all() === ['Mijn Stop']);
});

it('shows no map to someone who is not a courier', function (string $role) {
    $this->actingAs(User::factory()->withRole($role)->create())->withSession(['two_factor_passed' => true]);

    $this->get('/koerier/kaart')->assertForbidden();
})->with([Role::SENDER, Role::RECIPIENT, Role::DC_EMPLOYEE, Role::DC_COORDINATOR]);

it('keeps the map for logged in users and sends a guest to the login page', function () {
    $this->get('/koerier/kaart')->assertRedirect('/inloggen');
});

it('puts the map in the courier menu and links to it from a stop', function () {
    Http::fake(['api.pdok.nl/*' => Http::response(pdokFound(52.0931, 5.1175))]);
    mapCourier();
    utrechtPackage();

    $this->get('/koerier/kaart')->assertSeeInOrder(['Overzicht', 'Bezorglijst', 'Kaart', 'Verkeer', 'Scannen']);

    $stop = DeliveryStop::firstOrFail();

    $this->get(route('courier.stops.show', $stop))
        ->assertSee('Bekijk op de kaart')
        ->assertSee(route('courier.map').'#stop-'.$stop->id, false);
});
