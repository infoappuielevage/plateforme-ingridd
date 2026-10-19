<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Document INGRIDD" (voir le docblock de 2026_10_29_000004_create_statistiques_ingridd_table.php
 * pour le contexte général) — quatrième volet, les curricula, ET support
 * commun du cinquième (syllabus, voir 2026_10_29_000008_create_programme_modules_table.php) :
 * un "programme" = la combinaison d'UN niveau ET d'UNE filière (ex. "Licence
 * 1, filière EGEO" — exemple donné par le client), CRÉÉE EXPLICITEMENT par
 * l'administration plutôt que générée automatiquement pour TOUTES les
 * combinaisons niveau × filière possibles — demande explicite du client
 * (confirmée en amont) : une filière n'existe pas forcément à tous les
 * niveaux, inutile de faire apparaître des programmes qui n'existent pas
 * réellement à INGRIDD. Voir App\Models\Programme/App\Http\Controllers\ProgrammeController.
 *
 * `curriculum_document_id` directement sur cette table plutôt qu'une table
 * de "case" à part (contrairement à App\Models\PvSoutenanceFichier) : UN SEUL
 * fichier par programme, jamais répété — même principe que
 * 2026_10_29_000005_create_rapports_ingridd_table.php.
 *
 * `SoftDeletes` : référentiel administrable comme les autres (Filières,
 * Niveaux...), avec sa propre corbeille (voir App\Http\Controllers\
 * ProgrammeController::destroy(), même garde-fou "encore utilisé" que
 * App\Http\Controllers\TypePieceEtudiantController::destroy() — un
 * curriculum déjà déposé, ou un module avec syllabus déjà déposé, empêche la
 * mise à la corbeille).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programmes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('niveau_id')->constrained('niveaux')->restrictOnDelete();
            $table->foreignId('filiere_id')->constrained('filieres')->restrictOnDelete();
            // Facultatif : repli automatique sur "{niveau} — {filière}" si
            // vide (voir App\Models\Programme::libelleAffiche()) — permet
            // malgré tout un intitulé personnalisé (ex. un nom de parcours).
            $table->string('libelle', 150)->nullable();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->foreignId('curriculum_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['niveau_id', 'filiere_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programmes');
    }
};
