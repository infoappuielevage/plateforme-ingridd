<?php

namespace Database\Factories;

use App\Models\RecetteDossier;
use App\Models\RecetteDossierFichier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecetteDossierFichier> */
class RecetteDossierFichierFactory extends Factory
{
    protected $model = RecetteDossierFichier::class;

    public function definition(): array
    {
        return [
            'recette_dossier_id' => RecetteDossier::factory(),
            'numero' => 1,
            'libelle' => null,
            'document_id' => null,
        ];
    }
}
