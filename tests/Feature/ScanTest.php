<?php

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

/**
 * Log een DC-gebruiker in die de 2FA doorlopen heeft.
 */
function signInAsDc(string $role = Role::DC_EMPLOYEE): User
{
    $user = User::factory()->withRole($role)->create();
    test()->actingAs($user)->withSession(['two_factor_passed' => true]);

    return $user;
}

/**
 * Een pakket voor Utrecht op de opgegeven status.
 *
 * @param  array<string, mixed>  $attributes
 */
function utrechtPackageAt(string $statusCode, array $attributes = []): Package
{
    return Package::factory()->withStatus($statusCode)->create([
        'province_id' => Province::firstWhere('code', 'UT')->id,
        ...$attributes,
    ]);
}

it('scans a package that arrives at the dc, logs it as a scan and assigns rayon and spot', function () {
    $employee = signInAsDc();
    $package = utrechtPackageAt('picked_up_at_sender');

    $this->post('/scan', ['code' => $package->qr_token, 'status' => 'delivered_to_dc'])->assertRedirect('/scan');

    $package->refresh();
    $log = $package->statusLogs()->latest('id')->first();

    expect($package->status->code)->toBe('delivered_to_dc')
        ->and($package->storageLocation->label)->toBe('UT-01')
        ->and($log->method)->toBe('scan')
        ->and($log->user_id)->toBe($employee->id);

    $this->get('/scan')
        ->assertSee("{$package->package_number}</span> herkend", false)
        ->assertSee('Opgehaald bij verzender → Bezorgd bij DC')
        ->assertSee('Utrecht')
        ->assertSee('UT-01');
});

it('finds a package by its qr token and by a lowercase package number', function () {
    signInAsDc();
    $byToken = utrechtPackageAt('picked_up_at_sender');
    $byNumber = utrechtPackageAt('picked_up_at_sender');

    $this->post('/scan', ['code' => $byToken->qr_token, 'status' => 'delivered_to_dc'])->assertSessionHasNoErrors();
    $this->post('/scan', ['code' => strtolower($byNumber->package_number), 'status' => 'delivered_to_dc'])->assertSessionHasNoErrors();

    expect($byToken->refresh()->status->code)->toBe('delivered_to_dc')
        ->and($byNumber->refresh()->status->code)->toBe('delivered_to_dc');
});

it('moves a package on one step per scan', function () {
    signInAsDc();
    $package = utrechtPackageAt('delivered_to_dc');

    foreach (['registered_at_dc', 'sorting_at_dc', 'ready_at_dc'] as $expected) {
        $this->post('/scan', ['code' => $package->package_number, 'status' => $expected]);

        expect($package->refresh()->status->code)->toBe($expected);
    }
});

it('says unknown package for an unknown or malformed code and changes nothing', function (string $code) {
    signInAsDc();
    $package = utrechtPackageAt('picked_up_at_sender');

    $this->post('/scan', ['code' => $code])->assertSessionHasErrors(['code' => 'Onbekend pakket.']);

    expect($package->refresh()->status->code)->toBe('picked_up_at_sender');
})->with([
    'unknown number' => 'SP-999999',
    'unknown token' => 'abcdefghijklmnopqrstuvwxyz012345',
    'wrong format' => 'DROP TABLE packages',
    'empty' => '',
]);

it('warns and changes nothing when the step is not allowed', function () {
    signInAsDc();
    // de koerier haalt het pakket bij de verzender op, niet de DC-medewerker
    $package = utrechtPackageAt('sender_ready');

    $this->post('/scan', ['code' => $package->package_number])
        ->assertSessionHasErrors('code');

    expect($package->refresh()->status->code)->toBe('sender_ready')
        ->and($package->statusLogs)->toHaveCount(0);
});

it('gives each package its own spot and takes the next free one', function () {
    signInAsDc();
    $first = utrechtPackageAt('picked_up_at_sender');
    $second = utrechtPackageAt('picked_up_at_sender');

    $this->post('/scan', ['code' => $first->package_number, 'status' => 'delivered_to_dc']);
    $this->post('/scan', ['code' => $second->package_number, 'status' => 'delivered_to_dc']);

    expect($first->refresh()->storageLocation->label)->toBe('UT-01')
        ->and($second->refresh()->storageLocation->label)->toBe('UT-02');
});

it('refuses the scan when the province has no free spot left', function () {
    signInAsDc();
    $utrecht = Province::firstWhere('code', 'UT');
    StorageLocation::where('province_id', $utrecht->id)->each(
        fn (StorageLocation $spot) => utrechtPackageAt('ready_at_dc', ['storage_location_id' => $spot->id])
    );
    $package = utrechtPackageAt('picked_up_at_sender');

    $this->post('/scan', ['code' => $package->package_number, 'status' => 'delivered_to_dc'])
        ->assertSessionHasErrors(['code' => 'Er is geen vrije opslagplek in Utrecht.']);

    expect($package->refresh()->status->code)->toBe('picked_up_at_sender')
        ->and($package->storage_location_id)->toBeNull()
        ->and($package->statusLogs)->toHaveCount(0);
});

it('lets the coordinator scan as well', function () {
    signInAsDc(Role::DC_COORDINATOR);
    $package = utrechtPackageAt('delivered_to_dc');

    $this->post('/scan', ['code' => $package->package_number, 'status' => 'registered_at_dc'])->assertSessionHasNoErrors();

    expect($package->refresh()->status->code)->toBe('registered_at_dc');
});

it('keeps the scan screens closed for guests, users without 2FA and other roles', function (string $method, string $url) {
    $this->{$method}($url)->assertRedirect('/inloggen');

    $this->actingAs(User::factory()->withRole(Role::DC_EMPLOYEE)->create())->{$method}($url)->assertRedirect('/2fa');

    foreach ([Role::SENDER, Role::RECIPIENT] as $role) {
        $this->actingAs(User::factory()->withRole($role)->create())
            ->withSession(['two_factor_passed' => true])
            ->{$method}($url)
            ->assertForbidden();
    }
})->with([
    'scan screen' => ['get', '/scan'],
    'scan' => ['post', '/scan'],
]);

it('looks up a typed package number and offers the allowed next step', function () {
    signInAsDc();
    $package = utrechtPackageAt('delivered_to_dc');

    $this->followingRedirects()->post('/scan', ['code' => $package->package_number])
        ->assertSee($package->package_number)
        ->assertSee('Utrecht')
        ->assertSee('name="status" value="registered_at_dc"', false);
});

it('logs a typed package number as manual', function () {
    $employee = signInAsDc();
    $package = utrechtPackageAt('delivered_to_dc');

    $this->post('/scan', ['code' => $package->package_number, 'status' => 'registered_at_dc'])->assertRedirect('/scan');

    $log = $package->refresh()->statusLogs()->latest('id')->first();

    expect($log->method)->toBe('manual')
        ->and($log->user_id)->toBe($employee->id);

    // alleen het resultaat, niet nog eens de pakketkaart
    $this->get('/scan')->assertSee('herkend')->assertDontSee('Huidige status');
});

it('refuses a status that is not a next step', function () {
    signInAsDc();
    $package = utrechtPackageAt('delivered_to_dc');

    $this->post('/scan', ['code' => $package->package_number, 'status' => 'ready_at_dc'])
        ->assertSessionHasErrors('code');

    expect($package->refresh()->status->code)->toBe('delivered_to_dc');
});

it('shows a package without a next step with the reason and no button', function () {
    signInAsDc();
    $package = utrechtPackageAt('sender_ready');

    $this->followingRedirects()->post('/scan', ['code' => $package->package_number])
        ->assertSee('Geen vervolgstap voor u')
        ->assertSee($package->package_number)
        ->assertDontSee('name="status"', false);
});

it('only shows the package on a scan and changes the status when the button is clicked once', function () {
    signInAsDc();
    $package = utrechtPackageAt('delivered_to_dc');

    $this->post('/scan', ['code' => $package->qr_token])->assertRedirect(route('scan', ['code' => $package->qr_token]));
    $this->get(route('scan', ['code' => $package->qr_token]))->assertSee($package->package_number)->assertSee('name="status" value="registered_at_dc"', false);

    expect($package->refresh()->status->code)->toBe('delivered_to_dc')
        ->and($package->statusLogs)->toHaveCount(0);

    $confirm = ['code' => $package->package_number, 'status' => 'registered_at_dc'];
    $this->post('/scan', $confirm)->assertSessionHasNoErrors();
    // dubbele klik: niet nog een stap verder
    $this->post('/scan', $confirm)->assertSessionHasErrors('code');

    expect($package->refresh()->status->code)->toBe('registered_at_dc');
});
