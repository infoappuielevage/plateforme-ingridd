<?php

namespace Database\Factories;

use App\Models\ListeFinanceEtudiant;
use App\Models\ListeFinanceEtudiantFichier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ListeFinanceEtudiantFichier> */
class ListeFinanceEtudiantFichierFactory extends Factory
{
    protected $model = ListeFinanceEtudiantFichier::class;

    public function definition(): array
    {
        return [
            'liste_finance_etudiant_id' => ListeFinanceEtudiant::factory(),
            'numero' => 1,
            'libelle' => null,
            'document_id' => null,
        ];
    }
}
