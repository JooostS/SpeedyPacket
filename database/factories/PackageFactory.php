<?php

namespace Database\Factories;

use App\Models\Package;
use App\Models\PriceClass;
use App\Models\Province;
use App\Models\Role;
use App\Models\Status;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Een pakket van 2,4 kg en 30 x 20 x 15 cm met status "Aangemeld bij verzender".
 * Gebruikt de referentiedata, dus draai eerst de seeders voor provincies, prijsklassen en statussen.
 *
 * @extends Factory<Package>
 */
class PackageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $priceClass = PriceClass::forPackage(2400, 30);

        return [
            'qr_token' => Str::random(32),
            'sender_id' => User::factory()->withRole(Role::SENDER),
            'recipient_name' => fake()->name(),
            'recipient_email' => fake()->safeEmail(),
            'delivery_street' => fake()->streetName(),
            'delivery_house_number' => (string) fake()->numberBetween(1, 200),
            'delivery_postcode' => fake()->numerify('####').strtoupper(fake()->lexify('??')),
            'delivery_city' => fake()->city(),
            'province_id' => fn () => Province::query()->inRandomOrder()->value('id'),
            'delivery_date' => now()->addDay()->toDateString(),
            'weight_g' => 2400,
            'length_cm' => 30,
            'width_cm' => 20,
            'height_cm' => 15,
            'price_class_id' => $priceClass->id,
            'price' => $priceClass->price,
            'status_id' => Status::withCode('registered_at_sender')->id,
        ];
    }

    /**
     * Zet het pakketnummer ("SP-000124") zodra het id bekend is, net als bij het echte aanmelden.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Package $package) {
            $package->update(['package_number' => sprintf('SP-%06d', $package->id)]);
        });
    }

    /**
     * Zet een pakket op een andere status, bijvoorbeeld 'delivered_to_customer'.
     */
    public function withStatus(string $code): static
    {
        return $this->state(fn () => ['status_id' => Status::withCode($code)->id]);
    }
}
