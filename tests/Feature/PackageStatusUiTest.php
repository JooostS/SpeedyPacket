<?php

use App\Models\Package;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PostcodeRangeSeeder;
use Database\Seeders\PriceClassSeeder;
use Database\Seeders\ProvinceSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StatusSeeder;
use Database\Seeders\StatusTransitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed([
    RoleSeeder::class, ProvinceSeeder::class, PostcodeRangeSeeder::class, PriceClassSeeder::class,
    StatusSeeder::class, StatusTransitionSeeder::class,
]));

/**
 * Een verzender die de 2FA doorlopen heeft, met een pakket op de opgegeven status.
 *
 * @return array{User, Package}
 */
function senderWithPackage(string $statusCode = 'registered_at_sender'): array
{
    $sender = User::factory()->withRole(Role::SENDER)->create();
    test()->actingAs($sender)->withSession(['two_factor_passed' => true]);

    return [$sender, Package::factory()->for($sender, 'sender')->withStatus($statusCode)->create()];
}

it('offers the sender the next preparation step and logs it as manual', function () {
    [$sender, $package] = senderWithPackage();

    $this->get("/pakketten/{$package->id}")->assertSee('Markeer als "Bij verzender inpakken"', false);

    $this->post("/pakketten/{$package->id}/status", ['status' => 'sender_packing'])
        ->assertRedirect("/pakketten/{$package->id}")
        ->assertSessionHas('flash', 'Status bijgewerkt naar "Bij verzender inpakken".');

    $log = $package->refresh()->statusLogs()->latest('id')->first();

    expect($package->status->code)->toBe('sender_packing')
        ->and($log->method)->toBe('manual')
        ->and($log->user_id)->toBe($sender->id);

    $this->get("/pakketten/{$package->id}")->assertSee('Markeer als "Bij verzender sorteren"', false);
});

it('offers no step once only the courier can move the package on', function () {
    [, $package] = senderWithPackage('sender_ready');

    $this->get("/pakketten/{$package->id}")->assertOk()->assertDontSee('Markeer als');
});

it('refuses a step that is not allowed and keeps the status', function (string $status) {
    [, $package] = senderWithPackage();

    $this->post("/pakketten/{$package->id}/status", ['status' => $status])
        ->assertSessionHasErrors(['status' => 'Deze statuswijziging is niet toegestaan.']);

    expect($package->refresh()->status->code)->toBe('registered_at_sender');
})->with([
    'skipping a step' => 'sender_sorting',
    'a step of the courier' => 'picked_up_at_sender',
    'an unknown status' => 'bestaat-niet',
    'nothing' => '',
]);

it('does not let a sender change the status of someone else', function () {
    $other = Package::factory()->create();
    [, $own] = senderWithPackage();

    $this->post("/pakketten/{$other->id}/status", ['status' => 'sender_packing'])->assertForbidden();

    expect($other->refresh()->status->code)->toBe('registered_at_sender');
});

it('does not let other roles or guests use the status button', function () {
    $package = Package::factory()->create();

    $this->post("/pakketten/{$package->id}/status", ['status' => 'sender_packing'])->assertRedirect('/inloggen');

    $this->actingAs(User::factory()->withRole(Role::RECIPIENT)->create())
        ->withSession(['two_factor_passed' => true])
        ->post("/pakketten/{$package->id}/status", ['status' => 'sender_packing'])
        ->assertForbidden();
});
