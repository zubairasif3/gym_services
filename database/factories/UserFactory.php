<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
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
        $name = fake()->firstName();
        $surname = fake()->lastName();

        return [
            'name' => $name,
            'surname' => $surname,
            'username' => Str::slug($name.'-'.$surname.'-'.fake()->unique()->numerify('###')),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'user_type' => 2,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_type' => 1,
        ]);
    }

    public function customer(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_type' => 2,
        ]);
    }

    public function professional(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_type' => 3,
            'business_name' => fake()->company(),
        ]);
    }
}
