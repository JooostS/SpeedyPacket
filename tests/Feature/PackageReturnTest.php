<?php

use App\Models\Package;
use App\Models\PackageReturn;
use App\Models\Role;
use App\Models\Status;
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
 * Een ontvanger (2FA doorlopen) met een pakket dat een aantal dagen geleden is afgeleverd. De aflevering staat in de statuslog.
 *
 * @return array{User, Package}
 */
function receiverWithDeliveredPackage(int $daysAgo = 5, string $statusCode = 'delivered_to_customer'): array
{
    $receiver = User::factory()->withRole(Role::RECIPIENT)->create(['email' => 'lotte@example.com']);
    test()->actingAs($receiver)->withSession(['two_factor_passed' => true]);

    $sender = User::factory()->withRole(Role::SENDER)->create([
        'company_name' => 'Webshop B.V.', 'street' => 'Hoofdstraat', 'house_number' => '12', 'postcode' => '1234AB', 'city' => 'Amsterdam',
    ]);
    $package = Package::factory()->for($sender, 'sender')->withStatus($statusCode)->create([
        'recipient_email' => 'lotte@example.com', 'recipient_name' => 'R. Smit',
        'delivery_street' => 'Havenweg', 'delivery_house_number' => '20', 'delivery_postcode' => '3011EF', 'delivery_city' => 'Rotterdam',
    ]);

    $log = $package->statusLogs()->make(['status_id' => Status::withCode('delivered_to_customer')->id, 'method' => 'scan']);
    $log->created_at = now()->subDays($daysAgo);
    $log->save();

    return [$receiver, $package];
}

it('says a return is only possible after delivery', function () {
    [, $package] = receiverWithDeliveredPackage(statusCode: 'handed_to_delivery_courier');

    $this->get(route('my-packages.return', $package))
        ->assertOk()
        ->assertSee('Retour is pas mogelijk nadat het pakket is afgeleverd.')
        ->assertDontSee('Retourbon maken');

    $this->post(route('my-packages.return.store', $package), ['reason' => 'not_wanted'])
        ->assertSessionHasErrors(['reason' => 'Retour is pas mogelijk nadat het pakket is afgeleverd.']);

    expect(PackageReturn::count())->toBe(0);
});

it('shows until when the package may be returned', function () {
    [, $package] = receiverWithDeliveredPackage(daysAgo: 5);

    $this->get(route('my-packages.return', $package))
        ->assertOk()
        ->assertSee('Retour mogelijk t/m '.now()->subDays(5)->addDays(30)->format('d-m-Y'))
        ->assertSee('Nog 25 dagen')
        ->assertSee('Wil pakket niet houden')
        ->assertSee('Beschadigd')
        ->assertSee('Retourbon maken');
});

it('registers a return the customer does not want to keep and puts the cost on the customer', function () {
    [$receiver, $package] = receiverWithDeliveredPackage(daysAgo: 5);

    $this->post(route('my-packages.return.store', $package), ['reason' => 'not_wanted', 'remarks' => 'Past niet'])
        ->assertRedirect(route('my-packages.return-slip', $package));

    $return = $package->refresh()->packageReturn;
    $log = $package->statusLogs()->reorder()->latest('id')->first();

    expect($package->status->code)->toBe('return_registered')
        ->and($log->user_id)->toBe($receiver->id)
        ->and($return->reason)->toBe('not_wanted')
        ->and($return->remarks)->toBe('Past niet')
        ->and($return->reported_by_id)->toBe($receiver->id)
        ->and($return->cost_bearer)->toBe('customer')
        ->and($return->amount)->toBe($package->price)
        ->and($return->qr_token)->toHaveLength(32)
        ->and($return->return_deadline->toDateString())->toBe(now()->subDays(5)->addDays(30)->toDateString());
});

it('leaves the cost open when the reason is something else', function (string $reason) {
    [, $package] = receiverWithDeliveredPackage();

    $this->post(route('my-packages.return.store', $package), ['reason' => $reason])->assertSessionHasNoErrors();

    $return = $package->refresh()->packageReturn;

    expect($return->cost_bearer)->toBe('to_be_determined')
        ->and($return->amount)->toBeNull();
})->with(['damaged', 'other']);

it('shows the return slip with sender, receiver, package number, deadline, reason and cost', function () {
    [, $package] = receiverWithDeliveredPackage(daysAgo: 5);
    $this->post(route('my-packages.return.store', $package), ['reason' => 'not_wanted']);

    $this->get(route('my-packages.return-slip', $package))
        ->assertOk()
        ->assertSee('RETOURBON')
        ->assertSee('Pakketnummer '.$package->package_number)
        ->assertSee('Webshop B.V.')
        ->assertSee('Hoofdstraat 12')
        ->assertSee('1234 AB Amsterdam')
        ->assertSee('R. Smit')
        ->assertSee('Havenweg 20')
        ->assertSee('3011 EF Rotterdam')
        ->assertSeeText('Afgeleverd op: '.now()->subDays(5)->format('d-m-Y'))
        ->assertSeeText('Retour aangemeld op: '.now()->format('d-m-Y'))
        ->assertSeeText('Retour mogelijk t/m: '.now()->addDays(25)->format('d-m-Y').' (30 dagen)')
        ->assertSeeText('Reden: Wil pakket niet houden')
        ->assertSeeText('Retourkosten: voor rekening van de klant (€ '.number_format((float) $package->price, 2, ',', '.').')')
        ->assertDontSee($package->packageReturn->qr_token);

    $this->get(route('my-packages.return', $package))->assertSee('Voor dit pakket is een retour aangemeld.');
});

it('shows "te bepalen" on the slip when the cost is open', function () {
    [, $package] = receiverWithDeliveredPackage();
    $this->post(route('my-packages.return.store', $package), ['reason' => 'damaged']);

    $this->get(route('my-packages.return-slip', $package))->assertSeeText('Retourkosten: te bepalen');
});

it('accepts a return on the last day and refuses it one day later', function (int $daysAgo, bool $allowed) {
    [, $package] = receiverWithDeliveredPackage($daysAgo);

    $response = $this->post(route('my-packages.return.store', $package), ['reason' => 'not_wanted']);

    if ($allowed) {
        $response->assertSessionHasNoErrors();
    } else {
        $response->assertSessionHasErrors(['reason' => 'De retourtermijn van 30 dagen is verlopen.']);
    }

    expect(PackageReturn::count())->toBe($allowed ? 1 : 0)
        ->and($package->refresh()->status->code)->toBe($allowed ? 'return_registered' : 'delivered_to_customer');
})->with([
    'delivered today' => [0, true],
    'delivered 30 days ago' => [30, true],
    'delivered 31 days ago' => [31, false],
]);

it('shows the expired term instead of the form', function () {
    [, $package] = receiverWithDeliveredPackage(daysAgo: 45);

    $this->get(route('my-packages.return', $package))
        ->assertSee('De retourtermijn van 30 dagen is verlopen.')
        ->assertDontSee('Retourbon maken');
});

it('accepts a return for a package delivered to the neighbours or already read by billing', function (string $statusCode) {
    [, $package] = receiverWithDeliveredPackage(statusCode: $statusCode);

    $this->post(route('my-packages.return.store', $package), ['reason' => 'not_wanted'])->assertSessionHasNoErrors();

    expect($package->refresh()->status->code)->toBe('return_registered');
})->with(['delivered_to_neighbours', 'read_by_billing', 'completed']);

it('does not register a second return for the same package', function () {
    [, $package] = receiverWithDeliveredPackage();
    $this->post(route('my-packages.return.store', $package), ['reason' => 'not_wanted']);

    $this->post(route('my-packages.return.store', $package), ['reason' => 'damaged'])
        ->assertSessionHasErrors(['reason' => 'Voor dit pakket is al een retour aangemeld.']);

    expect(PackageReturn::count())->toBe(1)
        ->and($package->refresh()->packageReturn->reason)->toBe('not_wanted');
});

it('refuses an invalid reason or a remark that is too long', function (array $data) {
    [, $package] = receiverWithDeliveredPackage();

    $this->post(route('my-packages.return.store', $package), $data)->assertSessionHasErrors();

    expect(PackageReturn::count())->toBe(0)
        ->and($package->refresh()->status->code)->toBe('delivered_to_customer');
})->with([
    'no reason' => [[]],
    'unknown reason' => [['reason' => 'zomaar']],
    'remark too long' => [['reason' => 'other', 'remarks' => str_repeat('a', 256)]],
]);

it('gives no slip when there is no return', function () {
    [, $package] = receiverWithDeliveredPackage();

    $this->get(route('my-packages.return-slip', $package))->assertNotFound();
});

it('does not let a recipient return or see the slip of someone else', function () {
    [, $package] = receiverWithDeliveredPackage();
    $this->post(route('my-packages.return.store', $package), ['reason' => 'not_wanted']);
    $other = User::factory()->withRole(Role::RECIPIENT)->create(['email' => 'ander@example.com']);

    $this->actingAs($other)->withSession(['two_factor_passed' => true]);

    $this->get(route('my-packages.return', $package))->assertForbidden();
    $this->get(route('my-packages.return-slip', $package))->assertForbidden();
    $this->post(route('my-packages.return.store', $package), ['reason' => 'damaged'])->assertForbidden();
});

it('keeps the return screens closed for guests, users without 2FA and other roles', function (string $method, string $url) {
    $url = str_replace('{package}', (string) Package::factory()->create()->id, $url);

    $this->{$method}($url)->assertRedirect('/inloggen');

    $this->actingAs(User::factory()->withRole(Role::RECIPIENT)->create())->{$method}($url)->assertRedirect('/2fa');

    foreach ([Role::SENDER, Role::DC_EMPLOYEE, Role::COURIER] as $role) {
        $this->actingAs(User::factory()->withRole($role)->create())
            ->withSession(['two_factor_passed' => true])
            ->{$method}($url)
            ->assertForbidden();
    }
})->with([
    'return screen' => ['get', '/mijn-pakketten/{package}/retour'],
    'create return' => ['post', '/mijn-pakketten/{package}/retour'],
    'slip' => ['get', '/mijn-pakketten/{package}/retourbon'],
]);

it('lets the dc process the return by scanning the slip, and the courier deliver it to the sender', function () {
    [, $package] = receiverWithDeliveredPackage();
    $this->post(route('my-packages.return.store', $package), ['reason' => 'not_wanted']);
    $token = $package->refresh()->packageReturn->qr_token;

    $this->actingAs(User::factory()->withRole(Role::DC_EMPLOYEE)->create())->withSession(['two_factor_passed' => true]);
    $this->post('/scan', ['code' => $token, 'status' => 'return_received_at_dc'])->assertSessionHasNoErrors();
    expect($package->refresh()->status->code)->toBe('return_received_at_dc');

    $this->post('/scan', ['code' => $token, 'status' => 'return_sent_to_sender'])->assertSessionHasNoErrors();
    expect($package->refresh()->status->code)->toBe('return_sent_to_sender');

    $this->actingAs(User::factory()->withRole(Role::COURIER)->create())->withSession(['two_factor_passed' => true]);
    $this->post('/scan', ['code' => $token, 'status' => 'return_delivered_to_sender'])->assertSessionHasNoErrors();
    expect($package->refresh()->status->code)->toBe('return_delivered_to_sender');
});
