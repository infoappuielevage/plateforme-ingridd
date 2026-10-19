<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référentiel des grades académiques (ex. "Assistant", "Maître de
 * conférences"...) — demande explicite du client : "pour le grade, mettre
 * en place une liste déroulante et permettre à l'enseignant de sélectionner
 * son grade". Revient sur le choix de 2026_10_29_000001_add_grade_et_modules_to_enseignants_table.php
 * (grade en texte libre, réservé à l'administration) — voir le docblock de
 * 2026_10_30_000002_remplacer_grade_texte_par_grade_id_sur_enseignants.php
 * pour le détail de la bascule.
 *
 * MÊME FORME que `niveaux`/`filieres` (code/libellé/ordre/actif) — un
 * référentiel de plus géré par App\Http\Controllers\ReferentielController
 * (voir sa constante DEFINITIONS), administrable depuis Référentiels sans
 * toucher au code, plutôt qu'une liste figée en dur : un grade propre à
 * INGRIDD et non prévu dans la liste de départ (voir GradeSeeder) peut ainsi
 * être ajouté par l'administrateur lui-même.
 *
 * SoftDeletes dès la création (contrairement à `niveaux`/`filieres`, créées
 * avant l'introduction de la corbeille sur les référentiels, voir
 * 2026_09_20_000015_add_soft_deletes_to_referentiels_tables.php) : cette
 * table est neuve, autant la créer directement avec la corbeille plutôt que
 * de refaire une migration séparée juste après.
 *
 * Pas de colonne `documents_count`/relation `documents()` : contrairement à
 * filières/niveaux/années académiques, un grade ne classe jamais un
 * App\Models\Document — son seul usage est `enseignants.grade_id` (voir
 * ReferentielController::encoreUtilise(), adapté pour sauter la vérification
 * `documents()` sur ce référentiel précis, "sans_documents" => true).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('libelle', 150);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grades');
    }
};
