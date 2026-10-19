<?php

namespace Database\Factories;

use App\Models\Filiere;
use App\Models\Niveau;
use App\Models\Programme;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Programme> */
class ProgrammeFactory extends Factory
{
    protected $model = Programme::class;

    public function definition(): array
    {
        return [
            'niveau_id' => Niveau::factory(),
            'filiere_id' => Filiere::factory(),
            'libelle' => null,
            'ordre' => fake()->numberBetween(0, 50),
            'actif' => true,
        ];
    }
}
