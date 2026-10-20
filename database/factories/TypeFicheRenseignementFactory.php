<?php

namespace Database\Factories;

use App\Models\TypeFicheRenseignement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TypeFicheRenseignement> */
class TypeFicheRenseignementFactory extends Factory
{
    protected $model = TypeFicheRenseignement::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('FICHE_####')),
            'libelle' => ucfirst(fake()->words(3, true)),
            'lie_a_filiere' => false,
            'ordre' => 0,
            'actif' => true,
        ];
    }
}
