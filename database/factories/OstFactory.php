<?php

namespace Database\Factories;

use App\Models\Ost;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Ost> */
class OstFactory extends Factory
{
    protected $model = Ost::class;

    public function definition(): array
    {
        return [
            'annee' => fake()->unique()->numberBetween(2000, 2100),
            'document_id_visite_medicale' => null,
            'document_id_visite_locaux' => null,
            'observation' => fake()->optional()->sentence(),
            'created_by' => null,
        ];
    }
}
