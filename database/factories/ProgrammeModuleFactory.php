<?php

namespace Database\Factories;

use App\Models\Programme;
use App\Models\ProgrammeModule;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProgrammeModule> */
class ProgrammeModuleFactory extends Factory
{
    protected $model = ProgrammeModule::class;

    public function definition(): array
    {
        return [
            'programme_id' => Programme::factory(),
            'code' => strtoupper(fake()->unique()->lexify('MOD???')),
            'libelle' => ucfirst(fake()->unique()->words(2, true)),
            'ordre' => fake()->numberBetween(0, 50),
            'actif' => true,
        ];
    }
}
