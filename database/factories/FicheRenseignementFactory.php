<?php

namespace Database\Factories;

use App\Models\FicheRenseignement;
use App\Models\TypeFicheRenseignement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FicheRenseignement> */
class FicheRenseignementFactory extends Factory
{
    protected $model = FicheRenseignement::class;

    public function definition(): array
    {
        return [
            'type_fiche_renseignement_id' => TypeFicheRenseignement::factory(),
            'filiere_id' => null,
            'document_id' => null,
        ];
    }
}
