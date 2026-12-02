<?php

use App\Models\Package;
use App\Models\PriceClass;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PriceClassSeeder;
use Database\Seeders\ProvinceSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Klassen uit de seeder: 2 kg/38 cm € 4,95, 5 kg/60 cm € 6,95, 10 kg/100 cm € 9,95, 20 kg/140 cm € 14,95, 30 kg/175 cm € 22,50
beforeEach(function () {
    $this->seed([RoleSeeder::class, ProvinceSeeder::class, StatusSeeder::class, PriceClassSeeder::class]);

    $admin = User::factory()->withRole(Role::ADMIN)->create();
    $this->actingAs($admin)->withSession(['two_factor_passed' => true]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function classPayload(array $overrides = []): array
{
    return ['name' => 'Pallet', 'max_weight_kg' => '50', 'max_dimension_cm' => '200', 'price' => '30,00', ...$overrides];
}

it('keeps the price table for the admin only', function () {
    $this->actingAs(User::factory()->withRole(Role::DC_COORDINATOR)->create())->withSession(['two_factor_passed' => true]);

    $this->get(route('admin.price-classes.index'))->assertForbidden();
    $this->post(route('admin.price-classes.store'), classPayload())->assertForbidden();
});

it('shows the classes from light to heavy with their price and the number of packages', function () {
    Package::factory()->create(); // 2,4 kg valt in "Klein"

    $this->get(route('admin.price-classes.index'))
        ->assertOk()
        ->assertSeeInOrder(['Brievenbuspakje', 'Klein', 'Medium', 'Groot', 'Extra groot'])
        ->assertSee('€ 22,50');
});

it('adds a class with a decimal comma', function () {
    $this->post(route('admin.price-classes.store'), classPayload(['max_weight_kg' => '3,5', 'max_dimension_cm' => '50', 'price' => '5,95']))
        ->assertRedirect(route('admin.price-classes.index'));

    $class = PriceClass::firstWhere('name', 'Pallet');

    expect($class->max_weight_g)->toBe(3500)->and($class->price)->toBe('5.95');
    expect(PriceClass::forPackage(3000, 45)->name)->toBe('Pallet');
});

it('changes a class and keeps the price of existing packages', function () {
    $package = Package::factory()->create();
    $class = PriceClass::firstWhere('name', 'Klein');
    $oldPrice = $package->price;

    $this->put(route('admin.price-classes.update', $class), classPayload(['name' => 'Klein', 'max_weight_kg' => '5', 'max_dimension_cm' => '60', 'price' => '7,50']))
        ->assertRedirect(route('admin.price-classes.index'));

    expect($class->fresh()->price)->toBe('7.50')
        ->and($package->fresh()->price)->toBe($oldPrice)
        ->and(PriceClass::forPackage(3000, 40)->price)->toBe('7.50');
});

it('refuses classes that overlap or leave a gap and saves nothing', function (array $overrides, string $field, string $message) {
    $before = PriceClass::orderBy('id')->get(['name', 'max_weight_g', 'max_dimension_cm', 'price'])->toArray();

    $this->post(route('admin.price-classes.store'), classPayload($overrides))->assertSessionHasErrors($field);

    expect(session('errors')->first($field))->toContain($message)
        ->and(PriceClass::orderBy('id')->get(['name', 'max_weight_g', 'max_dimension_cm', 'price'])->toArray())->toBe($before);
})->with([
    'heavier but cheaper than the previous' => [['max_weight_kg' => '25', 'max_dimension_cm' => '150', 'price' => '14,00'], 'price', 'Overlap in de tabel'],
    'the next class would cost less' => [['max_weight_kg' => '3', 'max_dimension_cm' => '50', 'price' => '8,00'], 'price', 'Overlap in de tabel'],
    'heavier but smaller than the previous' => [['max_weight_kg' => '25', 'max_dimension_cm' => '100', 'price' => '18,00'], 'max_dimension_cm', 'Gat in de tabel'],
    'same weight as another class' => [['max_weight_kg' => '5', 'max_dimension_cm' => '60', 'price' => '7,00'], 'max_weight_kg', 'Er is al een klasse met dit maximumgewicht.'],
]);

it('validates the fields of a class', function (array $overrides, string $field) {
    $this->post(route('admin.price-classes.store'), classPayload($overrides))->assertSessionHasErrors($field);
})->with([
    'no name' => [['name' => ''], 'name'],
    'zero weight' => [['max_weight_kg' => '0'], 'max_weight_kg'],
    'text as weight' => [['max_weight_kg' => 'zwaar'], 'max_weight_kg'],
    'fraction of a centimetre' => [['max_dimension_cm' => '12,5'], 'max_dimension_cm'],
    'free' => [['price' => '0'], 'price'],
]);

it('deletes an unused class', function () {
    $class = PriceClass::firstWhere('name', 'Extra groot');

    $this->delete(route('admin.price-classes.destroy', $class))->assertRedirect(route('admin.price-classes.index'));

    expect(PriceClass::count())->toBe(4);
});

it('keeps a class that packages use', function () {
    Package::factory()->create();
    $class = PriceClass::firstWhere('name', 'Klein');

    $this->delete(route('admin.price-classes.destroy', $class))->assertSessionHasErrors('price_class');

    expect($class->fresh())->not->toBeNull();
});

it('keeps the last class', function () {
    PriceClass::where('name', '!=', 'Medium')->delete();

    $this->delete(route('admin.price-classes.destroy', PriceClass::first()))->assertSessionHasErrors('price_class');

    expect(PriceClass::count())->toBe(1);
});
