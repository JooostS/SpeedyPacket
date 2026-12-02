<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'role_id' => Role::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'phone' => fake()->numerify('06########'),
            'street' => fake()->streetName(),
            'house_number' => (string) fake()->numberBetween(1, 200),
            'postcode' => fake()->numerify('####').strtoupper(fake()->lexify('??')),
            'city' => fake()->city(),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Geef de gebruiker een bestaande (of nieuwe) rol op naam, bijvoorbeeld Role::COURIER.
     */
    public function withRole(string $roleName): static
    {
        return $this->state(fn () => [
            'role_id' => Role::firstOrCreate(['name' => $roleName], ['description' => $roleName])->id,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
