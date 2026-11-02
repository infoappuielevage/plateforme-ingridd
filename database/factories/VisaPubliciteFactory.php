<?php

namespace Database\Factories;

use App\Models\VisaPublicite;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VisaPublicite> */
class VisaPubliciteFactory extends Factory
{
    protected $model = VisaPublicite::class;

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
