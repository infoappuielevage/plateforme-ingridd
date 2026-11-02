<?php

namespace Database\Factories;

use App\Models\ClassementMesri;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ClassementMesri> */
class ClassementMesriFactory extends Factory
{
    protected $model = ClassementMesri::class;

    public function definition(): array
    {
        return [
            'annee' => fake()->unique()->numberBetween(2000, 2100),
            'document_id' => null,
            'observation' => fake()->optional()->sentence(),
            'created_by' => null,
        ];
    }
}
