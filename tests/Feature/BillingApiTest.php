<?php

use App\Models\ApiClient;
use App\Models\BillingReadout;
use App\Models\Package;
use App\Models\Role;
use App\Models\Status;
use App\Models\User;
use App\Services\StatusService;
use Database\Seeders\PostcodeRangeSeeder;
use Database\Seeders\PriceClassSeeder;
use Database\Seeders\ProvinceSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StatusSeeder;
use Database\Seeders\StatusTransitionSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed([
    RoleSeeder::class, ProvinceSeeder::class, PostcodeRangeSeeder::class,
    PriceClassSeeder::class, StatusSeeder::class, StatusTransitionSeeder::class,
]));

/**
 * Een API-client met een token. Het token zelf staat nergens in de database, alleen zijn hash.
 *
 * @return array{ApiClient, string}
 */
function billingClient(bool $active = true): array
{
    $token = Str::random(40);
    $client = ApiClient::create(['name' => 'Facturatie', 'token_hash' => hash('sha256', $token), 'is_active' => $active]);

    return [$client, $token];
}

/**
 * Een pakket op de opgegeven status; bij een afgeleverde status staat de aflevering ook in de statuslog.
 */
function packageForBilling(string $statusCode = 'delivered_to_customer'): Package
{
    $sender = User::factory()->withRole(Role::SENDER)->create(['company_name' => 'Bakker Webwinkel B.V.']);
    $package = Package::factory()->for($sender, 'sender')->withStatus($statusCode)->create();

    $package->statusLogs()->create(['status_id' => Status::withCode($statusCode)->id, 'method' => 'scan']);

    return $package;
}

it('delivers only delivered packages that have not been read, with the invoice data', function () {
    [, $token] = billingClient();
    $customer = packageForBilling('delivered_to_customer');
    $neighbours = packageForBilling('delivered_to_neighbours');
    $alreadyRead = packageForBilling('delivered_to_customer');
    BillingReadout::create(['package_id' => $alreadyRead->id, 'api_client_id' => ApiClient::first()->id, 'read_at' => now()]);
    packageForBilling('handed_to_delivery_courier');
    packageForBilling('not_home_back_to_collection_point');
    packageForBilling('completed');

    $response = $this->withToken($token)->getJson('/api/v1/facturatie/pakketten')->assertOk();

    expect($response->json('data.*.package_number'))->toBe([$customer->package_number, $neighbours->package_number]);

    $response->assertJsonPath('data.0.status', 'delivered_to_customer')
        ->assertJsonPath('data.1.status', 'delivered_to_neighbours')
        ->assertJsonPath('data.0.sender.company_name', 'Bakker Webwinkel B.V.')
        ->assertJsonPath('data.0.sender.email', $customer->sender->email)
        ->assertJsonPath('data.0.recipient.name', $customer->recipient_name)
        ->assertJsonPath('data.0.recipient.postcode', $customer->delivery_postcode)
        ->assertJsonPath('data.0.delivery_date', $customer->delivery_date->toDateString())
        ->assertJsonPath('data.0.delivered_at', $customer->deliveredAt()->toIso8601String())
        ->assertJsonPath('data.0.province', $customer->province->name)
        ->assertJsonPath('data.0.weight_g', 2400)
        ->assertJsonPath('data.0.length_cm', 30)
        ->assertJsonPath('data.0.price_class', $customer->priceClass->name)
        ->assertJsonPath('data.0.price', $customer->price);
});

it('does not hand out personal contact data of the recipient', function () {
    [, $token] = billingClient();
    packageForBilling();

    $this->withToken($token)->getJson('/api/v1/facturatie/pakketten')
        ->assertJsonMissingPath('data.0.recipient.email')
        ->assertJsonMissingPath('data.0.recipient.phone')
        ->assertJsonMissingPath('data.0.qr_token');
});

it('returns an empty list when nothing is waiting', function () {
    [, $token] = billingClient();

    $this->withToken($token)->getJson('/api/v1/facturatie/pakketten')->assertOk()->assertExactJson(['data' => []]);
});

it('marks a package as read, sets the status and takes it off the list', function () {
    [$client, $token] = billingClient();
    $package = packageForBilling();
    $other = packageForBilling();

    $this->withToken($token)->postJson("/api/v1/facturatie/pakketten/{$package->package_number}/uitgelezen")
        ->assertOk()
        ->assertJsonPath('data.package_number', $package->package_number)
        ->assertJsonPath('data.status', 'read_by_billing');

    $readout = BillingReadout::firstWhere('package_id', $package->id);
    $log = $package->refresh()->statusLogs()->reorder()->latest('id')->first();

    expect($package->status->code)->toBe('read_by_billing')
        ->and($readout->api_client_id)->toBe($client->id)
        ->and($readout->read_at)->not->toBeNull()
        ->and($readout->isPaid())->toBeFalse()
        ->and($log->method)->toBe('system')
        ->and($log->user_id)->toBeNull();

    $this->withToken($token)->getJson('/api/v1/facturatie/pakketten')
        ->assertJsonPath('data.*.package_number', [$other->package_number]);
});

it('answers 409 when a package is read a second time and keeps one registration', function () {
    [, $token] = billingClient();
    $package = packageForBilling();
    $url = "/api/v1/facturatie/pakketten/{$package->package_number}/uitgelezen";

    $this->withToken($token)->postJson($url)->assertOk();
    $this->withToken($token)->postJson($url)->assertStatus(409)->assertJsonPath('message', 'Dit pakket is al uitgelezen.');
    $this->withToken($token)->postJson($url)->assertStatus(409);

    expect(BillingReadout::where('package_id', $package->id)->count())->toBe(1)
        ->and($package->statusLogs()->count())->toBe(2);
});

it('makes a second registration impossible in the database itself', function () {
    [$client] = billingClient();
    $package = packageForBilling();
    $data = ['package_id' => $package->id, 'api_client_id' => $client->id, 'read_at' => now()];

    BillingReadout::create($data);

    expect(fn () => BillingReadout::create($data))->toThrow(UniqueConstraintViolationException::class);
    expect(BillingReadout::count())->toBe(1);
});

it('answers 409 and registers nothing for a package that is not delivered yet', function (string $statusCode) {
    [, $token] = billingClient();
    $package = packageForBilling($statusCode);

    $this->withToken($token)->postJson("/api/v1/facturatie/pakketten/{$package->package_number}/uitgelezen")->assertStatus(409);

    expect(BillingReadout::count())->toBe(0)
        ->and($package->refresh()->status->code)->toBe($statusCode);
})->with(['handed_to_delivery_courier', 'not_home_back_to_collection_point', 'registered_at_sender', 'return_registered']);

it('rolls everything back when the status change fails', function () {
    [, $token] = billingClient();
    $package = packageForBilling();
    $this->mock(StatusService::class, fn ($mock) => $mock->shouldReceive('set')->andThrow(new RuntimeException('Opslaan mislukt')));

    $this->withToken($token)->postJson("/api/v1/facturatie/pakketten/{$package->package_number}/uitgelezen")->assertServerError();

    expect(BillingReadout::count())->toBe(0)
        ->and($package->refresh()->status->code)->toBe('delivered_to_customer');
});

it('marks a read package as paid and completes it with a timestamp', function () {
    [, $token] = billingClient();
    $package = packageForBilling();
    $this->withToken($token)->postJson("/api/v1/facturatie/pakketten/{$package->package_number}/uitgelezen");

    $this->withToken($token)->postJson("/api/v1/facturatie/pakketten/{$package->package_number}/betaald")
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonStructure(['data' => ['package_number', 'status', 'paid_at']]);

    $readout = BillingReadout::firstWhere('package_id', $package->id);

    expect($package->refresh()->status->code)->toBe('completed')
        ->and($readout->isPaid())->toBeTrue();
});

it('answers 409 and changes nothing when paid is reported for a package that was not read', function () {
    [, $token] = billingClient();
    $package = packageForBilling();

    $this->withToken($token)->postJson("/api/v1/facturatie/pakketten/{$package->package_number}/betaald")->assertStatus(409);

    expect($package->refresh()->status->code)->toBe('delivered_to_customer')
        ->and(BillingReadout::count())->toBe(0);
});

it('answers 409 when paid is reported twice', function () {
    [, $token] = billingClient();
    $package = packageForBilling();
    $this->withToken($token)->postJson("/api/v1/facturatie/pakketten/{$package->package_number}/uitgelezen");
    $this->withToken($token)->postJson("/api/v1/facturatie/pakketten/{$package->package_number}/betaald")->assertOk();
    $paidAt = BillingReadout::first()->paid_at;

    $this->withToken($token)->postJson("/api/v1/facturatie/pakketten/{$package->package_number}/betaald")->assertStatus(409);

    expect(BillingReadout::first()->paid_at->equalTo($paidAt))->toBeTrue();
});

it('answers 404 for an unknown package or a malformed number', function (string $number) {
    [, $token] = billingClient();

    $this->withToken($token)->postJson("/api/v1/facturatie/pakketten/{$number}/uitgelezen")->assertNotFound();
    $this->withToken($token)->postJson("/api/v1/facturatie/pakketten/{$number}/betaald")->assertNotFound();
})->with(['SP-999999', 'SP-12', "SP-1'; DROP TABLE packages;--"]);

it('answers 401 without delivering or changing anything when the token is missing, wrong or expired', function (?string $token) {
    $package = packageForBilling();
    [, $expired] = billingClient(active: false);
    $token = $token === 'EXPIRED' ? $expired : $token;
    $request = fn (string $method, string $url) => ($token === null ? $this : $this->withToken($token))->{$method}($url);

    $request('getJson', '/api/v1/facturatie/pakketten')->assertUnauthorized()->assertJsonMissingPath('data');
    $request('postJson', "/api/v1/facturatie/pakketten/{$package->package_number}/uitgelezen")->assertUnauthorized();
    $request('postJson', "/api/v1/facturatie/pakketten/{$package->package_number}/betaald")->assertUnauthorized();

    expect(BillingReadout::count())->toBe(0)
        ->and($package->refresh()->status->code)->toBe('delivered_to_customer');
})->with([
    'missing' => [null],
    'wrong' => ['dit-is-niet-het-token'],
    'expired' => ['EXPIRED'],
]);

it('does not accept the token as a plain header or query value', function () {
    [, $token] = billingClient();

    $this->getJson('/api/v1/facturatie/pakketten?token='.$token)->assertUnauthorized();
    $this->withHeader('Authorization', $token)->getJson('/api/v1/facturatie/pakketten')->assertUnauthorized();
});

it('keeps only the hash of the token and notes when the client was used', function () {
    [$client, $token] = billingClient();

    expect($client->token_hash)->toBe(hash('sha256', $token))
        ->and($client->token_hash)->not->toContain($token)
        ->and($client->last_used_at)->toBeNull();

    $this->withToken($token)->getJson('/api/v1/facturatie/pakketten');

    expect($client->refresh()->last_used_at)->not->toBeNull();
});

it('is not reachable with a logged in user instead of a token', function () {
    $this->actingAs(User::factory()->withRole(Role::ADMIN)->create())->withSession(['two_factor_passed' => true]);

    $this->getJson('/api/v1/facturatie/pakketten')->assertUnauthorized();
});

it('allows 60 requests per minute and then answers 429', function () {
    [, $token] = billingClient();

    foreach (range(1, 60) as $ignored) {
        $this->withToken($token)->getJson('/api/v1/facturatie/pakketten')->assertOk();
    }

    $this->withToken($token)->getJson('/api/v1/facturatie/pakketten')->assertStatus(429);
});

it('also counts guessed tokens towards the limit', function () {
    foreach (range(1, 60) as $ignored) {
        $this->withToken('geraden')->getJson('/api/v1/facturatie/pakketten')->assertUnauthorized();
    }

    $this->withToken('geraden')->getJson('/api/v1/facturatie/pakketten')->assertStatus(429);
});

it('creates an api client from the command and shows the token once', function () {
    $this->artisan('api-client:create', ['name' => 'Facturatie'])->assertSuccessful();

    $client = ApiClient::firstWhere('name', 'Facturatie');

    expect($client->is_active)->toBeTrue()
        ->and($client->token_hash)->toHaveLength(64);
});
