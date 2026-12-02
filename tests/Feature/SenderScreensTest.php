<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

dataset('sender screens', [
    'my packages' => ['/pakketten', 'Mijn pakketten'],
    'register a package' => ['/pakketten/aanmelden', 'Pakket aanmelden'],
    'labels' => ['/labels', 'Label printen'],
]);

it('shows the sender screens to a sender who passed 2FA', function (string $url, string $heading) {
    $this->actingAs(User::factory()->withRole(Role::SENDER)->create())
        ->withSession(['two_factor_passed' => true])
        ->get($url)
        ->assertOk()
        ->assertSee($heading);
})->with('sender screens');

it('keeps the sender screens closed for guests, users without 2FA and other roles', function (string $url) {
    $this->get($url)->assertRedirect('/inloggen');

    $sender = User::factory()->withRole(Role::SENDER)->create();
    $this->actingAs($sender)->get($url)->assertRedirect('/2fa');

    $this->actingAs(User::factory()->withRole(Role::RECIPIENT)->create())
        ->withSession(['two_factor_passed' => true])
        ->get($url)
        ->assertForbidden();
})->with(['/pakketten', '/pakketten/aanmelden', '/labels']);

it('shows the sender menu and company only to a sender', function () {
    $sender = User::factory()->withRole(Role::SENDER)->create(['company_name' => 'Bakker Webwinkel B.V.']);

    $this->actingAs($sender)->withSession(['two_factor_passed' => true])
        ->get('/start')
        ->assertSee('Mijn pakketten')
        ->assertSee('Verzender · Bakker Webwinkel B.V.');

    $this->actingAs(User::factory()->withRole(Role::RECIPIENT)->create())->withSession(['two_factor_passed' => true])
        ->get('/start')
        ->assertDontSee('Pakket aanmelden');
});
