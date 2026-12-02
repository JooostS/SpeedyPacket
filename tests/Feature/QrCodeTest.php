<?php

use App\Models\DeliveryStop;
use App\Models\Package;
use App\Models\PackageReturn;
use App\Models\Province;
use App\Models\Role;
use App\Models\User;
use App\Services\QrService;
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
 * De QR-afbeeldingen (data-URI's) op een pagina, in de volgorde waarin ze staan.
 *
 * @return list<string>
 */
function qrImagesOn(string $html): array
{
    preg_match_all('/<img src="(data:image\/svg\+xml;base64,[^"]+)" alt="QR-code/', $html, $matches);

    return $matches[1];
}

it('draws a QR code as an SVG image that is the same for the same token and different for another', function () {
    $qr = app(QrService::class);
    $uri = $qr->dataUri('GpEEm8JGvNioWkZYBBluYGPXGb0EkViR');

    expect($uri)->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr($uri, strlen('data:image/svg+xml;base64,'))))->toContain('<svg')
        ->and($qr->dataUri('GpEEm8JGvNioWkZYBBluYGPXGb0EkViR'))->toBe($uri)
        ->and($qr->dataUri('x4Li4Zk8SyHTAVti5qlr2nxL5M8XqMSf'))->not->toBe($uri);
});

it('puts a QR code with only the token of the package on every label', function () {
    $sender = User::factory()->withRole(Role::SENDER)->create();
    $first = Package::factory()->for($sender, 'sender')->create();
    $second = Package::factory()->for($sender, 'sender')->create();

    $this->actingAs($sender)->withSession(['two_factor_passed' => true]);

    $response = $this->get("/labels?pakketten[]={$first->id}&pakketten[]={$second->id}")->assertOk();

    $qr = app(QrService::class);

    // de nieuwste staat bovenaan; elk label heeft de code van zijn eigen token en nergens iets anders
    expect(qrImagesOn($response->getContent()))->toBe([$qr->dataUri($second->qr_token), $qr->dataUri($first->qr_token)]);
    $response->assertDontSee('Plek voor de QR-code');
});

it('puts a QR code with only the return token on the return slip', function () {
    $recipient = User::factory()->withRole(Role::RECIPIENT)->create();
    $package = Package::factory()->withStatus('return_registered')->create(['recipient_email' => $recipient->email]);
    $return = PackageReturn::create([
        'package_id' => $package->id,
        'reported_by_id' => $recipient->id,
        'qr_token' => 'x4Li4Zk8SyHTAVti5qlr2nxL5M8XqMSf',
        'reason' => 'damaged',
        'cost_bearer' => 'to_be_determined',
        'return_deadline' => today()->addDays(25),
    ]);

    $this->actingAs($recipient)->withSession(['two_factor_passed' => true]);

    $images = qrImagesOn($this->get(route('my-packages.return-slip', $package))->assertOk()->getContent());
    $qr = app(QrService::class);

    // de retourbon heeft zijn eigen code, niet die van het verzendlabel
    expect($images)->toBe([$qr->dataUri($return->qr_token)])
        ->and($images[0])->not->toBe($qr->dataUri($package->qr_token));
});

it('lets the DC find a package by scanning the return slip', function () {
    $dc = User::factory()->withRole(Role::DC_EMPLOYEE)->create();
    $package = Package::factory()->withStatus('return_registered')->create();
    PackageReturn::create([
        'package_id' => $package->id,
        'reported_by_id' => User::factory()->withRole(Role::RECIPIENT)->create()->id,
        'qr_token' => 'x4Li4Zk8SyHTAVti5qlr2nxL5M8XqMSf',
        'reason' => 'other',
        'cost_bearer' => 'to_be_determined',
        'return_deadline' => today()->addDays(25),
    ]);

    expect(Package::findByCode('x4Li4Zk8SyHTAVti5qlr2nxL5M8XqMSf')?->is($package))->toBeTrue()
        ->and(Package::findByCode($package->qr_token)?->is($package))->toBeTrue();

    $this->actingAs($dc)->withSession(['two_factor_passed' => true])
        ->post('/scan', ['code' => 'x4Li4Zk8SyHTAVti5qlr2nxL5M8XqMSf'])
        ->assertRedirect(route('scan'));

    // de scan van de retourbon zet het pakket door naar "Retour ontvangen in DC"
    expect($package->fresh()->status->code)->toBe('return_received_at_dc');
});

it('offers the camera on every field where a code is scanned', function (string $role, string $path) {
    $user = User::factory()->withRole($role)->create();
    $this->actingAs($user)->withSession(['two_factor_passed' => true]);

    $this->get($path)->assertOk()->assertSee('data-camera-scan', false);
})->with([
    'DC employee scans' => [Role::DC_EMPLOYEE, '/scan'],
    'coordinator scans' => [Role::DC_COORDINATOR, '/scan'],
    'courier scans' => [Role::COURIER, '/scan'],
    'DC employee types' => [Role::DC_EMPLOYEE, '/handmatig'],
    'coordinator types' => [Role::DC_COORDINATOR, '/handmatig'],
]);

it('offers the camera when a courier scans at delivery and at not at home', function (string $route) {
    $province = Province::firstWhere('code', 'UT');
    $courier = User::factory()->withRole(Role::COURIER)->create(['province_id' => $province->id]);
    Package::factory()->withStatus('handed_to_delivery_courier')->create(['province_id' => $province->id, 'delivery_date' => today()]);

    // het openen van de bezorglijst start de ronde en maakt de stop aan
    $this->actingAs($courier)->withSession(['two_factor_passed' => true])->get('/koerier')->assertOk();

    $this->get(route($route, DeliveryStop::firstOrFail()))->assertOk()->assertSee('data-camera-scan', false);
})->with(['courier.deliver', 'courier.not-home']);
