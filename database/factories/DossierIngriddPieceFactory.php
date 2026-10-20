<?php

namespace Database\Factories;

use App\Models\DossierIngriddPiece;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DossierIngriddPiece> */
class DossierIngriddPieceFactory extends Factory
{
    protected $model = DossierIngriddPiece::class;

    public function definition(): array
    {
        return [
            'libelle' => ucfirst(fake()->words(3, true)).' de INGRIDD',
            'ordre' => fake()->numberBetween(0, 100),
            'actif' => true,
            'document_id' => null,
        ];
    }
}
