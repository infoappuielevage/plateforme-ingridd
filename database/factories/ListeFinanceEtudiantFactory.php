<?php

namespace Database\Factories;

use App\Models\AnneeAcademique;
use App\Models\ListeFinanceEtudiant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ListeFinanceEtudiant> */
class ListeFinanceEtudiantFactory extends Factory
{
    protected $model = ListeFinanceEtudiant::class;

    public function definition(): array
    {
        return [
            'annee_academique_id' => AnneeAcademique::factory(),
            'created_by' => null,
        ];
    }
}
