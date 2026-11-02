<?php

namespace Database\Factories;

use App\Models\Assurance;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Assurance> */
class AssuranceFactory extends Factory
{
    protected $model = Assurance::class;

    public function definition(): array
    {
        return [
            'annee' => fake()->unique()->numberBetween(2000, 2100),
            'document_id' => null,
            'observation' => fake()->optional()->sentence(),
            'created_by' => null,
        ];
    }
}
