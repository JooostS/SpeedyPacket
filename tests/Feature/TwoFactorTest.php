<?php

use App\Models\Role;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

/**
 * Een gebruiker die de 2FA al heeft gekoppeld, met de leesbare herstelcodes.
 *
 * @return array{User, list<string>}
 */
function userWithTwoFactor(): array
{
    $user = User::factory()->withRole(Role::SENDER)->create();
    $recoveryCodes = app(TwoFactorService::class)->startSetup($user);
    $user->forceFill(['two_factor_confirmed_at' => now()])->save();

    return [$user, $recoveryCodes];
}

it('accepts the current code and rejects a wrong one', function () {
    $service = app(TwoFactorService::class);
    $user = User::factory()->withRole(Role::SENDER)->create();
    $service->startSetup($user);
    $secret = $user->two_factor_secret;

    expect($secret)->toMatch('/^[A-Z2-7]{32}$/')
        ->and($service->verify($user, app(Google2FA::class)->getCurrentOtp($secret)))->toBeTrue()
        ->and($service->verify($user, '000000'))->toBeFalse();
});

it('refuses a code that was already used and the code of the previous 30 seconds (TC-01.5)', function () {
    $service = app(TwoFactorService::class);
    $google = app(Google2FA::class);
    $user = User::factory()->withRole(Role::SENDER)->create();
    $service->startSetup($user);
    $secret = $user->two_factor_secret;

    $previous = $google->oathTotp($secret, $google->getTimestamp() - 1);
    $current = $google->getCurrentOtp($secret);

    expect($service->verify($user, $previous))->toBeFalse()
        ->and($service->verify($user, $current))->toBeTrue()
        ->and($service->verify($user, $current))->toBeFalse();
});

it('sends a guest to the login page', function () {
    $this->get('/2fa')->assertRedirect('/inloggen');
});

it('shows the secret and eight recovery codes the first time, and stores the secret encrypted', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();

    $this->actingAs($user)->get('/2fa')->assertOk()->assertSee('herstelcodes');

    $user->refresh();
    expect($user->two_factor_secret)->not->toBeNull()
        ->and($user->hasTwoFactor())->toBeFalse()
        ->and($user->recoveryCodes)->toHaveCount(8)
        ->and(DB::table('users')->value('two_factor_secret'))->not->toBe($user->two_factor_secret);
});

it('keeps the same recovery codes when the setup page is opened again', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();

    $first = $this->actingAs($user)->get('/2fa')->viewData('recoveryCodes');
    $this->post('/2fa', ['code' => '000000'])->assertSessionHasErrors('code');

    expect($this->get('/2fa')->viewData('recoveryCodes'))->toBe($first);
});

it('does not show the recovery codes of the previous user in this browser', function () {
    [$first, $second] = User::factory()->count(2)->withRole(Role::SENDER)->create();

    $codes = $this->actingAs($first)->get('/2fa')->viewData('recoveryCodes');

    expect($this->actingAs($second)->get('/2fa')->viewData('recoveryCodes'))->not->toBe($codes);
});

it('confirms the setup with a correct first code', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();
    $this->actingAs($user)->get('/2fa');
    $user->refresh();

    $this->post('/2fa', ['code' => app(Google2FA::class)->getCurrentOtp($user->two_factor_secret)])
        ->assertRedirect('/start');

    expect($user->refresh()->hasTwoFactor())->toBeTrue();
    $this->assertTrue(session('two_factor_passed'));
});

it('does not confirm the setup with a wrong code', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();
    $this->actingAs($user)->get('/2fa');

    $this->post('/2fa', ['code' => '000000'])->assertSessionHasErrors('code');

    expect($user->refresh()->hasTwoFactor())->toBeFalse();
    $this->assertNull(session('two_factor_passed'));
});

it('lets a user with 2FA in with a correct code', function () {
    [$user] = userWithTwoFactor();

    $this->actingAs($user)->post('/2fa', ['code' => app(Google2FA::class)->getCurrentOtp($user->two_factor_secret)])
        ->assertRedirect('/start');

    $this->assertTrue(session('two_factor_passed'));
});

it('refuses a wrong code for a user with 2FA', function () {
    [$user] = userWithTwoFactor();

    $this->actingAs($user)->post('/2fa', ['code' => '000000'])->assertSessionHasErrors('code');

    $this->assertNull(session('two_factor_passed'));
});

it('accepts a recovery code once', function () {
    [$user, $recoveryCodes] = userWithTwoFactor();

    $this->actingAs($user)->post('/2fa', ['code' => $recoveryCodes[0]])->assertRedirect('/start');
    $this->assertTrue(session('two_factor_passed'));

    $this->flushSession();

    $this->actingAs($user)->post('/2fa', ['code' => $recoveryCodes[0]])->assertSessionHasErrors('code');
    $this->assertNull(session('two_factor_passed'));
    expect($user->recoveryCodes()->whereNotNull('used_at')->count())->toBe(1);
});

it('does not accept a recovery code during the first setup', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();
    $this->actingAs($user)->get('/2fa');
    $recoveryCode = app(TwoFactorService::class)->startSetup($user)[0];

    $this->post('/2fa', ['code' => $recoveryCode])->assertSessionHasErrors('code');

    expect($user->refresh()->hasTwoFactor())->toBeFalse();
});

it('keeps every screen behind the two_factor middleware closed until 2FA has passed', function () {
    Route::middleware(['web', 'auth', 'two_factor'])->get('/test-protected', fn () => 'ok');
    $user = User::factory()->withRole(Role::SENDER)->create();

    $this->actingAs($user)->get('/test-protected')->assertRedirect('/2fa');

    $this->actingAs($user)->withSession(['two_factor_passed' => true])->get('/test-protected')->assertOk();
});

it('blocks code guessing after five attempts per minute', function () {
    [$user] = userWithTwoFactor();

    foreach (range(1, 5) as $attempt) {
        $this->actingAs($user)->post('/2fa', ['code' => '000000']);
    }

    $this->actingAs($user)->post('/2fa', ['code' => app(Google2FA::class)->getCurrentOtp($user->two_factor_secret)])
        ->assertTooManyRequests();
});

it('does not carry the 2FA of an earlier session over to a new login', function () {
    $user = User::factory()->withRole(Role::SENDER)->create();

    // de vorige gebruiker in deze browser had 2FA doorlopen, maar is niet netjes uitgelogd
    $this->withSession(['two_factor_passed' => true])
        ->post('/inloggen', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/2fa');

    $this->assertNull(session('two_factor_passed'));
    $this->get('/start')->assertRedirect('/2fa');
});

it('requires a code', function () {
    [$user] = userWithTwoFactor();

    $this->actingAs($user)->post('/2fa', ['code' => ''])->assertSessionHasErrors(['code' => 'Vul de code in.']);
});
