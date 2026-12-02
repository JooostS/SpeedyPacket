<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PriceClassSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(PriceClassSeeder::class));

// Klassen uit de seeder: 2 kg/38 cm € 4,95, 5 kg/60 cm € 6,95, 10 kg/100 cm € 9,95, 20 kg/140 cm € 14,95, 30 kg/175 cm € 22,50

it('welcomes a visitor with the journey of a package and the public price table', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Van uw magazijn tot de deurmat.')
        ->assertSeeInOrder(['Verzender', 'Distributiecentrum', 'Provincie', 'Koerier', 'Voordeur'])
        ->assertSee('Brievenbuspakje')->assertSee('€ 22,50')
        ->assertSee('Inloggen')->assertSee('Account aanmaken')
        ->assertDontSee('LVS');
});

it('sends a logged in user on to their overview instead of asking to log in', function () {
    $this->actingAs(User::factory()->withRole(Role::SENDER)->create())->withSession(['two_factor_passed' => true])
        ->get('/')
        ->assertOk()
        ->assertSee('Naar uw overzicht')
        ->assertDontSee('Account aanmaken');
});

it('quotes the cheapest class a package fits in', function (string $weight, string $longest, string $class, string $price) {
    $this->get('/?weight_kg='.urlencode($weight).'&longest_cm='.$longest)
        ->assertOk()
        ->assertSee('Uw pakket valt in klasse')
        ->assertSeeInOrder([$class, $price]);
})->with([
    'a light small package' => ['0,8', '25', 'Brievenbuspakje', '€ 4,95'],
    'a decimal comma' => ['2,4', '30', 'Klein', '€ 6,95'],
    'light but long' => ['1', '50', 'Klein', '€ 6,95'],
    'the limit of a class' => ['5', '60', 'Klein', '€ 6,95'],
    'the biggest class' => ['30', '175', 'Extra groot', '€ 22,50'],
]);

it('says when a package is too heavy or too big and what the limit is', function (string $weight, string $longest) {
    $this->get('/?weight_kg='.$weight.'&longest_cm='.$longest)
        ->assertOk()
        ->assertSee('Dat is te zwaar of te groot voor onze klassen')
        ->assertSee('30 kg wegen en 175 cm lang');
})->with([
    'too heavy' => ['31', '50'],
    'too long' => ['5', '176'],
]);

it('asks for the missing field and sends the visitor back to the calculator', function (string $query, string $field) {
    $this->get('/?'.$query)->assertRedirect('/#prijzen')->assertSessionHasErrors($field);
})->with([
    'weight without length' => ['weight_kg=2', 'longest_cm'],
    'length without weight' => ['longest_cm=30', 'weight_kg'],
    'zero weight' => ['weight_kg=0&longest_cm=30', 'weight_kg'],
    'text as weight' => ['weight_kg=zwaar&longest_cm=30', 'weight_kg'],
    'a fraction of a centimetre' => ['weight_kg=2&longest_cm=12.5', 'longest_cm'],
]);

it('shows no quote without input', function () {
    $this->get('/')->assertDontSee('Uw pakket valt in klasse')->assertDontSee('Dat is te zwaar');
});
