<?php

namespace Database\Seeders;

use App\Models\Grade;
use Illuminate\Database\Seeder;

/**
 * Liste de départ du référentiel "Grades" (voir le docblock de la migration
 * 2026_10_30_000001_create_grades_table.php) — échelle académique CAMES
 * courante dans l'espace francophone (choix explicite du client : "liste
 * CAMES standard"), librement complétée/réordonnée ensuite depuis
 * Référentiels > Grades si besoin, sans toucher au code.
 *
 * `updateOrCreate(['code' => ...], ...)`, jamais un `delete()` — même
 * principe que TypeDocumentSeeder (voir son docblock) : relancer ce seeder
 * ne duplique jamais une ligne, et un enseignant déjà rattaché à un grade ne
 * perd jamais son rattachement.
 */
class GradeSeeder extends Seeder
{
    public function run(): void
    {
        $grades = [
            ['code' => 'VACATAIRE', 'libelle' => 'Vacataire', 'ordre' => 1],
            ['code' => 'ASSISTANT', 'libelle' => 'Assistant', 'ordre' => 2],
            ['code' => 'MAITRE_ASSISTANT', 'libelle' => 'Maître-assistant', 'ordre' => 3],
            ['code' => 'MAITRE_CONFERENCES', 'libelle' => 'Maître de conférences', 'ordre' => 4],
            ['code' => 'PROFESSEUR_TITULAIRE', 'libelle' => 'Professeur titulaire', 'ordre' => 5],
        ];

        foreach ($grades as $grade) {
            Grade::query()->updateOrCreate(['code' => $grade['code']], $grade);
        }
    }
}
