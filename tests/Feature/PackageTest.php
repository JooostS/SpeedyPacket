<?php

use App\Models\Package;
use App\Models\PostcodeRange;
use App\Models\Role;
use App\Models\Status;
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
 * Log een verzender in die de 2FA al heeft doorlopen.
 */
function signInAsSender(?User $sender = null): User
{
    $sender ??= User::factory()->withRole(Role::SENDER)->create();
    test()->actingAs($sender)->withSession(['two_factor_passed' => true]);

    return $sender;
}

/**
 * Een geldig pakketblok zoals het formulier het verstuurt: 2,4 kg en 30 x 20 x 15 cm naar Gouda.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function packageBlock(array $overrides = []): array
{
    return [
        'recipient_name' => 'M. Bakker',
        'recipient_email' => 'm.bakker@mail.nl',
        'street' => 'Dorpsstraat 4',
        'postcode' => '2801 ab',
        'city' => 'Gouda',
        'delivery_date' => now()->addDay()->toDateString(),
        'weight_kg' => '2,4',
        'length_cm' => 30,
        'width_cm' => 20,
        'height_cm' => 15,
        ...$overrides,
    ];
}

it('registers a package with number, token, rayon, price and the two first statuses', function () {
    $sender = signInAsSender();

    $this->post('/pakketten', ['packages' => [packageBlock()]]);

    $package = Package::with('province', 'priceClass', 'status', 'statusLogs.status')->sole();

    expect($package->package_number)->toBe(sprintf('SP-%06d', $package->id))
        ->and($package->qr_token)->toHaveLength(32)
        ->and($package->sender_id)->toBe($sender->id)
        ->and($package->province->code)->toBe('ZH')
        ->and($package->weight_g)->toBe(2400)
        ->and($package->priceClass->name)->toBe('Klein')
        ->and($package->price)->toBe('6.95')
        ->and($package->delivery_street)->toBe('Dorpsstraat')
        ->and($package->delivery_house_number)->toBe('4')
        ->and($package->delivery_postcode)->toBe('2801AB')
        ->and($package->status->code)->toBe('registered_at_sender')
        ->and($package->statusLogs->pluck('status.code')->all())->toBe(['ordered', 'registered_at_sender'])
        // "Besteld" komt van de verzender, "Aangemeld bij verzender" volgt door het systeem
        ->and($package->statusLogs->pluck('user_id')->all())->toBe([$sender->id, null])
        ->and($package->statusLogs->pluck('method')->unique()->all())->toBe(['system']);

    $this->get('/labels?pakketten[]='.$package->id)->assertOk()->assertSee($package->package_number);
});

it('sends the sender to the label of the new package', function () {
    signInAsSender();

    $this->post('/pakketten', ['packages' => [packageBlock()]])
        ->assertRedirect(route('packages.labels', ['pakketten' => [Package::sole()->id]]));
});

it('gives every package its own number and token', function () {
    signInAsSender();

    $this->post('/pakketten', ['packages' => [packageBlock(), packageBlock(['recipient_name' => 'S. Jansen'])]]);

    expect(Package::count())->toBe(2)
        ->and(Package::pluck('package_number')->unique())->toHaveCount(2)
        ->and(Package::pluck('qr_token')->unique())->toHaveCount(2);
});

it('rolls everything back when one of several packages does not fit the price table', function () {
    signInAsSender();

    $this->post('/pakketten', ['packages' => [packageBlock(), packageBlock(['weight_kg' => '50'])]])
        ->assertSessionHasErrors(['packages.1.weight_kg' => 'Dit pakket is te zwaar of te groot voor onze prijstabel.']);

    expect(Package::count())->toBe(0);
});

it('refuses a postcode outside every postcode range', function () {
    signInAsSender();
    PostcodeRange::query()->delete();

    $this->post('/pakketten', ['packages' => [packageBlock()]])
        ->assertSessionHasErrors(['packages.0.postcode' => 'Wij bezorgen niet in dit postcodegebied.']);

    expect(Package::count())->toBe(0);
});

it('rejects invalid input with the FO messages and saves nothing', function (string $field, mixed $value, string $message) {
    signInAsSender();

    $this->post('/pakketten', ['packages' => [packageBlock([$field => $value])]])
        ->assertSessionHasErrors(["packages.0.{$field}" => $message]);

    expect(Package::count())->toBe(0);
})->with([
    'no recipient name' => ['recipient_name', '', 'Vul de naam van de ontvanger in.'],
    'invalid email' => ['recipient_email', 'geen-email', 'Vul een geldig e-mailadres in.'],
    'street without house number' => ['street', 'Dorpsstraat', 'Vul straat en huisnummer in.'],
    'postcode starting with 0' => ['postcode', '0123 AB', 'Postcode heeft het formaat 1234 AB.'],
    'no city' => ['city', '', 'Vul de woonplaats in.'],
    'date in the past' => ['delivery_date', now()->subDay()->toDateString(), 'Kies een datum vanaf vandaag.'],
    'weight zero' => ['weight_kg', '0', 'Gewicht moet groter zijn dan 0 kg.'],
    'weight not a number' => ['weight_kg', 'zwaar', 'Gewicht moet groter zijn dan 0 kg.'],
    'length with decimals' => ['length_cm', '2.5', 'Vul de afmetingen in hele centimeters in.'],
    'width zero' => ['width_cm', '0', 'Vul de afmetingen in hele centimeters in.'],
    'height missing' => ['height_cm', '', 'Vul de afmetingen in hele centimeters in.'],
]);

it('requires at least one package', function () {
    signInAsSender();

    $this->post('/pakketten', [])->assertSessionHasErrors(['packages' => 'Meld minimaal één pakket aan.']);
});

it('keeps the package form closed for other roles and guests', function () {
    $this->post('/pakketten', ['packages' => [packageBlock()]])->assertRedirect('/inloggen');

    $this->actingAs(User::factory()->withRole(Role::RECIPIENT)->create())
        ->withSession(['two_factor_passed' => true])
        ->post('/pakketten', ['packages' => [packageBlock()]])
        ->assertForbidden();

    expect(Package::count())->toBe(0);
});

it('shows a sender only their own packages', function () {
    $sender = signInAsSender();
    Package::factory()->for($sender, 'sender')->create(['recipient_name' => 'Anna Eigen']);
    Package::factory()->create(['recipient_name' => 'Bert Vreemd']);

    $this->get('/pakketten')->assertOk()->assertSee('Anna Eigen')->assertDontSee('Bert Vreemd');
});

it('shows an empty state with a link to register a package', function () {
    signInAsSender();

    $this->get('/pakketten')->assertOk()->assertSee('U hebt nog geen pakketten.');
});

it('searches on package number and recipient and filters on status and date', function () {
    $sender = signInAsSender();
    $anna = Package::factory()->for($sender, 'sender')->create(['recipient_name' => 'Anna Jansen', 'delivery_date' => today()]);
    Package::factory()->for($sender, 'sender')->withStatus('delivered_to_customer')->create(['recipient_name' => 'Bert Smit', 'delivery_date' => today()->addMonth()]);

    $this->get('/pakketten?q=Jansen')->assertSee('Anna Jansen')->assertDontSee('Bert Smit');
    $this->get('/pakketten?q='.$anna->package_number)->assertSee('Anna Jansen')->assertDontSee('Bert Smit');
    $this->get('/pakketten?status='.Status::withCode('delivered_to_customer')->id)->assertSee('Bert Smit')->assertDontSee('Anna Jansen');
    $this->get('/pakketten?date=today')->assertSee('Anna Jansen')->assertDontSee('Bert Smit');
    $this->get('/pakketten?q=Onbekend')->assertSee('Geen pakketten gevonden');
});

it('shows the details and status history to the owner only', function () {
    $sender = signInAsSender();
    $this->post('/pakketten', ['packages' => [packageBlock()]]);
    $package = Package::sole();

    $this->get("/pakketten/{$package->id}")
        ->assertOk()
        ->assertSee($package->package_number)
        ->assertSee('Besteld')
        ->assertSee('Aangemeld bij verzender')
        ->assertSee('€ 6,95');

    signInAsSender(User::factory()->withRole(Role::SENDER)->create());
    $this->get("/pakketten/{$package->id}")->assertForbidden();

    signInAsSender(User::factory()->withRole(Role::ADMIN)->create());
    $this->get("/pakketten/{$package->id}")->assertOk();
});

it('prints labels only for the own packages that were asked for', function () {
    $sender = signInAsSender();
    $mine = Package::factory()->for($sender, 'sender')->create();
    $notMine = Package::factory()->create();

    $this->get("/labels?pakketten[]={$mine->id}&pakketten[]={$notMine->id}")
        ->assertOk()
        ->assertSee($mine->package_number)
        ->assertDontSee($notMine->package_number);
});

it('shows by default the labels of packages that have not been picked up yet', function () {
    $sender = signInAsSender();
    $waiting = Package::factory()->for($sender, 'sender')->withStatus('sender_packing')->create();
    $pickedUp = Package::factory()->for($sender, 'sender')->withStatus('picked_up_at_sender')->create();
    $delivered = Package::factory()->for($sender, 'sender')->withStatus('delivered_to_customer')->create();

    $this->get('/labels')
        ->assertSee($waiting->package_number)
        ->assertDontSee($pickedUp->package_number)
        ->assertDontSee($delivered->package_number);
});

it('shows the sender and the recipient on the label', function () {
    $sender = signInAsSender(User::factory()->withRole(Role::SENDER)->create([
        'company_name' => 'Bakker Webwinkel B.V.', 'street' => 'Hoofdstraat', 'house_number' => '12', 'postcode' => '1234AB', 'city' => 'Amsterdam',
    ]));
    $package = Package::factory()->for($sender, 'sender')->create(['recipient_name' => 'M. Bakker', 'delivery_postcode' => '2801GA']);

    $this->get('/labels')
        ->assertSee('Bakker Webwinkel B.V.')
        ->assertSee('1234 AB Amsterdam', false)
        ->assertSee('M. Bakker')
        ->assertSee('2801 GA')
        ->assertSee('2,4 kg')
        ->assertSee('30 × 20 × 15 cm');
});

it('picks a badge colour per status', function (string $code, string $tone) {
    expect(Status::withCode($code)->tone())->toBe($tone);
})->with([
    'ordered' => ['ordered', 'orange'],
    'ready at dc' => ['ready_at_dc', 'gold'],
    'delivered to customer' => ['delivered_to_customer', 'mustard'],
    'completed' => ['completed', 'mustard'],
    'not home' => ['not_home_back_to_collection_point', 'blush'],
    'delivered to dc is still on its way' => ['delivered_to_dc', 'gold'],
]);
