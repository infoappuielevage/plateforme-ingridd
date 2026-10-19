<?php

namespace Database\Factories;

use App\Models\EtatFinancier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EtatFinancier> */
class EtatFinancierFactory extends Factory
{
    protected $model = EtatFinancier::class;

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
