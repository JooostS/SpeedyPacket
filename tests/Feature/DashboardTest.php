<?php

use App\Models\Package;
use App\Models\PackageReturn;
use App\Models\Role;
use App\Models\Status;
use App\Models\StatusLog;
use App\Models\User;
use App\Services\DashboardService;
use Database\Seeders\PriceClassSeeder;
use Database\Seeders\ProvinceSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed([RoleSeeder::class, ProvinceSeeder::class, StatusSeeder::class, PriceClassSeeder::class]));

/**
 * Een pakket dat $registeredHoursAgo uur geleden is aangemeld en $deliveredHoursAgo uur geleden is afgeleverd.
 */
function deliveredPackage(int $registeredHoursAgo, int $deliveredHoursAgo): Package
{
    $package = Package::factory()->withStatus('delivered_to_customer')->create(['created_at' => now()->subHours($registeredHoursAgo)]);

    (new StatusLog)->forceFill([
        'package_id' => $package->id,
        'status_id' => Status::withCode('delivered_to_customer')->id,
        'method' => 'scan',
        'created_at' => now()->subHours($deliveredHoursAgo),
    ])->save();

    return $package;
}

function damagedReturn(Package $package): void
{
    PackageReturn::create([
        'package_id' => $package->id,
        'reported_by_id' => User::factory()->withRole(Role::RECIPIENT)->create()->id,
        'qr_token' => str_repeat('a', 32),
        'reason' => 'damaged',
        'cost_bearer' => 'to_be_determined',
        'return_deadline' => today()->addDays(30),
    ]);
}

// Het dashboard is het onderste deel van het startscherm (UC-42), alleen voor de beheerder en de coördinator
it('shows the performance section on the start page of the admin and the coordinator only', function (string $role, bool $sees) {
    $this->actingAs(User::factory()->withRole($role)->create())->withSession(['two_factor_passed' => true]);
    Package::factory()->create();

    $response = $this->get(route('start'))->assertOk();

    $sees ? $response->assertSee('Prestaties')->assertSee('Pakketten per dag') : $response->assertDontSee('Prestaties');
})->with([
    [Role::ADMIN, true],
    [Role::DC_COORDINATOR, true],
    [Role::DC_EMPLOYEE, false],
    [Role::SENDER, false],
    [Role::COURIER, false],
    [Role::RECIPIENT, false],
]);

it('has no separate dashboard page any more', function () {
    $this->actingAs(User::factory()->withRole(Role::ADMIN)->create())->withSession(['two_factor_passed' => true]);

    $this->get('/beheer/dashboard')->assertNotFound();
});

it('shows an empty state when there is no data in the period', function () {
    $this->actingAs(User::factory()->withRole(Role::ADMIN)->create())->withSession(['two_factor_passed' => true]);

    $this->get(route('start'))->assertOk()->assertSee('Er zijn nog geen gegevens in deze periode');
});

it('counts packages per day including the empty days', function () {
    Package::factory()->count(2)->create(['created_at' => now()]);
    Package::factory()->create(['created_at' => now()->subDays(2)]);
    Package::factory()->create(['created_at' => now()->subDays(10)]); // buiten de periode

    $figures = app(DashboardService::class)->figures(today()->subDays(3), today());

    expect($figures['total'])->toBe(3)
        ->and($figures['perDay']->all())->toBe([
            today()->subDays(3)->toDateString() => 0,
            today()->subDays(2)->toDateString() => 1,
            today()->subDays(1)->toDateString() => 0,
            today()->toDateString() => 2,
        ]);
});

it('averages the time from registering to delivery and counts each package once', function () {
    deliveredPackage(registeredHoursAgo: 30, deliveredHoursAgo: 6); // 24 uur
    $second = deliveredPackage(registeredHoursAgo: 20, deliveredHoursAgo: 4); // 16 uur
    // een nieuwe poging na "niet thuis": alleen de eerste aflevering telt
    (new StatusLog)->forceFill(['package_id' => $second->id, 'status_id' => Status::withCode('delivered_to_customer')->id, 'method' => 'scan', 'created_at' => now()->subHour()])->save();

    $figures = app(DashboardService::class)->figures(today()->subDays(3), today());

    expect($figures['delivered'])->toBe(2)->and($figures['averageDeliveryMinutes'])->toBe(20 * 60);
});

it('calculates breakage as damaged returns compared with deliveries', function () {
    damagedReturn(deliveredPackage(10, 5));
    deliveredPackage(10, 5);
    deliveredPackage(10, 5);
    deliveredPackage(10, 5);

    $figures = app(DashboardService::class)->figures(today()->subDays(1), today());

    expect($figures['damagedReturns'])->toBe(1)->and($figures['breakagePercentage'])->toBe(25.0);
});

it('has no speed or breakage without deliveries', function () {
    Package::factory()->create();

    $figures = app(DashboardService::class)->figures(today()->subDays(1), today());

    expect($figures['averageDeliveryMinutes'])->toBeNull()->and($figures['breakagePercentage'])->toBeNull();
});

it('shows the tiles for a chosen period', function () {
    $this->actingAs(User::factory()->withRole(Role::DC_COORDINATOR)->create())->withSession(['two_factor_passed' => true]);
    damagedReturn(deliveredPackage(30, 6));

    $this->get(route('start', ['from' => today()->subDays(2)->toDateString(), 'to' => today()->toDateString()]))
        ->assertOk()
        ->assertSee('Pakketten aangemeld')
        ->assertSee('24,0 uur')
        ->assertSee('100,0%')
        ->assertSee('Cijfers per dag');
});

it('refuses a period that ends before it starts or lies in the future', function (array $query) {
    $this->actingAs(User::factory()->withRole(Role::ADMIN)->create())->withSession(['two_factor_passed' => true]);

    $this->get(route('start', $query))->assertSessionHasErrors();
})->with([
    'end before start' => [['from' => '2026-11-20', 'to' => '2026-11-10']],
    'in the future' => [['from' => '2026-11-20', 'to' => '2099-01-01']],
]);
