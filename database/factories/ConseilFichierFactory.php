<?php

namespace Database\Factories;

use App\Models\Conseil;
use App\Models\ConseilFichier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ConseilFichier> */
class ConseilFichierFactory extends Factory
{
    protected $model = ConseilFichier::class;

    public function definition(): array
    {
        return [
            'conseil_id' => Conseil::factory(),
            'role' => ConseilFichier::ROLE_RAPPORT,
            'numero' => null,
            'libelle' => null,
            'document_id' => null,
        ];
    }
}
