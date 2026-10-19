<?php

namespace Database\Factories;

use App\Models\RecetteScolarite;
use App\Models\RecetteScolariteFichier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecetteScolariteFichier> */
class RecetteScolariteFichierFactory extends Factory
{
    protected $model = RecetteScolariteFichier::class;

    public function definition(): array
    {
        return [
            'recette_scolarite_id' => RecetteScolarite::factory(),
            'role' => RecetteScolariteFichier::ROLE_ORANGE_MONEY,
            'numero' => null,
            'libelle' => null,
            'document_id' => null,
        ];
    }
}
