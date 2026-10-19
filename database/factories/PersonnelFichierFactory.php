<?php

namespace Database\Factories;

use App\Models\Personnel;
use App\Models\PersonnelFichier;
use App\Models\TypePiecePersonnel;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PersonnelFichier> */
class PersonnelFichierFactory extends Factory
{
    protected $model = PersonnelFichier::class;

    public function definition(): array
    {
        return [
            'personnel_id' => Personnel::factory(),
            'numero' => fake()->unique()->numberBetween(1, 100000),
            'type_piece_personnel_id' => TypePiecePersonnel::factory(),
            'document_id' => null,
        ];
    }
}
