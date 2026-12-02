<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const WRONG_CREDENTIALS = 'E-mailadres of wachtwoord onjuist.';

it('logs a user in with correct credentials', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();

    $this->post('/inloggen', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/2fa');

    $this->assertAuthenticatedAs($user);
});

it('gives the same neutral message for a wrong password and an unknown email', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();

    $this->post('/inloggen', ['email' => $user->email, 'password' => 'fout-wachtwoord'])
        ->assertSessionHasErrors(['email' => WRONG_CREDENTIALS]);

    $this->post('/inloggen', ['email' => 'onbekend@example.com', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => WRONG_CREDENTIALS]);

    $this->assertGuest();
});

it('refuses a deactivated account with the same neutral message', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();
    $user->deactivate();

    $this->post('/inloggen', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => WRONG_CREDENTIALS]);

    $this->assertGuest();
});

it('blocks login after five failed attempts, even with the right password', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();

    foreach (range(1, 5) as $attempt) {
        $this->post('/inloggen', ['email' => $user->email, 'password' => 'fout']);
    }

    $this->post('/inloggen', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(session('errors')->first('email'))->toContain('Te veel inlogpogingen');
});

it('logs a user out', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();

    $this->actingAs($user)->post('/uitloggen')->assertRedirect('/');

    $this->assertGuest();
});

it('sends guests away from the logout route and users away from the login page', function () {
    $this->post('/uitloggen')->assertRedirect('/inloggen');

    $this->actingAs(User::factory()->withRole(Role::SENDER)->create())
        ->get('/inloggen')
        ->assertRedirect();
});

it('shows the login and register pages to guests', function () {
    $this->get('/inloggen')->assertOk()->assertSee('Inloggen');
    $this->get('/registreren')->assertOk()->assertSee('Account aanmaken');
});
