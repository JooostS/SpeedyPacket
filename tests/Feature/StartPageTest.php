<?php

use App\Models\DeliveryRound;
use App\Models\Package;
use App\Models\Province;
use App\Models\Role;
use App\Models\StorageLocation;
use App\Models\TrafficReport;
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
 * @param  array<string, mixed>  $attributes
 */
function startAs(string $role, array $attributes = []): User
{
    $user = User::factory()->withRole($role)->create($attributes);
    test()->actingAs($user)->withSession(['two_factor_passed' => true]);

    return $user;
}

it('sends a guest to the login page', function () {
    $this->get('/start')->assertRedirect('/inloggen');
});

it('sends a user who has not passed 2FA to the 2FA page', function () {
    $this->actingAs(User::factory()->withRole(Role::RECIPIENT)->create())
        ->get('/start')
        ->assertRedirect('/2fa');
});

it('greets each user with their name and role', function (string $role, string $label) {
    startAs($role, ['name' => 'Lotte Meijer']);

    $this->get('/start')
        ->assertOk()
        ->assertSee('Welkom, Lotte Meijer')
        ->assertSee($label)
        // de header heeft alleen het logo met het menu ernaast, geen titel
        ->assertDontSee('LVS');
})->with([
    'recipient' => [Role::RECIPIENT, 'Ontvanger'],
    'sender' => [Role::SENDER, 'Verzender'],
    'dc employee' => [Role::DC_EMPLOYEE, 'DC-medewerker'],
    'dc coordinator' => [Role::DC_COORDINATOR, 'DC-coördinator'],
    'courier' => [Role::COURIER, 'Koerier'],
    'admin' => [Role::ADMIN, 'Beheerder'],
]);

it('shows a sender the counts and latest packages of only their own packages', function () {
    $sender = startAs(Role::SENDER);
    Package::factory()->for($sender, 'sender')->create(['recipient_name' => 'Jeroen Visser']); // klaar te maken
    Package::factory()->for($sender, 'sender')->withStatus('sorting_at_dc')->create(); // onderweg
    Package::factory()->for($sender, 'sender')->withStatus('delivered_to_customer')->create(); // afgeleverd
    Package::factory()->create(['recipient_name' => 'Andermans Pakket']);

    $this->get('/start')
        ->assertOk()
        ->assertSeeInOrder(['Klaar te maken', '1', 'Onderweg', '1', 'Afgeleverd', '1', 'Retour', '0'])
        ->assertSee('Jeroen Visser')
        ->assertDontSee('Andermans Pakket')
        // de snelkoppelingen staan in het menu bovenaan, niet nog eens als knoppen op de pagina
        ->assertDontSee('+ Pakket aanmelden');
});

it('invites a sender without packages to register the first one', function () {
    startAs(Role::SENDER);

    $this->get('/start')->assertSee('Meld uw eerste pakket aan');
});

it('shows a recipient the packages on their way, today deliveries and the return window', function () {
    $recipient = startAs(Role::RECIPIENT);
    $mine = ['recipient_email' => $recipient->email];

    $today = Package::factory()->withStatus('handed_to_delivery_courier')->create([...$mine, 'delivery_date' => today()]);
    $inDc = Package::factory()->withStatus('sorting_at_dc')->create($mine);
    $delivered = Package::factory()->withStatus('delivered_to_customer')->create($mine);
    $someoneElses = Package::factory()->withStatus('handed_to_delivery_courier')->create();

    $delivered->statusLogs()->create(['status_id' => $delivered->status_id, 'method' => 'scan']);

    $this->get('/start')
        ->assertOk()
        ->assertSee('Onderweg naar u')
        ->assertSee($today->package_number)->assertSee('Wordt vandaag bezorgd')
        ->assertSee($inDc->package_number)
        ->assertSee('Recent afgeleverd')->assertSee($delivered->package_number)->assertSee('Retour aanmelden')
        ->assertDontSee($someoneElses->package_number);
});

it('tells a recipient when nothing is on its way', function () {
    startAs(Role::RECIPIENT);

    $this->get('/start')->assertSee('Er is op dit moment geen pakket naar u onderweg.');
});

it('shows the DC staff the counts, quick links and the occupied spots per rayon', function (string $role) {
    startAs($role);
    $utrecht = Province::firstWhere('code', 'UT');

    Package::factory()->withStatus('picked_up_at_sender')->create(['province_id' => $utrecht->id]);
    Package::factory()->withStatus('sorting_at_dc')->create(['province_id' => $utrecht->id, 'storage_location_id' => StorageLocation::where('province_id', $utrecht->id)->first()->id]);
    Package::factory()->withStatus('ready_for_courier')->create(['province_id' => $utrecht->id]);
    Package::factory()->withStatus('return_registered')->create(['province_id' => $utrecht->id]);

    $this->get('/start')
        ->assertOk()
        ->assertSeeInOrder(['Onderweg naar het DC', '1', 'In het DC', '1', 'Bij de provincies', '1', 'Retouren', '1'])
        ->assertSee('1 / 10')
        ->assertSee('Scannen')->assertDontSee('Handmatig');
})->with([Role::DC_EMPLOYEE, Role::DC_COORDINATOR]);

it('shows only the coordinator the performance section', function () {
    startAs(Role::DC_EMPLOYEE);
    $this->get('/start')->assertDontSee('Prestaties');

    startAs(Role::DC_COORDINATOR);
    $this->get('/start')->assertSee('Prestaties');
});

it('warns when a rayon is full', function () {
    startAs(Role::DC_EMPLOYEE);
    $utrecht = Province::firstWhere('code', 'UT');

    StorageLocation::where('province_id', $utrecht->id)->get()->each(
        fn (StorageLocation $location) => Package::factory()->withStatus('sorting_at_dc')->create(['province_id' => $utrecht->id, 'storage_location_id' => $location->id])
    );

    $this->get('/start')->assertSee('10 / 10')->assertSee('Vol: geen plek meer vrij');
});

it('shows a courier the packages ready for today without starting the round', function () {
    $courier = startAs(Role::COURIER, ['province_id' => Province::firstWhere('code', 'UT')->id]);
    Package::factory()->count(2)->withStatus('handed_to_delivery_courier')->create(['province_id' => $courier->province_id, 'delivery_date' => today()]);

    $this->get('/start')
        ->assertOk()
        ->assertSee('Uw ronde vandaag · Utrecht')
        ->assertSee('pakketten staan voor u klaar')
        ->assertSee('Ronde starten');

    expect(DeliveryRound::count())->toBe(0);
});

it('counts overdue packages for a courier, just like the delivery list does', function () {
    $courier = startAs(Role::COURIER, ['province_id' => Province::firstWhere('code', 'UT')->id]);

    foreach ([today()->subDay(), today(), today()->addDay()] as $date) {
        Package::factory()->withStatus('handed_to_delivery_courier')->create(['province_id' => $courier->province_id, 'delivery_date' => $date]);
    }

    $this->get('/start')->assertViewHas('total', 2);
});

it('shows a courier the progress of a running round, the next stop and the traffic', function () {
    $courier = startAs(Role::COURIER, ['province_id' => Province::firstWhere('code', 'UT')->id]);
    $round = DeliveryRound::create(['courier_id' => $courier->id, 'round_date' => today(), 'started_at' => now()]);
    $first = Package::factory()->withStatus('delivered_to_customer')->create(['province_id' => $courier->province_id]);
    $second = Package::factory()->withStatus('handed_to_delivery_courier')->create(['province_id' => $courier->province_id, 'delivery_street' => 'Kerklaan', 'delivery_house_number' => '9']);
    $round->stops()->create(['package_id' => $first->id, 'sequence' => 1, 'completed_at' => now()]);
    $round->stops()->create(['package_id' => $second->id, 'sequence' => 2]);
    TrafficReport::create(['province_id' => $courier->province_id, 'source' => 'ndw', 'external_id' => 'a', 'type' => 'accident', 'description' => 'Ongeval', 'valid_from' => now()->subHour()]);

    $this->get('/start')
        ->assertOk()
        ->assertSee('van 2')
        ->assertSee('Volgende stop')->assertSee('Kerklaan 9')
        ->assertSee('Naar de bezorglijst')
        ->assertSee('Verkeer in Utrecht')->assertSee('1 ongeval(len) of afsluiting(en)')
        // niet vast op de breedte van een telefoon: op een groter scherm staan de blokken naast elkaar
        ->assertSee('md:grid-cols-3', false);
});

it('tells a courier without a rayon to ask the admin', function () {
    startAs(Role::COURIER);

    $this->get('/start')->assertSee('Uw account heeft nog geen rayon');
});

it('gives the admin a menu link back to the overview', function () {
    startAs(Role::ADMIN);

    $this->get(route('admin.users.index'))->assertOk()->assertSee('Overzicht')->assertSee('href="'.route('start').'"', false);
});

it('shows the admin the totals and warns about users without 2FA', function () {
    $admin = startAs(Role::ADMIN);
    $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
    User::factory()->withRole(Role::SENDER)->create();
    User::factory()->withRole(Role::SENDER)->create(['is_active' => false]);
    Package::factory()->withStatus('delivered_to_customer')->create();

    $this->get('/start')
        ->assertOk()
        ->assertSeeInOrder(['Actieve gebruikers', '2', 'Zonder 2FA', '1', 'Te factureren', '1', 'Prestaties', 'Pakketten aangemeld'])
        ->assertSee('hebben nog niet gekoppeld')
        // geen losse knoppen op de pagina: het menu bovenaan heeft de links naar Gebruikers en Prijsklassen
        ->assertDontSee('Gebruiker aanmaken')
        ->assertDontSee('Dashboard');
});
