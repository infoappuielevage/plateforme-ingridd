<?php

namespace Database\Factories;

use App\Models\TypePieceEnseignant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TypePieceEnseignant> */
class TypePieceEnseignantFactory extends Factory
{
    protected $model = TypePieceEnseignant::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('PIECE_####')),
            'libelle' => ucfirst(fake()->words(2, true)),
            'ordre' => 0,
            'actif' => true,
        ];
    }
}
