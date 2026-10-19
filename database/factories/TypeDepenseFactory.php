<?php

namespace Database\Factories;

use App\Models\TypeDepense;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TypeDepense> */
class TypeDepenseFactory extends Factory
{
    protected $model = TypeDepense::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('DEPENSE_??##')),
            'libelle' => fake()->words(2, true),
            'ordre' => fake()->numberBetween(0, 20),
            'actif' => true,
        ];
    }
}
