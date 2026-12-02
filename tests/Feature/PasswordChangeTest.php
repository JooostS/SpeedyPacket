<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

/**
 * Een uitgenodigde gebruiker met een tijdelijk wachtwoord, die de 2FA doorlopen heeft.
 */
function invitedUser(bool $twoFactorPassed = true): User
{
    $user = User::factory()->withRole(Role::SENDER)->create(['must_change_password' => true, 'password' => 'Tijdelijk123']);
    test()->actingAs($user)->withSession(['two_factor_passed' => $twoFactorPassed]);

    return $user;
}

it('sends a user with a temporary password to the password page after 2FA', function (string $route) {
    invitedUser();

    $this->get(route($route))->assertRedirect(route('password.change'));
})->with(['start', 'packages.index', 'packages.create']);

it('shows the password page and still lets the user log out', function () {
    invitedUser();

    $this->get(route('password.change'))->assertOk()->assertSee('Kies uw eigen wachtwoord');
    $this->post(route('logout'))->assertRedirect('/');
});

it('asks for 2FA before the password page', function () {
    invitedUser(twoFactorPassed: false);

    $this->get(route('start'))->assertRedirect(route('two-factor'));
    $this->get(route('password.change'))->assertRedirect(route('two-factor'));
});

it('saves the new password and lets the user in', function () {
    $user = invitedUser();

    $this->put(route('password.update'), ['password' => 'MijnEigen123', 'password_confirmation' => 'MijnEigen123'])
        ->assertRedirect(route('start'));

    expect($user->fresh()->must_change_password)->toBeFalse()
        ->and(Hash::check('MijnEigen123', $user->fresh()->password))->toBeTrue();

    $this->get(route('start'))->assertOk();
});

it('refuses a password that is too short, unconfirmed or the temporary one', function (string $password, string $confirmation, string $message) {
    $user = invitedUser();

    $this->put(route('password.update'), ['password' => $password, 'password_confirmation' => $confirmation])
        ->assertSessionHasErrors(['password' => $message]);

    expect($user->fresh()->must_change_password)->toBeTrue();
})->with([
    'too short' => ['kort', 'kort', 'Kies minimaal 8 tekens.'],
    'not confirmed' => ['MijnEigen123', 'Anders1234', 'De wachtwoorden komen niet overeen.'],
    'the temporary one' => ['Tijdelijk123', 'Tijdelijk123', 'Kies een ander wachtwoord dan het tijdelijke wachtwoord.'],
]);

it('leaves users with their own password alone', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();
    $this->actingAs($user)->withSession(['two_factor_passed' => true]);

    $this->get(route('start'))->assertOk();
});
