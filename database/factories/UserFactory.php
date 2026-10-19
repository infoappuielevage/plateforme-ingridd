<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => User::ROLE_CONSULTATION,
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => User::ROLE_ADMIN]);
    }

    public function gestionnaire(): static
    {
        return $this->state(fn () => ['role' => User::ROLE_GESTIONNAIRE]);
    }

    /** Voir App\Models\User::ROLE_ENSEIGNANT — compte restreint à l'espace personnel (module Ressources humaines). */
    public function enseignant(): static
    {
        return $this->state(fn () => ['role' => User::ROLE_ENSEIGNANT]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }
}
