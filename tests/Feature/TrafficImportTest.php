<?php

use App\Models\Province;
use App\Models\Role;
use App\Models\TrafficReport;
use App\Models\User;
use App\Services\Traffic\NdwSource;
use App\Services\TrafficImportService;
use Database\Seeders\ProvinceSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed([RoleSeeder::class, ProvinceSeeder::class]));

/**
 * Een klein DATEX II-bestand zoals NDW het geeft, gzip. Elk record is ['id', 'type', 'binnenste xml', 'begin', 'einde'].
 *
 * @param  list<array{string, string, string, string, string|null}>  $records
 */
function ndwFeed(array $records): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8"?><mc:messageContainer xmlns:mc="http://datex2.eu/schema/3/messageContainer" '
        .'xmlns:sit="http://datex2.eu/schema/3/situation" xmlns:com="http://datex2.eu/schema/3/common" '
        .'xmlns:loc="http://datex2.eu/schema/3/locationReferencing" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        .'<mc:payload xsi:type="sit:SituationPublication"><sit:situation id="S">';

    foreach ($records as [$id, $type, $inner, $from, $until]) {
        $xml .= "<sit:situationRecord xsi:type=\"sit:{$type}\" id=\"{$id}\">"
            .'<sit:validity><com:validityTimeSpecification>'
            ."<com:overallStartTime>{$from}</com:overallStartTime>"
            .($until ? "<com:overallEndTime>{$until}</com:overallEndTime>" : '')
            ."</com:validityTimeSpecification></sit:validity>{$inner}</sit:situationRecord>";
    }

    return gzencode($xml.'</sit:situation></mc:payload></mc:messageContainer>');
}

function ndwPoint(float $latitude, float $longitude): string
{
    return "<sit:locationReference><loc:pointByCoordinates><loc:pointCoordinates><loc:latitude>{$latitude}</loc:latitude><loc:longitude>{$longitude}</loc:longitude></loc:pointCoordinates></loc:pointByCoordinates></sit:locationReference>";
}

function closure(string $kind): string
{
    return "<sit:roadOrCarriagewayOrLaneManagementType>{$kind}</sit:roadOrCarriagewayOrLaneManagementType>";
}

/**
 * Een feed met één melding van elke soort: wat we tonen en wat we weglaten.
 */
function mixedFeed(): string
{
    $past = now()->subHour()->toIso8601ZuluString();
    $inAnHour = now()->addHour()->toIso8601ZuluString();
    $inAMonth = now()->addMonth()->toIso8601ZuluString();

    return ndwFeed([
        ['accident', 'Accident', ndwPoint(52.0907, 5.1214), $past, null], // Utrecht
        ['jam', 'AbnormalTraffic', '<sit:impact><sit:delays><sit:delayTimeValue>190.0</sit:delayTimeValue></sit:delays></sit:impact>'
            .'<sit:locationReference><loc:posList>51.9225 4.4792 51.9230 4.4800</loc:posList></sit:locationReference>', $past, null], // Rotterdam
        ['short-closure', 'RoadOrCarriagewayOrLaneManagement', closure('laneClosures').ndwPoint(52.3676, 4.9041), $past, $inAnHour], // Amsterdam
        ['long-closure', 'RoadOrCarriagewayOrLaneManagement', closure('carriagewayClosures').ndwPoint(52.0907, 5.1214), $past, $inAMonth],
        ['long-road-closed', 'RoadOrCarriagewayOrLaneManagement', closure('roadClosed').ndwPoint(52.0907, 5.1214), $past, $inAMonth],
        ['expired', 'Accident', ndwPoint(52.0907, 5.1214), now()->subDay()->toIso8601ZuluString(), $past],
        ['future', 'Accident', ndwPoint(52.0907, 5.1214), $inAnHour, null],
        ['speed', 'SpeedManagement', ndwPoint(52.0907, 5.1214), $past, null],
        ['sea', 'Accident', ndwPoint(53.5, 3.0), $past, null],
    ]);
}

it('imports the reports a courier cares about with the right type, province and description', function () {
    Http::fake(['*' => Http::response(mixedFeed())]);

    expect(app(TrafficImportService::class)->import(new NdwSource))->toBe(5);

    $byId = TrafficReport::with('province')->get()->keyBy('external_id');

    expect($byId->keys()->sort()->values()->all())->toBe(['accident', 'jam', 'long-road-closed', 'sea', 'short-closure'])
        ->and($byId['accident']->province->code)->toBe('UT')
        ->and($byId['accident']->type)->toBe('accident')
        ->and($byId['jam']->province->code)->toBe('ZH')
        ->and($byId['jam']->description)->toBe('File, ca. 3 min vertraging')
        ->and($byId['short-closure']->province->code)->toBe('NH')
        ->and($byId['short-closure']->description)->toBe('Rijstrook afgesloten')
        ->and($byId['sea']->province_id)->toBeNull();
});

it('does not duplicate reports on a second import and removes the ones the source no longer gives', function () {
    Http::fake(['*' => Http::sequence()->push(mixedFeed())->push(mixedFeed())->push(ndwFeed([
        ['accident', 'Accident', ndwPoint(52.0907, 5.1214), now()->subHour()->toIso8601ZuluString(), null],
    ]))]);

    $import = app(TrafficImportService::class);

    $import->import(new NdwSource);
    $import->import(new NdwSource);
    expect(TrafficReport::count())->toBe(5);

    $this->travel(5)->minutes();
    $import->import(new NdwSource);
    expect(TrafficReport::pluck('external_id')->all())->toBe(['accident']);
});

it('keeps the old reports when the source is down or gives a broken file', function (string $kind) {
    Sleep::fake();

    $sequence = Http::sequence()->push(mixedFeed());

    match ($kind) {
        'down' => $sequence->whenEmpty(Http::response('', 503)),
        'broken' => $sequence->push('geen xml'),
        'empty' => $sequence->push(ndwFeed([])),
    };

    Http::fake(['*' => $sequence]);

    app(TrafficImportService::class)->import(new NdwSource);

    $this->artisan('traffic:import')->assertFailed();

    expect(TrafficReport::count())->toBe(5);
})->with(['down', 'broken', 'empty']);

it('finds the province of a point', function (?float $latitude, ?float $longitude, ?string $code) {
    expect(app(TrafficImportService::class)->provinceCode($latitude, $longitude))->toBe($code);
})->with([
    'Groningen' => [53.2194, 6.5665, 'GR'],
    'Maastricht' => [50.8514, 5.6910, 'LI'],
    'Middelburg' => [51.4988, 3.6109, 'ZE'],
    'Lelystad' => [52.5185, 5.4714, 'FL'],
    'North Sea' => [53.5, 3.0, null],
    'no coordinates' => [null, null, null],
]);

it('shows a courier only the active reports in his own province', function () {
    $courier = User::factory()->withRole(Role::COURIER)->create(['province_id' => Province::firstWhere('code', 'UT')->id]);
    $report = fn (string $province, string $description, array $attributes = []) => TrafficReport::create([
        'province_id' => Province::firstWhere('code', $province)->id,
        'source' => 'ndw',
        'external_id' => $description,
        'type' => 'accident',
        'description' => $description,
        ...$attributes,
    ]);

    $report('UT', 'Ongeval A2', ['valid_from' => now()->subHour()]);
    $report('ZH', 'Ongeval A13', ['valid_from' => now()->subHour()]);
    $report('UT', 'Verlopen file', ['type' => 'jam', 'valid_until' => now()->subMinute()]);
    $report('UT', 'Oude afsluiting', ['type' => 'closure', 'valid_from' => now()->subDays(8)]);

    // de pagina Verkeer en de bezorglijst tonen dezelfde meldingen en verversen zichzelf
    foreach (['traffic', 'courier.index'] as $page) {
        $this->actingAs($courier)->withSession(['two_factor_passed' => true])
            ->get(route($page))
            ->assertOk()
            ->assertSee('Ongeval A2')
            ->assertDontSee('Ongeval A13')
            ->assertDontSee('Verlopen file')
            ->assertDontSee('Oude afsluiting')
            ->assertSee('<meta http-equiv="refresh" content="60">', false);
    }
});

it('keeps the traffic screen for couriers only', function () {
    $sender = User::factory()->withRole(Role::SENDER)->create();

    $this->actingAs($sender)->withSession(['two_factor_passed' => true])->get(route('traffic'))->assertForbidden();
});

it('sends a guest to the login page from the traffic screen', function () {
    $this->get(route('traffic'))->assertRedirect(route('login'));
});

it('runs the import every five minutes', function () {
    // schedule:list laadt routes/console.php, waar de planning staat
    $this->artisan('schedule:list')->assertSuccessful();

    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'traffic:import'));

    expect($event->expression)->toBe('*/5 * * * *')->and($event->withoutOverlapping)->toBeTrue();
});
