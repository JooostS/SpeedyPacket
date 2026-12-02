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
 * Een ontvanger die de 2FA doorlopen heeft.
 */
function signInAsRecipient(string $email = 'lotte@example.com'): User
{
    $recipient = User::factory()->withRole(Role::RECIPIENT)->create(['email' => $email]);
    test()->actingAs($recipient)->withSession(['two_factor_passed' => true]);

    return $recipient;
}

it('shows a recipient the packages that were sent to their email address, ignoring case', function () {
    signInAsRecipient('lotte@example.com');
    Package::factory()->create(['recipient_email' => 'Lotte@Example.com', 'delivery_street' => 'Eigenstraat']);
    Package::factory()->create(['recipient_email' => 'iemand@example.com', 'delivery_street' => 'Vreemdestraat']);

    $response = $this->get('/mijn-pakketten')->assertOk();

    expect(Package::forRecipient(auth()->user())->count())->toBe(1);
    $response->assertSee('Volgen')->assertDontSee('iemand@example.com');
});

it('shows the sender, the status and the delivery date in the list', function () {
    signInAsRecipient();
    $sender = User::factory()->withRole(Role::SENDER)->create(['company_name' => 'Bakker Webwinkel B.V.']);
    Package::factory()->for($sender, 'sender')->withStatus('ready_at_dc')->create([
        'recipient_email' => 'lotte@example.com', 'delivery_date' => '2026-12-05',
    ]);

    $this->get('/mijn-pakketten')
        ->assertSee('Bakker Webwinkel B.V.')
        ->assertSee('Klaargezet bij DC')
        ->assertSee('05-12-2026');
});

it('shows an empty state when nothing was sent to the recipient', function () {
    signInAsRecipient();

    $this->get('/mijn-pakketten')->assertSee('Er zijn nog geen pakketten voor uw e-mailadres.');
});

it('shows the track and trace timeline with done, current and upcoming steps', function () {
    signInAsRecipient();
    $package = Package::factory()->withStatus('ready_at_dc')->create(['recipient_email' => 'lotte@example.com']);

    $this->get("/mijn-pakketten/{$package->id}")
        ->assertOk()
        ->assertSee($package->package_number)
        ->assertSee('Verwachte bezorgdatum')
        ->assertSeeInOrder([
            'Aangemeld bij verzender', '(behaald)',
            'Klaargezet bij DC', '(huidige stap)',
            'Meegegeven aan bezorgkoerier', '(nog te komen)',
            'Afgeleverd bij klant', '(nog te komen)',
        ]);
});

it('marks everything as done once the package is delivered', function () {
    signInAsRecipient();
    $package = Package::factory()->withStatus('delivered_to_customer')->create(['recipient_email' => 'lotte@example.com']);

    $this->get("/mijn-pakketten/{$package->id}")
        ->assertSee('Afgeleverd bij klant')
        ->assertDontSee('(nog te komen)');
});

it('shows only the current status when it falls between two steps', function () {
    signInAsRecipient();
    $package = Package::factory()->withStatus('sender_packing')->create(['recipient_email' => 'lotte@example.com']);

    $this->get("/mijn-pakketten/{$package->id}")
        ->assertSee('Bij verzender inpakken')
        ->assertDontSee('(huidige stap)');
});

it('does not show a package that was sent to someone else', function () {
    signInAsRecipient('lotte@example.com');
    $other = Package::factory()->create(['recipient_email' => 'iemand@example.com']);

    $this->get("/mijn-pakketten/{$other->id}")->assertForbidden();
});

it('keeps the recipient screens closed for guests, users without 2FA and other roles', function () {
    $package = Package::factory()->create(['recipient_email' => 'sven@example.com']);

    $this->get('/mijn-pakketten')->assertRedirect('/inloggen');

    $this->actingAs(User::factory()->withRole(Role::RECIPIENT)->create(['email' => 'lotte@example.com']))
        ->get("/mijn-pakketten/{$package->id}")
        ->assertRedirect('/2fa');

    // ook een verzender met hetzelfde e-mailadres als de ontvanger komt er niet in
    $this->actingAs(User::factory()->withRole(Role::SENDER)->create(['email' => 'sven@example.com']))
        ->withSession(['two_factor_passed' => true])
        ->get("/mijn-pakketten/{$package->id}")
        ->assertForbidden();
});

it('does not give a sender access to a package through a matching recipient email', function () {
    $sender = User::factory()->withRole(Role::SENDER)->create(['email' => 'lotte@example.com']);
    $package = Package::factory()->create(['recipient_email' => 'lotte@example.com']);

    $this->actingAs($sender)->withSession(['two_factor_passed' => true])
        ->get("/pakketten/{$package->id}")
        ->assertForbidden();
});

it('shows the recipient menu only to a recipient', function () {
    signInAsRecipient();

    $this->get('/start')->assertSee('Mijn pakketten')->assertDontSee('Pakket aanmelden');
});
