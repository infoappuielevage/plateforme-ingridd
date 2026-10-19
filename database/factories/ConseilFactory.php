<?php

namespace Database\Factories;

use App\Models\AnneeAcademique;
use App\Models\Conseil;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Conseil> */
class ConseilFactory extends Factory
{
    protected $model = Conseil::class;

    public function definition(): array
    {
        return [
            'type' => Conseil::TYPE_SCIENTIFIQUE,
            'annee_academique_id' => AnneeAcademique::factory(),
            'date_conseil' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'description' => fake()->optional()->sentence(),
            'created_by' => null,
        ];
    }

    /** Conseil d'établissement plutôt que scientifique (valeur par défaut). */
    public function etablissement(): static
    {
        return $this->state(['type' => Conseil::TYPE_ETABLISSEMENT]);
    }
}
