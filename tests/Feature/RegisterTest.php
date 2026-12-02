<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function registrationData(array $overrides = []): array
{
    $data = [
        'role' => Role::SENDER,
        'name' => 'Webshop Jansen',
        'company_name' => 'Jansen Webshop B.V.',
        'street' => 'Dorpsstraat',
        'house_number' => '12a',
        'postcode' => '1234 ab',
        'city' => 'Utrecht',
        'phone' => '0612345678',
        'email' => 'jansen@example.com',
        'password' => 'geheim-wachtwoord',
        ...$overrides,
    ];

    // het herhaalveld volgt het wachtwoord, tenzij een test het expres anders instelt
    return ['password_confirmation' => $data['password'], ...$data];
}

it('registers a sender, hashes the password and logs them in', function () {
    $this->post('/registreren', registrationData())->assertRedirect('/2fa');

    $user = User::firstWhere('email', 'jansen@example.com');

    expect($user->hasRole(Role::SENDER))->toBeTrue()
        ->and($user->postcode)->toBe('1234AB')
        ->and($user->password)->not->toBe('geheim-wachtwoord');

    $this->assertAuthenticatedAs($user);
});

it('registers a recipient without a company name', function () {
    $this->post('/registreren', registrationData(['role' => Role::RECIPIENT, 'company_name' => null]))
        ->assertRedirect('/2fa');

    expect(User::firstWhere('email', 'jansen@example.com')->hasRole(Role::RECIPIENT))->toBeTrue();
});

it('requires a company name for a sender', function () {
    $this->post('/registreren', registrationData(['company_name' => '']))
        ->assertSessionHasErrors('company_name');
});

it('does not let anyone register as admin or courier', function (string $role) {
    $this->post('/registreren', registrationData(['role' => $role]))
        ->assertSessionHasErrors('role');

    expect(User::count())->toBe(0);
})->with([Role::ADMIN, Role::COURIER, Role::DC_EMPLOYEE, Role::DC_COORDINATOR]);

it('rejects invalid input with the FO messages', function (string $field, string $value, string $message) {
    $this->post('/registreren', registrationData([$field => $value]))
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'postcode starting with 0' => ['postcode', '0123 AB', 'Postcode heeft het formaat 1234 AB.'],
    'postcode without letters' => ['postcode', '1234', 'Postcode heeft het formaat 1234 AB.'],
    'phone too short' => ['phone', '06123', 'Vul een geldig telefoonnummer in.'],
    'house number without digits' => ['house_number', 'abc', 'Vul straat en huisnummer in.'],
    'name too short' => ['name', 'A', 'Vul uw naam in.'],
    'password too short' => ['password', 'kort', 'Kies minimaal 8 tekens.'],
]);

it('does not carry the 2FA of an earlier session over to a new account', function () {
    $this->withSession(['two_factor_passed' => true])
        ->post('/registreren', registrationData())
        ->assertRedirect('/2fa');

    $this->assertNull(session('two_factor_passed'));
    $this->get('/start')->assertRedirect('/2fa');
});

it('requires the repeated password to match', function () {
    $this->post('/registreren', registrationData(['password_confirmation' => 'iets-anders']))
        ->assertSessionHasErrors(['password' => 'De wachtwoorden komen niet overeen.']);

    expect(User::count())->toBe(0);
});

it('accepts a +31 phone number', function () {
    $this->post('/registreren', registrationData(['phone' => '+31 6 12345678']))->assertRedirect('/2fa');
});

it('rejects an email address that is already in use', function () {
    User::factory()->withRole(Role::SENDER)->create(['email' => 'jansen@example.com']);

    $this->post('/registreren', registrationData())
        ->assertSessionHasErrors(['email' => 'Dit e-mailadres is al in gebruik.']);
});
