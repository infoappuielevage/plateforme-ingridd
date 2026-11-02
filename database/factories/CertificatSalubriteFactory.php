<?php

namespace Database\Factories;

use App\Models\CertificatSalubrite;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CertificatSalubrite> */
class CertificatSalubriteFactory extends Factory
{
    protected $model = CertificatSalubrite::class;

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
