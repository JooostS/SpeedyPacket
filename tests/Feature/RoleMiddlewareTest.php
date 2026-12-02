<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    Route::middleware(['web', 'auth', 'role:courier'])->get('/test-courier', fn () => 'ok');
});

it('lets a user with the right role through', function () {
    $this->actingAs(User::factory()->withRole(Role::COURIER)->create())
        ->get('/test-courier')
        ->assertOk();
});

it('refuses a user with another role', function () {
    $this->actingAs(User::factory()->withRole(Role::SENDER)->create())
        ->get('/test-courier')
        ->assertForbidden();
});

it('sends a guest to the login page', function () {
    $this->get('/test-courier')->assertRedirect('/inloggen');
});

it('lets the admin through everywhere', function () {
    $this->actingAs(User::factory()->withRole(Role::ADMIN)->create())
        ->get('/test-courier')
        ->assertOk();
});

it('gives only the admin blanket gate access', function () {
    $admin = User::factory()->withRole(Role::ADMIN)->create();
    $sender = User::factory()->withRole(Role::SENDER)->create();

    expect(Gate::forUser($admin)->allows('anything'))->toBeTrue()
        ->and(Gate::forUser($sender)->allows('anything'))->toBeFalse();
});
