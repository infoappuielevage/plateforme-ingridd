<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Bascule du grade de l'enseignant, texte libre réservé à l'administration
 * (voir 2026_10_29_000001_add_grade_et_modules_to_enseignants_table.php) vers
 * une liste déroulante — demande explicite du client : "pour le grade,
 * mettre en place une liste déroulante et permettre à l'enseignant de
 * sélectionner son grade". Revient donc aussi sur l'exclusion de `grade` du
 * formulaire "Mon profil" (voir App\Http\Controllers\Portail\
 * PortailController::profilMettreAJour()) : un grade reste modifiable par
 * l'administration (correction), mais l'enseignant peut désormais le
 * choisir lui-même dans la liste de App\Models\Grade (voir
 * 2026_10_30_000001_create_grades_table.php/GradeSeeder).
 *
 * `grade_id` en `restrictOnDelete()` (comme niveau_id/filiere_id sur
 * etudiant_inscriptions) : un grade encore utilisé par au moins un
 * enseignant ne peut pas être mis à la corbeille (voir
 * ReferentielController::encoreUtilise(), 'tables_referencees' => ['enseignants']).
 *
 * Correspondance rétroactive (best-effort) : une fiche déjà renseignée avec
 * l'ancien texte libre (ex. "Maître de conférences") est rattachée au grade
 * du référentiel dont le libellé correspond EXACTEMENT (en ignorant la
 * casse/les espaces superflus) — correspond aux cinq libellés de départ de
 * GradeSeeder. Une valeur qui ne correspond à aucun grade du référentiel
 * (faute de frappe, grade propre à INGRIDD non prévu dans la liste de
 * départ...) reste simplement NULL : rien n'est perdu (voir down(), qui
 * restitue le texte original le cas échéant), à l'administrateur de
 * rattacher la fiche au bon grade depuis le formulaire ensuite.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('enseignants', 'grade_id')) {
            Schema::table('enseignants', function (Blueprint $table) {
                $table->foreignId('grade_id')->nullable()->after('specialite')->constrained('grades')->restrictOnDelete();
            });
        }

        if (Schema::hasColumn('enseignants', 'grade')) {
            $grades = DB::table('grades')->pluck('id', 'libelle');
            $gradesParLibelleNormalise = [];
            foreach ($grades as $libelle => $id) {
                $gradesParLibelleNormalise[Str::lower(trim($libelle))] = $id;
            }

            DB::table('enseignants')->whereNotNull('grade')->orderBy('id')->get(['id', 'grade'])->each(function ($enseignant) use ($gradesParLibelleNormalise) {
                $gradeId = $gradesParLibelleNormalise[Str::lower(trim($enseignant->grade))] ?? null;

                if ($gradeId) {
                    DB::table('enseignants')->where('id', $enseignant->id)->update(['grade_id' => $gradeId]);
                }
            });

            Schema::table('enseignants', function (Blueprint $table) {
                $table->dropColumn('grade');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('enseignants', 'grade')) {
            Schema::table('enseignants', function (Blueprint $table) {
                $table->string('grade', 150)->nullable()->after('specialite');
            });
        }

        if (Schema::hasColumn('enseignants', 'grade_id')) {
            DB::table('enseignants')
                ->join('grades', 'grades.id', '=', 'enseignants.grade_id')
                ->whereNotNull('enseignants.grade_id')
                ->orderBy('enseignants.id')
                ->get(['enseignants.id as enseignant_id', 'grades.libelle'])
                ->each(function ($ligne) {
                    DB::table('enseignants')->where('id', $ligne->enseignant_id)->update(['grade' => $ligne->libelle]);
                });

            Schema::table('enseignants', function (Blueprint $table) {
                $table->dropConstrainedForeignId('grade_id');
            });
        }
    }
};
