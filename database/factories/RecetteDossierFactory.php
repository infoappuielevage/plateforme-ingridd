<?php

namespace Database\Factories;

use App\Models\AnneeAcademique;
use App\Models\RecetteDossier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecetteDossier> */
class RecetteDossierFactory extends Factory
{
    protected $model = RecetteDossier::class;

    public function definition(): array
    {
        return [
            'annee_academique_id' => AnneeAcademique::factory(),
            'type' => RecetteDossier::TYPE_RETRAIT_DIPLOME,
            'created_by' => null,
        ];
    }
}
