<?php

namespace Database\Factories;

use App\Models\Grade;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Grade> */
class GradeFactory extends Factory
{
    protected $model = Grade::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('GRADE_??????')),
            'libelle' => fake()->unique()->jobTitle(),
            'ordre' => fake()->numberBetween(1, 10),
            'actif' => true,
        ];
    }
}
