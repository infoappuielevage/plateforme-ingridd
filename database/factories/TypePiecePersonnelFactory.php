<?php

namespace Database\Factories;

use App\Models\TypePiecePersonnel;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TypePiecePersonnel> */
class TypePiecePersonnelFactory extends Factory
{
    protected $model = TypePiecePersonnel::class;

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
