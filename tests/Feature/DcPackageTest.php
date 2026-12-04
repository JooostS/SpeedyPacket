<?php

use App\Models\ChangeLog;
use App\Models\Package;
use App\Models\Province;
use App\Models\Role;
use App\Models\StorageLocation;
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

function dcUser(string $role): User
{
    $user = User::factory()->withRole($role)->create();
    test()->actingAs($user)->withSession(['two_factor_passed' => true]);

    return $user;
}

function spot(string $label): StorageLocation
{
    return StorageLocation::firstWhere('label', $label);
}

/**
 * Een pakket in Utrecht op plek UT-01, status "Klaargezet bij DC", 2,4 kg en 30 x 20 x 15 cm.
 */
function packageInUtrecht(): Package
{
    return Package::factory()->withStatus('ready_at_dc')->create([
        'province_id' => Province::firstWhere('code', 'UT')->id,
        'storage_location_id' => spot('UT-01')->id,
    ]);
}

/**
 * De velden van het bewerkformulier, ongewijzigd of met aanpassingen.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function editData(Package $package, array $overrides = []): array
{
    return [
        'weight_kg' => '2,4',
        'length_cm' => 30,
        'width_cm' => 20,
        'height_cm' => 15,
        'province_id' => $package->province_id,
        'storage_location_id' => $package->storage_location_id,
        'status' => $package->status->code,
        ...$overrides,
    ];
}

it('lets the dc employee and coordinator search all packages by number, spot, province and status', function (string $role) {
    dcUser($role);
    $utrecht = packageInUtrecht();
    $other = Package::factory()->withStatus('sorting_at_dc')->create([
        'province_id' => Province::firstWhere('code', 'GE')->id,
        'storage_location_id' => spot('GE-03')->id,
    ]);

    $this->get('/dc/pakketten')->assertOk()->assertSee($utrecht->package_number)->assertSee($other->package_number);
    $this->get('/dc/pakketten?q='.$utrecht->package_number)->assertSee($utrecht->package_number)->assertDontSee($other->package_number);
    $this->get('/dc/pakketten?q=GE-03')->assertSee($other->package_number)->assertDontSee($utrecht->package_number);
    $this->get('/dc/pakketten?province='.$utrecht->province_id)->assertSee($utrecht->package_number)->assertDontSee($other->package_number);
    $this->get('/dc/pakketten?status='.$other->status_id)->assertSee($other->package_number)->assertDontSee($utrecht->package_number);
    $this->get('/dc/pakketten?q=geen-resultaat')->assertSee('Geen pakketten gevonden.');
})->with([Role::DC_EMPLOYEE, Role::DC_COORDINATOR]);

it('shows the edit link to the coordinator only', function () {
    $package = packageInUtrecht();

    dcUser(Role::DC_EMPLOYEE);
    $this->get('/dc/pakketten')->assertDontSee('Bewerken');

    dcUser(Role::DC_COORDINATOR);
    $this->get('/dc/pakketten')->assertSee('Bewerken');
});

it('shows the details and status history with the method of each change', function () {
    dcUser(Role::DC_EMPLOYEE);
    $package = packageInUtrecht();
    $package->statusLogs()->create(['status_id' => $package->status_id, 'method' => 'scan']);
    $package->statusLogs()->create(['status_id' => $package->status_id, 'method' => 'manual', 'reason' => 'Verkeerd gescand']);

    $this->get("/dc/pakketten/{$package->id}")
        ->assertOk()
        ->assertSee('Alleen raadplegen')
        ->assertSee('UT-01')
        ->assertSee('Utrecht')
        ->assertSee('scan')
        ->assertSee('handmatig')
        ->assertSee('Reden: Verkeerd gescand')
        ->assertDontSee('Bewerken');
});

it('opens the edit form for the coordinator and the admin only', function () {
    $package = packageInUtrecht();

    dcUser(Role::DC_EMPLOYEE);
    $this->get("/dc/pakketten/{$package->id}/bewerken")->assertForbidden();

    foreach ([Role::DC_COORDINATOR, Role::ADMIN] as $role) {
        dcUser($role);
        $this->get("/dc/pakketten/{$package->id}/bewerken")
            ->assertOk()
            ->assertSee('Alleen de ontvanger (of de beheerder) wijzigt datum en adres.');
    }
});

it('does not let the employee, sender or a guest save an edit', function () {
    $package = packageInUtrecht();

    $this->put("/dc/pakketten/{$package->id}", editData($package))->assertRedirect('/inloggen');

    foreach ([Role::DC_EMPLOYEE, Role::SENDER, Role::RECIPIENT] as $role) {
        dcUser($role);
        $this->put("/dc/pakketten/{$package->id}", editData($package, ['weight_kg' => '9']))->assertForbidden();
    }

    expect($package->refresh()->weight_g)->toBe(2400);
});

it('saves new weight and dimensions, recalculates the price and logs the old and new values', function () {
    $coordinator = dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();

    $this->put("/dc/pakketten/{$package->id}", editData($package, ['weight_kg' => '7,5', 'length_cm' => 55]))
        ->assertRedirect("/dc/pakketten/{$package->id}/bewerken")
        ->assertSessionHas('flash', 'Pakket opgeslagen.');

    $package->refresh();

    expect($package->weight_g)->toBe(7500)
        ->and($package->length_cm)->toBe(55)
        ->and($package->priceClass->name)->toBe('Medium')
        ->and($package->price)->toBe('9.95');

    $weight = ChangeLog::firstWhere(['subject_type' => 'package', 'subject_id' => $package->id, 'field' => 'weight_g']);

    expect($weight->old_value)->toBe('2400')
        ->and($weight->new_value)->toBe('7500')
        ->and($weight->user_id)->toBe($coordinator->id)
        ->and(ChangeLog::where('subject_id', $package->id)->pluck('field')->sort()->values()->all())
        ->toBe(['length_cm', 'price', 'price_class_id', 'weight_g']);
});

it('logs nothing when nothing changed', function () {
    dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();

    $this->put("/dc/pakketten/{$package->id}", editData($package))->assertSessionHasNoErrors();

    expect(ChangeLog::count())->toBe(0);
});

it('refuses a package that does not fit the price table', function () {
    dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();

    $this->put("/dc/pakketten/{$package->id}", editData($package, ['weight_kg' => '80']))
        ->assertSessionHasErrors(['weight_kg' => 'Dit pakket is te zwaar of te groot voor onze prijstabel.']);

    expect($package->refresh()->weight_g)->toBe(2400);
});

it('rejects invalid input with the FO messages', function (string $field, mixed $value, string $message) {
    dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();

    $this->put("/dc/pakketten/{$package->id}", editData($package, [$field => $value]))
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'weight zero' => ['weight_kg', '0', 'Gewicht moet groter zijn dan 0 kg.'],
    'length with decimals' => ['length_cm', '2.5', 'Vul de afmetingen in hele centimeters in.'],
    'width missing' => ['width_cm', '', 'Vul de afmetingen in hele centimeters in.'],
    'unknown province' => ['province_id', 9999, 'Kies een provincie.'],
]);

it('only accepts a spot that belongs to the chosen province and is free', function () {
    dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();
    Package::factory()->withStatus('ready_at_dc')->create([
        'province_id' => Province::firstWhere('code', 'UT')->id,
        'storage_location_id' => spot('UT-02')->id,
    ]);

    $this->put("/dc/pakketten/{$package->id}", editData($package, ['storage_location_id' => spot('GE-01')->id]))
        ->assertSessionHasErrors(['storage_location_id' => 'Deze plek hoort bij een andere provincie.']);

    $this->put("/dc/pakketten/{$package->id}", editData($package, ['storage_location_id' => spot('UT-02')->id]))
        ->assertSessionHasErrors(['storage_location_id' => 'Deze plek is al in gebruik.']);

    $this->put("/dc/pakketten/{$package->id}", editData($package, ['storage_location_id' => spot('UT-03')->id]))
        ->assertSessionHasNoErrors();

    expect($package->refresh()->storageLocation->label)->toBe('UT-03');
});

it('moves a package to another rayon and spot', function () {
    dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();
    $gelderland = Province::firstWhere('code', 'GE');

    $this->put("/dc/pakketten/{$package->id}", editData($package, ['province_id' => $gelderland->id, 'storage_location_id' => spot('GE-04')->id]))
        ->assertSessionHasNoErrors();

    $package->refresh();

    expect($package->province->code)->toBe('GE')
        ->and($package->storageLocation->label)->toBe('GE-04')
        ->and(ChangeLog::where('subject_id', $package->id)->pluck('field')->all())->toContain('province_id', 'storage_location_id');
});

it('can take a package off its spot', function () {
    dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();

    $this->put("/dc/pakketten/{$package->id}", editData($package, ['storage_location_id' => '']))->assertSessionHasNoErrors();

    expect($package->refresh()->storage_location_id)->toBeNull();
});

it('does not change the delivery date or address, even when they are posted', function () {
    dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();
    $date = $package->delivery_date->toDateString();
    $street = $package->delivery_street;

    $this->put("/dc/pakketten/{$package->id}", editData($package, [
        'delivery_date' => '2030-01-01', 'delivery_street' => 'Hackstraat', 'delivery_postcode' => '9999ZZ', 'delivery_city' => 'Nergens',
    ]))->assertSessionHasNoErrors();

    $package->refresh();

    expect($package->delivery_date->toDateString())->toBe($date)
        ->and($package->delivery_street)->toBe($street)
        ->and($package->delivery_postcode)->not->toBe('9999ZZ')
        ->and($package->delivery_city)->not->toBe('Nergens');
});

it('corrects a status only with a reason and logs it', function () {
    $coordinator = dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();

    $this->put("/dc/pakketten/{$package->id}", editData($package, ['status' => 'sorting_at_dc']))
        ->assertSessionHasErrors(['status' => 'Geef een reden voor de correctie.']);

    expect($package->refresh()->status->code)->toBe('ready_at_dc');

    $this->put("/dc/pakketten/{$package->id}", editData($package, ['status' => 'sorting_at_dc', 'reason' => 'Verkeerd gescand']))
        ->assertSessionHasNoErrors();

    $log = $package->refresh()->statusLogs()->latest('id')->first();

    expect($package->status->code)->toBe('sorting_at_dc')
        ->and($log->reason)->toBe('Verkeerd gescand')
        ->and($log->method)->toBe('manual')
        ->and($log->user_id)->toBe($coordinator->id);
});

it('saves nothing at all when the status change is refused', function () {
    dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();

    // terug naar "Besteld" kan niet (UC-20 2a), ook de andere wijzigingen worden dan niet bewaard
    $this->put("/dc/pakketten/{$package->id}", editData($package, ['status' => 'ordered', 'reason' => 'Test', 'weight_kg' => '7,5']))
        ->assertSessionHasErrors(['status' => 'Deze statuswijziging is niet toegestaan.']);

    expect($package->refresh()->weight_g)->toBe(2400)
        ->and($package->status->code)->toBe('ready_at_dc')
        ->and(ChangeLog::count())->toBe(0);
});

it('offers the coordinator the steps and corrections in the status list', function () {
    dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();

    $this->get("/dc/pakketten/{$package->id}/bewerken")
        ->assertSee('<option value="handed_to_courier"', false)
        ->assertSee('<option value="sorting_at_dc"', false)
        ->assertDontSee('<option value="ordered"', false);
});

it('marks spots that hold another package as taken in the edit form', function () {
    dcUser(Role::DC_COORDINATOR);
    $package = packageInUtrecht();
    Package::factory()->withStatus('ready_at_dc')->create([
        'province_id' => Province::firstWhere('code', 'UT')->id,
        'storage_location_id' => spot('UT-02')->id,
    ]);

    $this->get("/dc/pakketten/{$package->id}/bewerken")->assertSee('UT-02 (bezet)');
});

it('shows the admin a Pakketten link and a way to change date and address (TC-05.4)', function () {
    $admin = User::factory()->withRole(Role::ADMIN)->create();
    $package = Package::factory()->withStatus('registered_at_dc')->create();

    $this->actingAs($admin)->withSession(['two_factor_passed' => true]);

    $this->get('/start')->assertSee(route('dc.packages.index'));
    $this->get(route('dc.packages.edit', $package))->assertOk()->assertSee(route('my-packages.edit', $package));
    $this->get(route('my-packages.edit', $package))->assertOk();
});

it('filters packages on storage spot', function () {
    $inSpot = Package::factory()->withStatus('ready_at_dc')->create(['storage_location_id' => spot('UT-02')->id]);
    $elsewhere = Package::factory()->withStatus('ready_at_dc')->create(['storage_location_id' => spot('UT-03')->id]);

    $this->actingAs(User::factory()->withRole(Role::ADMIN)->create())->withSession(['two_factor_passed' => true]);

    $this->get(route('dc.packages.index', ['location' => spot('UT-02')->id]))
        ->assertSee($inSpot->package_number)->assertDontSee($elsewhere->package_number);
});
