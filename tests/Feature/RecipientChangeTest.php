<?php

use App\Jobs\SendTrackingCodeMail;
use App\Mail\TrackingCodeMail;
use App\Models\ChangeLog;
use App\Models\Package;
use App\Models\PostcodeRange;
use App\Models\Province;
use App\Models\Role;
use App\Models\StorageLocation;
use App\Models\TrackingCode;
use App\Models\User;
use App\Services\PackageService;
use App\Services\TrackingCodeService;
use Database\Seeders\PostcodeRangeSeeder;
use Database\Seeders\PriceClassSeeder;
use Database\Seeders\ProvinceSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StatusSeeder;
use Database\Seeders\StatusTransitionSeeder;
use Database\Seeders\StorageLocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed([
    RoleSeeder::class, ProvinceSeeder::class, PostcodeRangeSeeder::class, StorageLocationSeeder::class,
    PriceClassSeeder::class, StatusSeeder::class, StatusTransitionSeeder::class,
]));

/**
 * Een ontvanger (2FA doorlopen) met één pakket op de opgegeven status, bezorgd in Utrecht.
 *
 * @param  array<string, mixed>  $attributes
 * @return array{User, Package}
 */
function receiverWithPackage(string $statusCode = 'registered_at_sender', array $attributes = []): array
{
    $receiver = User::factory()->withRole(Role::RECIPIENT)->create(['email' => 'lotte@example.com']);
    test()->actingAs($receiver)->withSession(['two_factor_passed' => true]);

    $package = Package::factory()->withStatus($statusCode)->create([
        'recipient_email' => 'lotte@example.com',
        'province_id' => Province::firstWhere('code', 'UT')->id,
        'delivery_street' => 'Dorpsstraat', 'delivery_house_number' => '4',
        'delivery_postcode' => '3542AA', 'delivery_city' => 'Utrecht',
        'delivery_date' => today()->addDay()->toDateString(),
        ...$attributes,
    ]);

    return [$receiver, $package];
}

/**
 * De gegevens van het wijzigformulier; een ander adres in Rotterdam (Zuid-Holland).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, string>
 */
function deliveryData(array $overrides = []): array
{
    return [
        'delivery_date' => today()->addDays(3)->toDateString(),
        'street' => 'Havenweg 20',
        'postcode' => '3011 ef',
        'city' => 'Rotterdam',
        ...$overrides,
    ];
}

it('gives a newly registered package a tracking code and mails it to the recipient', function () {
    Mail::fake();
    $sender = User::factory()->withRole(Role::SENDER)->create();

    $packages = app(PackageService::class)->registerMany($sender, [[
        'recipient_name' => 'M. Bakker', 'recipient_email' => 'bakker@example.com', 'street' => 'Havenweg 20',
        'postcode' => '3011EF', 'city' => 'Rotterdam', 'delivery_date' => today()->addDay()->toDateString(),
        'weight_kg' => '2.4', 'length_cm' => 30, 'width_cm' => 20, 'height_cm' => 15,
    ]]);

    $code = $packages->first()->activeTrackingCode;

    expect($code->code)->toHaveLength(12)
        ->and($code->isValid())->toBeTrue()
        ->and($code->sent_at)->not->toBeNull();

    Mail::assertSent(TrackingCodeMail::class, fn (TrackingCodeMail $mail) => $mail->hasTo('bakker@example.com') && $mail->trackingCode->is($code));
});

it('does not send a code that has expired in the meantime', function () {
    Queue::fake();
    Mail::fake();
    [, $package] = receiverWithPackage();

    $old = app(TrackingCodeService::class)->issue($package);
    app(TrackingCodeService::class)->issue($package);

    (new SendTrackingCodeMail($old))->handle();

    Mail::assertNothingSent();
    expect($old->refresh()->sent_at)->toBeNull();
});

it('shows the current values on the change screen with the three tabs', function () {
    [, $package] = receiverWithPackage();

    $this->get(route('my-packages.edit', $package))
        ->assertOk()
        ->assertSee('Status')->assertSee('Wijzigen')->assertSee('Retour')
        ->assertSee('value="Dorpsstraat 4"', false)
        ->assertSee('value="3542 AA"', false)
        ->assertSee('value="Utrecht"', false)
        ->assertSee('value="'.today()->addDay()->toDateString().'"', false)
        ->assertSee('nieuwe track-and-tracecode');
});

it('saves a new date and address, logs old and new values and gives a new code', function () {
    Mail::fake();
    [$receiver, $package] = receiverWithPackage();
    $oldCode = app(TrackingCodeService::class)->issue($package);

    $this->put(route('my-packages.update', $package), deliveryData())
        ->assertRedirect(route('my-packages.show', $package))
        ->assertSessionHas('flash', 'Uw wijziging is opgeslagen. U krijgt een nieuwe track-and-tracecode per e-mail.');

    $package->refresh();

    expect($package->delivery_street)->toBe('Havenweg')
        ->and($package->delivery_house_number)->toBe('20')
        ->and($package->delivery_postcode)->toBe('3011EF')
        ->and($package->delivery_city)->toBe('Rotterdam')
        ->and($package->delivery_date->toDateString())->toBe(today()->addDays(3)->toDateString())
        ->and($package->province->code)->toBe('ZH');

    // wijzigingslog: wie, welk veld, oude en nieuwe waarde (BR-08)
    $log = ChangeLog::where('subject_id', $package->id)->where('field', 'delivery_street')->first();
    expect($log->user_id)->toBe($receiver->id)
        ->and($log->old_value)->toBe('Dorpsstraat')
        ->and($log->new_value)->toBe('Havenweg')
        ->and(ChangeLog::where('subject_id', $package->id)->pluck('field')->all())
        ->toContain('delivery_date', 'delivery_postcode', 'delivery_city', 'province_id');

    // de oude code is vervallen, de nieuwe is geldig en verstuurd (BR-07)
    expect($oldCode->refresh()->isValid())->toBeFalse()
        ->and($package->activeTrackingCode->code)->not->toBe($oldCode->code)
        ->and($package->trackingCodes)->toHaveCount(2);

    Mail::assertSent(TrackingCodeMail::class, fn (TrackingCodeMail $mail) => $mail->trackingCode->is($package->activeTrackingCode));
});

it('says nothing changed and keeps the code when the values are the same', function () {
    [, $package] = receiverWithPackage();
    $code = app(TrackingCodeService::class)->issue($package);

    $this->put(route('my-packages.update', $package), deliveryData([
        'delivery_date' => $package->delivery_date->toDateString(),
        'street' => 'Dorpsstraat 4', 'postcode' => '3542AA', 'city' => 'Utrecht',
    ]))->assertSessionHas('flash', 'Er is niets gewijzigd.');

    expect($code->refresh()->isValid())->toBeTrue()
        ->and($package->trackingCodes)->toHaveCount(1)
        ->and(ChangeLog::count())->toBe(0);
});

it('refuses invalid input with the messages from the functional design and saves nothing', function (array $overrides, string $field, string $message) {
    [, $package] = receiverWithPackage();

    $this->put(route('my-packages.update', $package), deliveryData($overrides))->assertSessionHasErrors([$field => $message]);

    expect($package->refresh()->delivery_street)->toBe('Dorpsstraat')
        ->and(ChangeLog::count())->toBe(0);
})->with([
    'date in the past' => [['delivery_date' => '2020-01-01'], 'delivery_date', 'Kies een datum vanaf vandaag.'],
    'no date' => [['delivery_date' => ''], 'delivery_date', 'Kies een datum vanaf vandaag.'],
    'no house number' => [['street' => 'Havenweg'], 'street', 'Vul straat en huisnummer in.'],
    'postcode starting with 0' => [['postcode' => '0123AB'], 'postcode', 'Postcode heeft het formaat 1234 AB.'],
    'postcode without letters' => [['postcode' => '3011'], 'postcode', 'Postcode heeft het formaat 1234 AB.'],
    'no city' => [['city' => ''], 'city', 'Vul de woonplaats in.'],
]);

it('refuses a postcode outside the delivery area', function () {
    [, $package] = receiverWithPackage();
    PostcodeRange::query()->delete();

    $this->put(route('my-packages.update', $package), deliveryData())
        ->assertSessionHasErrors(['postcode' => 'Wij bezorgen niet in dit postcodegebied.']);

    expect($package->refresh()->delivery_street)->toBe('Dorpsstraat');
});

it('allows changing until the package is with the delivery courier, and after "not at home"', function (string $statusCode, bool $allowed) {
    [, $package] = receiverWithPackage($statusCode);

    $this->get(route('my-packages.edit', $package))->{$allowed ? 'assertSee' : 'assertDontSee'}('name="street"', false);

    $this->put(route('my-packages.update', $package), deliveryData());

    expect($package->refresh()->delivery_street)->toBe($allowed ? 'Havenweg' : 'Dorpsstraat');
})->with([
    'ordered' => ['ordered', true],
    'at the sender' => ['sender_packing', true],
    'at the dc' => ['ready_at_dc', true],
    'ready for the courier' => ['ready_for_courier', true],
    'not at home' => ['not_home_back_to_collection_point', true],
    'with the delivery courier' => ['handed_to_delivery_courier', false],
    'delivered' => ['delivered_to_customer', false],
    'delivered to the neighbours' => ['delivered_to_neighbours', false],
    'returned' => ['return_registered', false],
]);

it('explains why changing is no longer possible', function () {
    [, $package] = receiverWithPackage('handed_to_delivery_courier');

    $this->get(route('my-packages.edit', $package))->assertSee('Wijzigen is niet meer mogelijk.');
    $this->put(route('my-packages.update', $package), deliveryData())
        ->assertSessionHasErrors(['delivery_date' => 'Dit pakket is al in bezorging of afgeleverd. Wijzigen is niet meer mogelijk.']);
});

it('only changes date and address, nothing else', function () {
    [, $package] = receiverWithPackage();
    $weight = $package->weight_g;

    $this->put(route('my-packages.update', $package), deliveryData() + [
        'recipient_name' => 'Een ander', 'recipient_email' => 'ander@example.com', 'weight_g' => 99999, 'status_id' => 1, 'price' => 0,
    ]);

    $package->refresh();

    expect($package->recipient_name)->not->toBe('Een ander')
        ->and($package->recipient_email)->toBe('lotte@example.com')
        ->and($package->weight_g)->toBe($weight)
        ->and($package->status->code)->toBe('registered_at_sender');
});

it('gives a package in the dc a spot in the new province and frees the old one', function () {
    [, $package] = receiverWithPackage('ready_at_dc');
    $old = StorageLocation::firstWhere('label', 'UT-01');
    $package->update(['storage_location_id' => $old->id]);

    $this->put(route('my-packages.update', $package), deliveryData())->assertSessionHasNoErrors();

    $package->refresh();

    expect($package->storageLocation->province->code)->toBe('ZH')
        ->and($old->package()->exists())->toBeFalse();
});

it('refuses the change and saves nothing when the new province has no free spot', function () {
    [, $package] = receiverWithPackage('ready_at_dc');
    $old = StorageLocation::firstWhere('label', 'UT-01');
    $package->update(['storage_location_id' => $old->id]);
    $zuidHolland = Province::firstWhere('code', 'ZH');
    StorageLocation::where('province_id', $zuidHolland->id)->each(
        fn (StorageLocation $spot) => Package::factory()->withStatus('ready_at_dc')->create(['province_id' => $zuidHolland->id, 'storage_location_id' => $spot->id])
    );

    $this->put(route('my-packages.update', $package), deliveryData())
        ->assertSessionHasErrors(['postcode' => 'Er is geen vrije opslagplek in Zuid-Holland.']);

    $package->refresh();

    expect($package->delivery_street)->toBe('Dorpsstraat')
        ->and($package->storage_location_id)->toBe($old->id)
        ->and(ChangeLog::count())->toBe(0)
        ->and(TrackingCode::count())->toBe(0);
});

it('does not let a recipient change the package of someone else', function () {
    [, $package] = receiverWithPackage();
    $other = User::factory()->withRole(Role::RECIPIENT)->create(['email' => 'ander@example.com']);

    $this->actingAs($other)->withSession(['two_factor_passed' => true]);

    $this->get(route('my-packages.edit', $package))->assertForbidden();
    $this->put(route('my-packages.update', $package), deliveryData())->assertForbidden();

    expect($package->refresh()->delivery_street)->toBe('Dorpsstraat');
});

it('keeps the change screens closed for guests, users without 2FA and other roles', function (string $method, string $url) {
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
    'change screen' => ['get', '/mijn-pakketten/{package}/wijzigen'],
    'save' => ['put', '/mijn-pakketten/{package}'],
    'tracking code' => ['post', '/mijn-pakketten/code'],
]);

it('shows the active code on the package and in the list', function () {
    [, $package] = receiverWithPackage();
    $code = app(TrackingCodeService::class)->issue($package);

    $this->get(route('my-packages.show', $package))->assertSee($code->code);
    $this->get('/mijn-pakketten')->assertSee($code->code);

    $new = app(TrackingCodeService::class)->issue($package);

    $this->get(route('my-packages.show', $package))->assertSee($new->code)->assertDontSee($code->code);
});

it('finds a package by its code, also in lowercase', function () {
    [, $package] = receiverWithPackage();
    $code = app(TrackingCodeService::class)->issue($package);

    $this->post(route('my-packages.code'), ['code' => $code->code])->assertRedirect(route('my-packages.show', $package));
    $this->post(route('my-packages.code'), ['code' => strtolower($code->code)])->assertRedirect(route('my-packages.show', $package));
});

it('points to the latest code when the code has expired', function () {
    [, $package] = receiverWithPackage();
    $old = app(TrackingCodeService::class)->issue($package);
    app(TrackingCodeService::class)->issue($package);

    $this->post(route('my-packages.code'), ['code' => $old->code])
        ->assertSessionHasErrors(['code' => 'Deze code is vervallen. Gebruik de laatste code in uw e-mail.']);
});

it('says unknown code for a wrong code or the code of another recipient', function (string $code) {
    [, $package] = receiverWithPackage();
    $other = Package::factory()->create(['recipient_email' => 'ander@example.com']);
    $otherCode = app(TrackingCodeService::class)->issue($other);

    $this->post(route('my-packages.code'), ['code' => $code === 'OTHER' ? $otherCode->code : $code])
        ->assertSessionHasErrors(['code' => 'Onbekende code.']);
})->with(['OTHER', 'ABCDEFGHIJKL', 'te kort', '', "x'; DROP TABLE packages;--"]);
