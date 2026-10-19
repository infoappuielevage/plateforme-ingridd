<?php

namespace Database\Factories;

use App\Models\AnneeAcademique;
use App\Models\Depense;
use App\Models\TypeDepense;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Depense> */
class DepenseFactory extends Factory
{
    protected $model = Depense::class;

    public function definition(): array
    {
        return [
            'annee_academique_id' => AnneeAcademique::factory(),
            'type_depense_id' => TypeDepense::factory(),
            'bordereau_document_id' => null,
            'excel_document_id' => null,
            'created_by' => null,
        ];
    }
}
