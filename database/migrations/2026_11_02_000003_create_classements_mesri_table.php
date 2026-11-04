<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Classement du MESRI — nouveau menu "annuel" (demande explicite du client,
 * "comme pour la gestion des états financiers, j'ai besoin d'un menu pour la
 * Gestion Classement du MESRI qui est par année"), STRICTEMENT LE MÊME
 * PRINCIPE que etats_financiers (voir le docblock de la migration
 * 2026_10_17_000001_create_etats_financiers_table.php et de
 * App\Http\Controllers\ClassementMesriController) : un enregistrement = une
 * année civile + un fichier déposé (un vrai App\Models\Document) +
 * observation, `annee` en entier libre (unsignedSmallInteger), SoftDeletes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classements_mesri', function (Blueprint $table) {
            $table->id();
            // BUG CORRIGÉ ICI : `unique()` brut bloquait aussi la recréation
            // d'un enregistrement dont l'ancien est seulement À LA CORBEILLE
            // (SoftDeletes ne retire pas la ligne de la table) — alors que
            // l'écran présente la mise à la corbeille comme réversible et
            // courante. La contrainte d'unicité "hors corbeille" est
            // désormais portée UNIQUEMENT par la validation applicative
            // (Rule::unique(...)->where(fn ($q) => $q->whereNull('deleted_at')),
            // voir App\Http\Controllers\ClassementMesriController::valider()) :
            // MySQL (connexion de production, voir .env) ne supporte pas les
            // index uniques partiels, impossible de reproduire la même
            // garantie au niveau SQL sans elle.
            $table->unsignedSmallInteger('annee');
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('observation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classements_mesri');
    }
};
