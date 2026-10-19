<?php

namespace Database\Factories;

use App\Models\AnneeAcademique;
use App\Models\RecetteScolarite;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecetteScolarite> */
class RecetteScolariteFactory extends Factory
{
    protected $model = RecetteScolarite::class;

    public function definition(): array
    {
        return [
            'annee_academique_id' => AnneeAcademique::factory(),
            'created_by' => null,
        ];
    }
}
