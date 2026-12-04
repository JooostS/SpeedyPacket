<?php

use App\Mail\UserInvitationMail;
use App\Models\ChangeLog;
use App\Models\Province;
use App\Models\Role;
use App\Models\User;
use App\Services\TwoFactorService;
use Database\Seeders\ProvinceSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed([RoleSeeder::class, ProvinceSeeder::class]));

/**
 * Log een beheerder in die de 2FA doorlopen heeft.
 */
function signInAsAdmin(): User
{
    $admin = User::factory()->withRole(Role::ADMIN)->create();
    test()->actingAs($admin)->withSession(['two_factor_passed' => true]);

    return $admin;
}

/**
 * Geldige invoer voor een nieuwe koerier in Utrecht.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function userPayload(array $overrides = []): array
{
    return [
        'role' => Role::COURIER,
        'province_id' => Province::firstWhere('code', 'UT')->id,
        'name' => 'Nieuwe Koerier',
        'email' => 'nieuw@voorbeeld.nl',
        'phone' => '0612345678',
        'street' => 'Dorpsstraat',
        'house_number' => '4',
        'postcode' => '3511 ax',
        'city' => 'Utrecht',
        ...$overrides,
    ];
}

it('keeps user management for the admin only', function (string $role) {
    $user = User::factory()->withRole($role)->create();

    $this->actingAs($user)->withSession(['two_factor_passed' => true]);

    $this->get(route('admin.users.index'))->assertForbidden();
    $this->post(route('admin.users.store'), userPayload())->assertForbidden();
    expect(User::where('email', 'nieuw@voorbeeld.nl')->exists())->toBeFalse();
})->with([Role::SENDER, Role::RECIPIENT, Role::DC_EMPLOYEE, Role::DC_COORDINATOR, Role::COURIER]);

it('lists all users with their role, 2FA and status and filters on name and role', function () {
    signInAsAdmin();
    User::factory()->withRole(Role::SENDER)->create(['name' => 'Sanne Bakker']);
    User::factory()->withRole(Role::COURIER)->create(['name' => 'Kees Brink', 'is_active' => false]);

    $this->get(route('admin.users.index'))
        ->assertOk()
        ->assertSee('Sanne Bakker')->assertSee('Kees Brink')
        ->assertSee('Gedeactiveerd')->assertSee('Niet ingesteld');

    $this->get(route('admin.users.index', ['q' => 'Sanne']))->assertSee('Sanne Bakker')->assertDontSee('Kees Brink');
    $this->get(route('admin.users.index', ['role' => Role::firstWhere('name', Role::COURIER)->id]))
        ->assertSee('Kees Brink')->assertDontSee('Sanne Bakker');
});

it('filters users on 2FA and status', function () {
    signInAsAdmin();
    User::factory()->withRole(Role::SENDER)->create(['name' => 'Sanne Bakker'])
        ->forceFill(['two_factor_confirmed_at' => now()])->save();
    User::factory()->withRole(Role::COURIER)->create(['name' => 'Kees Brink', 'is_active' => false, 'two_factor_confirmed_at' => null]);

    $this->get(route('admin.users.index', ['two_factor' => 'yes']))->assertSee('Sanne Bakker')->assertDontSee('Kees Brink');
    $this->get(route('admin.users.index', ['two_factor' => 'no']))->assertSee('Kees Brink')->assertDontSee('Sanne Bakker');
    $this->get(route('admin.users.index', ['status' => 'active']))->assertSee('Sanne Bakker')->assertDontSee('Kees Brink');
    $this->get(route('admin.users.index', ['status' => 'inactive']))->assertSee('Kees Brink')->assertDontSee('Sanne Bakker');
});

it('creates an account with a temporary password that must be changed and mails the invitation', function () {
    Mail::fake();
    signInAsAdmin();

    $this->post(route('admin.users.store'), userPayload())->assertRedirect();

    $user = User::firstWhere('email', 'nieuw@voorbeeld.nl');

    expect($user->role->name)->toBe(Role::COURIER)
        ->and($user->province->code)->toBe('UT')
        ->and($user->postcode)->toBe('3511AX')
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->is_active)->toBeTrue();

    Mail::assertSent(UserInvitationMail::class, fn (UserInvitationMail $mail) => $mail->hasTo('nieuw@voorbeeld.nl')
        && Hash::check($mail->temporaryPassword, $user->password));
});

it('validates a new account with the messages of the functional design', function (array $overrides, string $field, string $message) {
    Mail::fake();
    signInAsAdmin();
    User::factory()->withRole(Role::SENDER)->create(['email' => 'bezet@voorbeeld.nl']);

    $this->post(route('admin.users.store'), userPayload($overrides))->assertSessionHasErrors([$field => $message]);

    expect(User::count())->toBe(2);
    Mail::assertNothingSent();
})->with([
    'courier without a rayon' => [['province_id' => ''], 'province_id', 'Kies het rayon (provincie) van de koerier.'],
    'sender without a company' => [['role' => Role::SENDER, 'company_name' => ''], 'company_name', 'Vul de bedrijfsnaam van de verzender in.'],
    'unknown role' => [['role' => 'baas'], 'role', 'Kies een rol.'],
    'email in use' => [['email' => 'bezet@voorbeeld.nl'], 'email', 'Dit e-mailadres is al in gebruik.'],
    'bad postcode' => [['postcode' => '0123 AB'], 'postcode', 'Postcode heeft het formaat 1234 AB.'],
]);

it('changes data and role, drops the rayon of a former courier and logs who changed what', function () {
    $admin = signInAsAdmin();
    $courier = User::factory()->withRole(Role::COURIER)->create(['province_id' => Province::firstWhere('code', 'UT')->id, 'name' => 'Kees Brink']);

    $this->put(route('admin.users.update', $courier), userPayload([
        'role' => Role::DC_EMPLOYEE, 'province_id' => '', 'name' => 'Kees van Brink', 'email' => $courier->email,
    ]))->assertRedirect(route('admin.users.show', $courier));

    $courier->refresh();

    expect($courier->name)->toBe('Kees van Brink')
        ->and($courier->role->name)->toBe(Role::DC_EMPLOYEE)
        ->and($courier->province_id)->toBeNull();

    $logged = ChangeLog::where('subject_type', 'user')->where('subject_id', $courier->id)->get()->keyBy('field');

    expect($logged->keys()->all())->toContain('name', 'role_id', 'province_id')
        ->and($logged['name']->old_value)->toBe('Kees Brink')
        ->and($logged['name']->new_value)->toBe('Kees van Brink')
        ->and($logged['name']->user_id)->toBe($admin->id);

    $this->get(route('admin.users.show', $courier))->assertSee('Kees van Brink')->assertSee('Utrecht')->assertSee('DC-medewerker');
});

it('does not let the admin change their own role', function () {
    $admin = signInAsAdmin();

    $this->put(route('admin.users.update', $admin), userPayload(['role' => Role::SENDER, 'company_name' => 'X', 'email' => $admin->email]))
        ->assertSessionHasErrors('role');

    expect($admin->fresh()->hasRole(Role::ADMIN))->toBeTrue()
        ->and(ChangeLog::count())->toBe(0);
});

it('resets 2FA so the user links again at the next login and ends their sessions', function () {
    config(['session.driver' => 'database']);
    $admin = signInAsAdmin();
    $user = User::factory()->withRole(Role::SENDER)->create();
    app(TwoFactorService::class)->startSetup($user);
    $user->forceFill(['two_factor_confirmed_at' => now()])->save();
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time()]);

    $this->post(route('admin.users.two-factor-reset', $user))->assertRedirect();

    $user->refresh();

    expect($user->hasTwoFactor())->toBeFalse()
        ->and($user->two_factor_secret)->toBeNull()
        ->and($user->recoveryCodes()->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(ChangeLog::firstWhere('field', 'two_factor')->new_value)->toBe('gereset')
        ->and(ChangeLog::firstWhere('field', 'two_factor')->user_id)->toBe($admin->id);
});

it('asks for confirmation, then deactivates and ends the sessions but keeps the data', function () {
    config(['session.driver' => 'database']);
    signInAsAdmin();
    $user = User::factory()->withRole(Role::SENDER)->create(['name' => 'Sanne Bakker']);
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time()]);

    $this->get(route('admin.users.deactivate', $user))->assertOk()->assertSee('Gebruiker deactiveren?')->assertSee('Sanne Bakker');
    expect($user->fresh()->is_active)->toBeTrue();

    $this->post(route('admin.users.deactivate.store', $user))->assertRedirect(route('admin.users.show', $user));

    expect($user->fresh()->is_active)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(ChangeLog::firstWhere('field', 'is_active')->new_value)->toBe('gedeactiveerd');

    $this->get(route('admin.users.show', $user))->assertSee('Gedeactiveerd');
});

it('activates a deactivated user again and logs it', function () {
    signInAsAdmin();
    $user = User::factory()->withRole(Role::SENDER)->create(['is_active' => false]);

    $this->get(route('admin.users.show', $user))->assertSee(route('admin.users.activate', $user));
    $this->post(route('admin.users.activate', $user))->assertRedirect(route('admin.users.show', $user));

    expect($user->fresh()->is_active)->toBeTrue()
        ->and(ChangeLog::firstWhere('field', 'is_active')->new_value)->toBe('actief');
});

it('refuses to deactivate the last admin but not another admin', function () {
    $admin = signInAsAdmin();

    $this->from(route('admin.users.deactivate', $admin))->post(route('admin.users.deactivate.store', $admin))
        ->assertRedirect(route('admin.users.deactivate', $admin))
        ->assertSessionHasErrors('user');
    expect($admin->fresh()->is_active)->toBeTrue();

    $other = User::factory()->withRole(Role::ADMIN)->create();
    $this->post(route('admin.users.deactivate.store', $other))->assertRedirect();
    expect($other->fresh()->is_active)->toBeFalse();
});
