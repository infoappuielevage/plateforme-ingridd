<?php

namespace Database\Factories;

use App\Models\AnneeAcademique;
use App\Models\CahierPedagogique;
use App\Models\Filiere;
use App\Models\Niveau;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CahierPedagogique> */
class CahierPedagogiqueFactory extends Factory
{
    protected $model = CahierPedagogique::class;

    public function definition(): array
    {
        return [
            'annee_academique_id' => AnneeAcademique::factory(),
            'niveau_id' => Niveau::factory(),
            'filiere_id' => Filiere::factory(),
            'libelle' => null,
            'ordre' => fake()->numberBetween(0, 50),
            'actif' => true,
        ];
    }
}
