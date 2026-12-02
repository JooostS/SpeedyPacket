<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('checks a user against one or more role names', function () {
    $courier = User::factory()->withRole(Role::COURIER)->create();

    expect($courier->hasRole(Role::COURIER))->toBeTrue()
        ->and($courier->hasRole(Role::ADMIN, Role::COURIER))->toBeTrue()
        ->and($courier->hasRole(Role::ADMIN))->toBeFalse();
});

it('recognises the last active admin', function () {
    $admin = User::factory()->withRole(Role::ADMIN)->create();

    expect($admin->isLastAdmin())->toBeTrue();

    $secondAdmin = User::factory()->withRole(Role::ADMIN)->create();

    expect($admin->isLastAdmin())->toBeFalse();

    $secondAdmin->deactivate();

    expect($admin->isLastAdmin())->toBeTrue();
});

it('never calls a non-admin the last admin', function () {
    expect(User::factory()->withRole(Role::SENDER)->create()->isLastAdmin())->toBeFalse();
});

it('deactivates a user instead of deleting them', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();

    $user->deactivate();

    expect($user->fresh()->is_active)->toBeFalse();
});

it('treats two factor as active only after confirmation', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();

    expect($user->hasTwoFactor())->toBeFalse();

    $user->forceFill(['two_factor_confirmed_at' => now()])->save();

    expect($user->hasTwoFactor())->toBeTrue();
});

it('stores the two factor secret encrypted', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();
    $user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $raw = DB::table('users')->where('id', $user->id)->value('two_factor_secret');

    expect($raw)->not->toBe('JBSWY3DPEHPK3PXP')
        ->and($user->fresh()->two_factor_secret)->toBe('JBSWY3DPEHPK3PXP');
});
