<?php

namespace Database\Factories;

use App\Models\CourrierDepart;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CourrierDepart> */
class CourrierDepartFactory extends Factory
{
    protected $model = CourrierDepart::class;

    public function definition(): array
    {
        $dateDepart = fake()->dateTimeBetween('-1 year', 'now');

        return [
            'annee' => (int) $dateDepart->format('Y'),
            'numero_ordre' => (string) fake()->unique()->numberBetween(1, 100000),
            'date_depart' => $dateDepart->format('Y-m-d'),
            'destinataire' => fake()->company(),
            'objet' => fake()->sentence(8),
            'observation' => fake()->optional()->sentence(),
            'created_by' => null,
        ];
    }
}
