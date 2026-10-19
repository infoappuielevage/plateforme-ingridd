<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Document INGRIDD" (voir le docblock de 2026_10_29_000004_create_statistiques_ingridd_table.php
 * pour le contexte général) — cinquième et dernier volet, les syllabus :
 * chaque App\Models\Programme (niveau + filière, voir 2026_10_29_000007_create_programmes_table.php)
 * a SA PROPRE liste de modules, chaque module son syllabus — demande
 * explicite du client ("chaque filière et chaque niveau aura sa liste de
 * module et chaque module son syllabus... si un jour d'autre filière
 * s'ajoute on puisse les intégrer avec la liste de leur module").
 *
 * Contrairement aux "cases" fixes des autres volets (nombre connu à l'avance
 * : une par année/par programme), la liste de modules d'un programme est
 * OUVERTE — ajoutée/retirée librement depuis l'écran "Syllabus" (voir
 * App\Http\Controllers\SyllabusController), aucune liste de référence ne la
 * limite : un vrai CRUD plutôt qu'une simple case à remplir.
 *
 * `cascadeOnDelete()` sur `programme_id` : un module n'a aucun sens sans son
 * programme (même principe que App\Models\PvSoutenanceFichier vis-à-vis de
 * App\Models\PvSoutenance) — mais seule la suppression DÉFINITIVE du
 * programme (jamais sa simple mise à la corbeille, qui ne déclenche aucune
 * contrainte SQL) entraîne cette cascade, voir ProgrammeController::
 * forceDestroy().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programme_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programme_id')->constrained('programmes')->cascadeOnDelete();
            $table->string('code', 50)->nullable();
            $table->string('libelle', 150);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->foreignId('syllabus_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['programme_id', 'libelle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programme_modules');
    }
};
