<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Distinction "enseignant en poste" / "candidat à une vacation" — demande
 * explicite du client : "pour les enseignants, j'aimerais qu'on puisse
 * distinguer les enseignants qui enseignent actuellement et les enseignants
 * ayant postulé pour des vacations". Un simple champ `statut` (plutôt qu'une
 * table séparée) : même principe que `statut_retrait` sur
 * App\Models\Document — deux valeurs fixes (voir App\Models\Enseignant::STATUTS),
 * filtrable depuis la liste (voir EnseignantController::index()).
 *
 * Défaut `'en_poste'` : toutes les fiches déjà créées avant ce changement
 * sont des enseignants réellement en poste (aucune ne pouvait jusqu'ici être
 * un simple candidat à une vacation, cette distinction n'existait pas
 * encore) — ce défaut reste donc correct rétroactivement, sans action
 * manuelle nécessaire.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->string('statut', 30)->default('en_poste')->after('specialite');
        });
    }

    public function down(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->dropColumn('statut');
        });
    }
};
