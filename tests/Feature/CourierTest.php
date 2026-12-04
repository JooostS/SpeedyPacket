<?php

use App\Models\DeliveryRound;
use App\Models\DeliveryStop;
use App\Models\Package;
use App\Models\Province;
use App\Models\Role;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\PostcodeRangeSeeder;
use Database\Seeders\PriceClassSeeder;
use Database\Seeders\ProvinceSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StatusSeeder;
use Database\Seeders\StatusTransitionSeeder;
use Database\Seeders\StorageLocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed([
    RoleSeeder::class, ProvinceSeeder::class, PostcodeRangeSeeder::class, StorageLocationSeeder::class,
    PriceClassSeeder::class, StatusSeeder::class, StatusTransitionSeeder::class,
]));

/**
 * Log een koerier in voor een rayon (standaard Utrecht) die de 2FA doorlopen heeft.
 */
function signInAsCourier(string $provinceCode = 'UT'): User
{
    $courier = User::factory()->withRole(Role::COURIER)->create([
        'province_id' => Province::firstWhere('code', $provinceCode)->id,
    ]);
    test()->actingAs($courier)->withSession(['two_factor_passed' => true]);

    return $courier;
}

/**
 * Een pakket in Utrecht dat vandaag bezorgd wordt en bij de koerier in bezorging is.
 *
 * @param  array<string, mixed>  $attributes
 */
function packageInDelivery(array $attributes = []): Package
{
    return Package::factory()->withStatus('handed_to_delivery_courier')->create([
        'province_id' => Province::firstWhere('code', 'UT')->id,
        'delivery_date' => today()->toDateString(),
        ...$attributes,
    ]);
}

it('shows the packages of today in the rayon of the courier as a numbered list', function () {
    $courier = signInAsCourier();
    packageInDelivery(['delivery_street' => 'Dorpsstraat', 'delivery_house_number' => '4', 'delivery_postcode' => '2801AB', 'delivery_city' => 'Gouda', 'recipient_name' => 'M. Bakker']);
    packageInDelivery(['delivery_street' => 'Kerklaan', 'delivery_house_number' => '9']);

    // deze horen niet in de lijst: ander rayon, andere dag, nog niet meegegeven
    packageInDelivery(['delivery_street' => 'Havenweg', 'province_id' => Province::firstWhere('code', 'ZH')->id]);
    packageInDelivery(['delivery_street' => 'Morgenstraat', 'delivery_date' => today()->addDay()->toDateString()]);
    Package::factory()->withStatus('ready_for_courier')->create([
        'delivery_street' => 'Wachtstraat', 'province_id' => $courier->province_id, 'delivery_date' => today()->toDateString(),
    ]);

    $this->get('/koerier')
        ->assertOk()
        ->assertSeeInOrder(['Dorpsstraat 4', '2801 AB Gouda', 'M. Bakker', 'Kerklaan 9'])
        ->assertDontSee('Havenweg')
        ->assertDontSee('Morgenstraat')
        ->assertDontSee('Wachtstraat')
        ->assertSee('Volgorde aanpassen');

    $round = DeliveryRound::firstWhere('courier_id', $courier->id);

    expect($round->isActive())->toBeTrue()
        ->and($round->stops->pluck('sequence')->all())->toBe([1, 2]);
});

it('says there are no deliveries when nothing is ready', function () {
    signInAsCourier();

    $this->get('/koerier')->assertOk()->assertSee('Geen bezorgingen vandaag')->assertDontSee('Volgorde aanpassen');
});

it('puts packages that arrive later at the end and keeps the existing order', function () {
    signInAsCourier();
    $first = packageInDelivery();
    $second = packageInDelivery();

    $this->get('/koerier');
    $late = packageInDelivery();
    $this->get('/koerier');

    expect(DeliveryStop::orderBy('sequence')->pluck('package_id')->all())->toBe([$first->id, $second->id, $late->id])
        ->and(DeliveryRound::count())->toBe(1);
});

it('shows the address, receiver and package details of a stop', function () {
    signInAsCourier();
    packageInDelivery([
        'delivery_street' => 'Dorpsstraat', 'delivery_house_number' => '4', 'delivery_postcode' => '2801AB',
        'delivery_city' => 'Gouda', 'recipient_name' => 'M. Bakker', 'recipient_phone' => '0611223344',
        'weight_g' => 2400, 'length_cm' => 30, 'width_cm' => 20, 'height_cm' => 15,
    ]);
    packageInDelivery();
    $this->get('/koerier');
    $stop = DeliveryStop::orderBy('sequence')->first();

    $this->get(route('courier.stops.show', $stop))
        ->assertOk()
        ->assertSee('Stop 1 van 2')
        ->assertSee('Dorpsstraat 4')
        ->assertSee('2801 AB Gouda')
        ->assertSee('M. Bakker')
        ->assertSee('tel:0611223344', false)
        ->assertSee($stop->package->package_number)
        ->assertSee('2,4 kg')
        ->assertSee('30×20×15 cm')
        ->assertSee(today()->format('d-m-Y'))
        ->assertSee('Scan bij aflevering')
        ->assertSee('Niet thuis');
});

it('gives a 404 for a stop of another courier', function () {
    signInAsCourier();
    packageInDelivery();
    $this->get('/koerier');
    $stop = DeliveryStop::first();

    signInAsCourier();

    $this->get(route('courier.stops.show', $stop))->assertNotFound();
    $this->get(route('courier.deliver', $stop))->assertNotFound();
    $this->post(route('courier.deliver.store', $stop), ['code' => $stop->package->package_number])->assertNotFound();
    $this->post(route('courier.not-home.store', $stop), ['code' => $stop->package->package_number, 'choice' => 'back'])->assertNotFound();

    expect($stop->package->refresh()->status->code)->toBe('handed_to_delivery_courier');
});

it('saves the order the courier chose', function () {
    signInAsCourier();
    packageInDelivery(['delivery_street' => 'Eerstestraat']);
    packageInDelivery(['delivery_street' => 'Tweedestraat']);
    packageInDelivery(['delivery_street' => 'Derdestraat']);
    $this->get('/koerier');
    [$a, $b, $c] = DeliveryStop::orderBy('sequence')->pluck('id')->all();

    $this->get('/koerier/volgorde')->assertOk()->assertSeeInOrder(['Eerstestraat', 'Tweedestraat', 'Derdestraat']);

    $this->put('/koerier/volgorde', ['stops' => [$c, $a, $b]])->assertRedirect('/koerier');

    $this->get('/koerier')->assertSeeInOrder(['Derdestraat', 'Eerstestraat', 'Tweedestraat']);
    expect(DeliveryStop::orderBy('sequence')->pluck('id')->all())->toBe([$c, $a, $b]);
});

it('refuses an order that does not match the open stops and changes nothing', function (Closure $stops) {
    signInAsCourier();
    packageInDelivery();
    packageInDelivery();
    $this->get('/koerier');
    $ids = DeliveryStop::orderBy('sequence')->pluck('id')->all();

    $this->put('/koerier/volgorde', ['stops' => $stops($ids)])->assertSessionHasErrors();

    expect(DeliveryStop::orderBy('sequence')->pluck('id')->all())->toBe($ids);
})->with([
    'a stop is missing' => [fn (array $ids) => [$ids[1]]],
    'an unknown stop' => [fn (array $ids) => [...$ids, 9999]],
    'the same stop twice' => [fn (array $ids) => [$ids[0], $ids[0]]],
    'not a number' => [fn (array $ids) => ['x', 'y']],
    'nothing' => [fn (array $ids) => []],
]);

it('does not let a courier order the stops of another courier', function () {
    signInAsCourier();
    packageInDelivery();
    $this->get('/koerier');
    $stop = DeliveryStop::first();

    signInAsCourier();
    packageInDelivery();
    $this->get('/koerier');

    $this->put('/koerier/volgorde', ['stops' => [$stop->id]])->assertSessionHasErrors('stops');
    expect($stop->refresh()->sequence)->toBe(1);
});

it('delivers a package when the courier scans the right code and shows the next stop', function () {
    $courier = signInAsCourier();
    $first = packageInDelivery();
    $second = packageInDelivery();
    $this->get('/koerier');
    $stop = DeliveryStop::where('package_id', $first->id)->first();

    $this->post(route('courier.deliver.store', $stop), ['code' => $first->package_number])
        ->assertRedirect(route('courier.stops.show', DeliveryStop::where('package_id', $second->id)->first()))
        ->assertSessionHas('flash', "{$first->package_number}: Afgeleverd bij klant.");

    $log = $first->refresh()->statusLogs()->latest('id')->first();

    expect($first->status->code)->toBe('delivered_to_customer')
        ->and($log->method)->toBe('scan')
        ->and($log->user_id)->toBe($courier->id)
        ->and($stop->refresh()->isCompleted())->toBeTrue();
});

it('accepts the qr token and goes back to the list after the last stop', function () {
    signInAsCourier();
    $package = packageInDelivery();
    $this->get('/koerier');
    $stop = DeliveryStop::first();

    $this->post(route('courier.deliver.store', $stop), ['code' => $package->qr_token])->assertRedirect('/koerier');

    expect($package->refresh()->status->code)->toBe('delivered_to_customer');
});

it('puts a finished stop at the bottom of the list', function () {
    signInAsCourier();
    $first = packageInDelivery(['delivery_street' => 'Eerstestraat']);
    packageInDelivery(['delivery_street' => 'Tweedestraat']);
    $this->get('/koerier');

    $this->post(route('courier.deliver.store', DeliveryStop::where('package_id', $first->id)->first()), ['code' => $first->package_number]);

    $this->get('/koerier')
        ->assertSeeInOrder(['Tweedestraat', 'Eerstestraat', 'Afgeleverd bij klant'])
        ->assertSee('✓');
});

it('warns about a wrong qr code and changes nothing', function (string $code, string $message) {
    signInAsCourier();
    $package = packageInDelivery();
    $other = packageInDelivery();
    $this->get('/koerier');
    $stop = DeliveryStop::where('package_id', $package->id)->first();

    $this->post(route('courier.deliver.store', $stop), ['code' => $code === 'OTHER' ? $other->package_number : $code])
        ->assertSessionHasErrors(['code' => $message]);

    expect($package->refresh()->status->code)->toBe('handed_to_delivery_courier')
        ->and($package->statusLogs)->toHaveCount(0)
        ->and($stop->refresh()->isCompleted())->toBeFalse();
})->with([
    'another package' => ['OTHER', 'Verkeerde QR-code: dit pakket hoort niet bij dit adres. Er is niets gewijzigd.'],
    'unknown number' => ['SP-999999', 'Verkeerde QR-code: dit pakket hoort niet bij dit adres. Er is niets gewijzigd.'],
    'wrong format' => ['DROP TABLE packages', 'Onbekend pakket.'],
    'empty' => ['', 'Onbekend pakket.'],
]);

it('does not deliver a stop twice', function () {
    signInAsCourier();
    $package = packageInDelivery();
    $this->get('/koerier');
    $stop = DeliveryStop::first();

    $this->post(route('courier.deliver.store', $stop), ['code' => $package->package_number]);
    $this->post(route('courier.deliver.store', $stop), ['code' => $package->package_number])
        ->assertSessionHasErrors(['code' => 'Deze stop is al afgerond.']);

    expect($package->statusLogs()->count())->toBe(1);
});

it('refuses the delivery when the package is no longer with the courier', function () {
    signInAsCourier();
    $package = packageInDelivery();
    $this->get('/koerier');
    $stop = DeliveryStop::first();
    // bijvoorbeeld gecorrigeerd door de coördinator terwijl de koerier onderweg was
    $package->update(['status_id' => Status::withCode('ready_for_courier')->id]);

    $this->post(route('courier.deliver.store', $stop), ['code' => $package->package_number])
        ->assertSessionHasErrors(['code' => 'Deze statuswijziging is niet toegestaan.']);

    expect($stop->refresh()->isCompleted())->toBeFalse();
});

it('records that the neighbours took the package or that it goes back to the collection point', function (string $choice, string $statusCode) {
    signInAsCourier();
    $package = packageInDelivery();
    $this->get('/koerier');
    $stop = DeliveryStop::first();

    $this->get(route('courier.not-home', $stop))
        ->assertOk()
        ->assertSee('Afgeleverd bij de buren')
        ->assertSee('Terug naar verzamelpunt');

    $this->post(route('courier.not-home.store', $stop), ['code' => $package->package_number, 'choice' => $choice])
        ->assertRedirect('/koerier');

    expect($package->refresh()->status->code)->toBe($statusCode)
        ->and($stop->refresh()->isCompleted())->toBeTrue();
})->with([
    'neighbours' => ['neighbours', 'delivered_to_neighbours'],
    'back to the collection point' => ['back', 'not_home_back_to_collection_point'],
]);

it('needs the right qr code and a valid choice for not at home', function () {
    signInAsCourier();
    $package = packageInDelivery();
    $other = packageInDelivery();
    $this->get('/koerier');
    $stop = DeliveryStop::where('package_id', $package->id)->first();

    $this->post(route('courier.not-home.store', $stop), ['code' => $other->package_number, 'choice' => 'back'])
        ->assertSessionHasErrors('code');
    $this->post(route('courier.not-home.store', $stop), ['code' => $package->package_number, 'choice' => 'delivered_to_customer'])
        ->assertSessionHasErrors('choice');
    $this->post(route('courier.not-home.store', $stop), ['code' => $package->package_number])
        ->assertSessionHasErrors('choice');

    expect($package->refresh()->status->code)->toBe('handed_to_delivery_courier');
});

it('keeps only the last position and only while the round runs', function () {
    signInAsCourier();
    packageInDelivery();
    $this->get('/koerier')->assertSee('data-share-location', false);
    $round = DeliveryRound::first();

    $this->postJson('/koerier/locatie', ['latitude' => 52.09, 'longitude' => 5.12])->assertNoContent();
    $this->postJson('/koerier/locatie', ['latitude' => 52.1, 'longitude' => 5.13])->assertNoContent();

    expect((float) $round->refresh()->last_latitude)->toBe(52.1)
        ->and((float) $round->last_longitude)->toBe(5.13)
        ->and($round->location_at)->not->toBeNull();

    $this->post('/koerier/afronden')->assertRedirect('/koerier');

    $round->refresh();
    expect($round->isActive())->toBeFalse()
        ->and($round->last_latitude)->toBeNull()
        ->and($round->last_longitude)->toBeNull()
        ->and($round->location_at)->toBeNull();

    // na het afronden wordt een positie genegeerd
    $this->postJson('/koerier/locatie', ['latitude' => 52.2, 'longitude' => 5.2])->assertNoContent();
    expect($round->refresh()->last_latitude)->toBeNull();

    $this->get('/koerier')
        ->assertSee('De ronde van vandaag is afgerond.')
        ->assertDontSee('data-share-location', false)
        ->assertDontSee('Ronde afronden');
});

it('refuses a position that is not a coordinate', function (array $data) {
    signInAsCourier();
    packageInDelivery();
    $this->get('/koerier');

    $this->postJson('/koerier/locatie', $data)->assertUnprocessable();

    expect(DeliveryRound::first()->last_latitude)->toBeNull();
})->with([
    'latitude too high' => [['latitude' => 91, 'longitude' => 5]],
    'longitude too low' => [['latitude' => 52, 'longitude' => -181]],
    'text' => [['latitude' => 'hier', 'longitude' => 'daar']],
    'missing' => [[]],
]);

it('has no position to save before the round exists', function () {
    signInAsCourier();

    $this->postJson('/koerier/locatie', ['latitude' => 52, 'longitude' => 5])->assertNotFound();
});

it('does not add packages to a finished round', function () {
    signInAsCourier();
    packageInDelivery();
    $this->get('/koerier');
    $this->post('/koerier/afronden');

    packageInDelivery();
    $this->get('/koerier');

    expect(DeliveryStop::count())->toBe(1);
});

it('keeps the courier screens closed for guests, users without 2FA and other roles', function (string $method, string $url) {
    $this->{$method}($url)->assertRedirect('/inloggen');

    $this->actingAs(User::factory()->withRole(Role::COURIER)->create())->{$method}($url)->assertRedirect('/2fa');

    foreach ([Role::SENDER, Role::RECIPIENT, Role::DC_EMPLOYEE, Role::DC_COORDINATOR] as $role) {
        $this->actingAs(User::factory()->withRole($role)->create())
            ->withSession(['two_factor_passed' => true])
            ->{$method}($url)
            ->assertForbidden();
    }
})->with([
    'list' => ['get', '/koerier'],
    'order' => ['get', '/koerier/volgorde'],
    'save order' => ['put', '/koerier/volgorde'],
    'location' => ['post', '/koerier/locatie'],
    'finish' => ['post', '/koerier/afronden'],
    'resume' => ['post', '/koerier/hervatten'],
]);

it('shows the courier a menu in the header without emojis and no tab bar', function () {
    signInAsCourier();

    foreach (['/koerier', '/start', '/koerier/verkeer', '/scan'] as $page) {
        $this->get($page)
            ->assertOk()
            ->assertSeeInOrder(['Overzicht', 'Bezorglijst', 'Verkeer', 'Scannen'])
            ->assertDontSee('Koeriersmenu')
            ->assertDontSee('📷')->assertDontSee('🚧');
    }
});

it('does not show the courier menu to other roles', function () {
    $this->actingAs(User::factory()->withRole(Role::DC_EMPLOYEE)->create())->withSession(['two_factor_passed' => true])
        ->get('/scan')->assertDontSee('Bezorglijst')->assertDontSee('Verkeer');
});

it('lets the courier pick up a package at the sender by scanning', function () {
    $courier = signInAsCourier();
    $package = Package::factory()->withStatus('sender_ready')->create();

    $this->post('/scan', ['code' => $package->qr_token, 'status' => 'picked_up_at_sender'])->assertRedirect('/scan');

    $log = $package->refresh()->statusLogs()->latest('id')->first();

    expect($package->status->code)->toBe('picked_up_at_sender')
        ->and($log->method)->toBe('scan')
        ->and($log->user_id)->toBe($courier->id);

    $this->get('/scan')
        ->assertSee('Opgehaald bij verzender')
        ->assertDontSee('Rayon:');
});

it('warns the courier when the package is not ready for pickup', function () {
    signInAsCourier();
    $package = Package::factory()->withStatus('sender_sorting')->create();

    $this->post('/scan', ['code' => $package->package_number])->assertSessionHasErrors('code');

    expect($package->refresh()->status->code)->toBe('sender_sorting');
});

it('sends the courier to the delivery list when a package in delivery is scanned at the scan screen', function () {
    signInAsCourier();
    $package = packageInDelivery();

    $this->post('/scan', ['code' => $package->package_number])
        ->assertSessionHasErrors(['code' => 'Dit pakket scant u bij het adres in uw bezorglijst. Er is niets gewijzigd.']);

    expect($package->refresh()->status->code)->toBe('handed_to_delivery_courier');
});

it('keeps the dc screens closed for the courier', function (string $url) {
    signInAsCourier();

    $this->get($url)->assertForbidden();
})->with(['/dc/pakketten']);

it('resumes a finished round and picks up new packages again', function () {
    signInAsCourier();
    packageInDelivery();
    $this->get('/koerier');
    $this->post('/koerier/afronden');
    packageInDelivery();

    $this->get('/koerier')->assertSee('Ronde hervatten');
    expect(DeliveryStop::count())->toBe(1);

    $this->post('/koerier/hervatten')->assertRedirect('/koerier');
    $this->get('/koerier');

    expect(DeliveryRound::first()->isActive())->toBeTrue()
        ->and(DeliveryStop::count())->toBe(2);
});

it('keeps a package whose delivery date has passed on the list of the courier (TC-06.1)', function () {
    $courier = signInAsCourier();
    packageInDelivery(['delivery_street' => 'Gisterenstraat', 'delivery_date' => today()->subDay()->toDateString()]);

    $this->get('/koerier')->assertOk()->assertSee('Gisterenstraat');
    expect(DeliveryRound::first()->stops)->toHaveCount(1);
});
