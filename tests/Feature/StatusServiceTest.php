<?php

use App\Exceptions\StatusTransitionNotAllowed;
use App\Models\Package;
use App\Models\Role;
use App\Models\Status;
use App\Models\StorageLocation;
use App\Models\User;
use App\Services\StatusService;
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

function userWithRole(string $role): User
{
    return User::factory()->withRole($role)->create();
}

function packageAt(string $statusCode): Package
{
    return Package::factory()->withStatus($statusCode)->create();
}

it('moves a package to the next status and logs who did it and how', function () {
    $sender = userWithRole(Role::SENDER);
    $package = packageAt('registered_at_sender');

    app(StatusService::class)->set($package, 'sender_packing', $sender, 'manual');

    $log = $package->statusLogs()->with('status')->latest('id')->first();

    expect($package->status->code)->toBe('sender_packing')
        ->and($log->status->code)->toBe('sender_packing')
        ->and($log->user_id)->toBe($sender->id)
        ->and($log->method)->toBe('manual')
        ->and($log->reason)->toBeNull();
});

it('accepts a Status model as well as a code', function () {
    $package = packageAt('registered_at_sender');

    app(StatusService::class)->set($package, Status::withCode('sender_packing'), userWithRole(Role::SENDER), 'manual');

    expect($package->status->code)->toBe('sender_packing');
});

it('refuses a step that is not in the status diagram and changes nothing', function () {
    $package = packageAt('registered_at_sender');

    expect(fn () => app(StatusService::class)->set($package, 'sender_sorting', userWithRole(Role::SENDER), 'manual'))
        ->toThrow(StatusTransitionNotAllowed::class, 'Deze statuswijziging is niet toegestaan.');

    expect($package->refresh()->status->code)->toBe('registered_at_sender')
        ->and($package->statusLogs)->toHaveCount(0);
});

it('refuses a step that belongs to another role', function (string $role, string $from, string $to) {
    $package = packageAt($from);

    expect(fn () => app(StatusService::class)->set($package, $to, userWithRole($role), 'manual'))
        ->toThrow(StatusTransitionNotAllowed::class);
})->with([
    'a sender cannot mark a package as picked up' => [Role::SENDER, 'sender_ready', 'picked_up_at_sender'],
    'a recipient cannot sort at the dc' => [Role::RECIPIENT, 'registered_at_dc', 'sorting_at_dc'],
    'a dc employee cannot deliver' => [Role::DC_EMPLOYEE, 'handed_to_delivery_courier', 'delivered_to_customer'],
]);

it('lets the system make the steps without a role, and nobody else', function () {
    $package = packageAt('delivered_to_customer');
    $service = app(StatusService::class);

    expect(fn () => $service->set($package, 'read_by_billing', userWithRole(Role::DC_EMPLOYEE), 'manual'))
        ->toThrow(StatusTransitionNotAllowed::class);

    $service->set($package, 'read_by_billing', null, 'system');

    expect($package->status->code)->toBe('read_by_billing')
        ->and($package->statusLogs()->latest('id')->first()->user_id)->toBeNull();
});

it('does not let the system do a step that needs a role', function () {
    $package = packageAt('registered_at_sender');

    expect(fn () => app(StatusService::class)->set($package, 'sender_packing', null, 'system'))
        ->toThrow(StatusTransitionNotAllowed::class);
});

it('lets the dc coordinator do what the employee does', function () {
    $package = packageAt('registered_at_dc');

    app(StatusService::class)->set($package, 'sorting_at_dc', userWithRole(Role::DC_COORDINATOR), 'manual');

    expect($package->status->code)->toBe('sorting_at_dc');
});

it('lets the admin do every step', function () {
    $package = packageAt('sender_ready');

    app(StatusService::class)->set($package, 'picked_up_at_sender', userWithRole(Role::ADMIN), 'manual');

    expect($package->status->code)->toBe('picked_up_at_sender');
});

it('lets only the coordinator correct a status, and only with a reason', function () {
    $package = packageAt('ready_at_dc');
    $service = app(StatusService::class);

    // een stap terug mag de medewerker niet
    expect(fn () => $service->set($package, 'sorting_at_dc', userWithRole(Role::DC_EMPLOYEE), 'manual', 'Verkeerd gescand'))
        ->toThrow(StatusTransitionNotAllowed::class);

    // de coördinator moet een reden opgeven
    $coordinator = userWithRole(Role::DC_COORDINATOR);
    expect(fn () => $service->set($package, 'sorting_at_dc', $coordinator, 'manual'))
        ->toThrow(StatusTransitionNotAllowed::class, 'Geef een reden voor de correctie.');

    $service->set($package, 'sorting_at_dc', $coordinator, 'manual', 'Verkeerd gescand');

    expect($package->status->code)->toBe('sorting_at_dc')
        ->and($package->statusLogs()->latest('id')->first()->reason)->toBe('Verkeerd gescand');
});

it('does not allow a correction on the sender or billing steps', function () {
    $package = packageAt('sender_sorting');

    expect(fn () => app(StatusService::class)->set($package, 'sender_packing', userWithRole(Role::DC_COORDINATOR), 'manual', 'Reden'))
        ->toThrow(StatusTransitionNotAllowed::class);
});

it('lists the next statuses a user may set', function () {
    $service = app(StatusService::class);
    $package = packageAt('registered_at_sender');

    expect($service->nextStatuses($package, userWithRole(Role::SENDER))->pluck('code')->all())->toBe(['sender_packing'])
        ->and($service->nextStatuses($package, userWithRole(Role::DC_EMPLOYEE)))->toBeEmpty();

    // het ophalen bij de verzender volgt uit de scan van de koerier (UC-09 1a)
    expect($service->nextStatuses(packageAt('sender_ready'), userWithRole(Role::SENDER)))->toBeEmpty();
});

it('keeps the spot while the package stays in the dc and frees it when it moves on', function () {
    $employee = userWithRole(Role::DC_EMPLOYEE);
    $spot = StorageLocation::firstWhere('label', 'UT-01');
    $package = Package::factory()->withStatus('ready_at_dc')->create([
        'province_id' => $spot->province_id, 'storage_location_id' => $spot->id,
    ]);
    $service = app(StatusService::class);

    $service->set($package, 'handed_to_courier', $employee, 'scan');
    expect($package->storage_location_id)->toBe($spot->id);

    // naar het verzamelpunt van de provincie: de plek in het DC komt vrij voor het volgende pakket
    $service->set($package, 'delivered_to_collection_point', $employee, 'scan');
    expect($package->storage_location_id)->toBeNull()
        ->and($spot->package()->exists())->toBeFalse();
});

it('does not give a package a spot before it reaches the dc', function () {
    $sender = userWithRole(Role::SENDER);
    $package = packageAt('registered_at_sender');

    app(StatusService::class)->set($package, 'sender_packing', $sender, 'manual');

    expect($package->storage_location_id)->toBeNull();
});

it('refuses a second identical step on a stale package instance', function () {
    $sender = userWithRole(Role::SENDER);
    $package = packageAt('registered_at_sender');
    $stale = Package::find($package->id);
    $service = app(StatusService::class);

    $service->set($package, 'sender_packing', $sender, 'manual');

    expect(fn () => $service->set($stale, 'sender_packing', $sender, 'manual'))
        ->toThrow(StatusTransitionNotAllowed::class);
});
