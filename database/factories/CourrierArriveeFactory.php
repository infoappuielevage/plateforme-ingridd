<?php

namespace Database\Factories;

use App\Models\CourrierArrivee;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<CourrierArrivee> */
class CourrierArriveeFactory extends Factory
{
    protected $model = CourrierArrivee::class;

    public function definition(): array
    {
        $dateArrivee = fake()->dateTimeBetween('-1 year', 'now');

        return [
            'annee' => (int) $dateArrivee->format('Y'),
            'date_arrivee' => $dateArrivee->format('Y-m-d'),
            'date_correspondance' => fake()->dateTimeBetween('-1 year', $dateArrivee)->format('Y-m-d'),
            'numero_correspondance' => Str::upper(fake()->bothify('REF-####-??')),
            'expediteur' => fake()->company(),
            'objet' => fake()->sentence(8),
            'service_destination' => fake()->randomElement(['Direction générale', 'Secrétariat', 'Scolarité', 'Ressources humaines', 'Comptabilité']),
            'created_by' => null,
        ];
    }
}
