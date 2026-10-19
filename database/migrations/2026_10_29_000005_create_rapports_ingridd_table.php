<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Document INGRIDD" (voir le docblock de 2026_10_29_000004_create_statistiques_ingridd_table.php
 * pour le contexte général) — deuxième volet : la gestion des rapports de
 * rentrée ET de fin d'année, DEUX fichiers par année académique (demande
 * explicite du client, "un fichier à importer pour chaque rapport, chaque
 * année") — voir App\Models\RapportIngridd/App\Http\Controllers\RapportIngriddController.
 *
 * Deux colonnes `document_id` directement sur la même ligne (plutôt qu'une
 * table de "cases" à rôle, comme App\Models\PvSoutenanceFichier) : exactement
 * DEUX documents fixes par année, jamais plus, jamais moins — même principe
 * que `filiere_id`/`niveau_id` orthogonaux directement sur App\Models\Document.
 * MÊME PRINCIPE que 2026_10_29_000004_... pour le reste (pas de SoftDeletes,
 * backfill + hook sur App\Models\AnneeAcademique::booted()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rapports_ingridd', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_academique_id')->unique()->constrained('annees_academiques')->cascadeOnDelete();
            $table->foreignId('rapport_rentree_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('rapport_fin_annee_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $maintenant = now();

        DB::table('annees_academiques')->whereNull('deleted_at')->orderBy('id')->pluck('id')->each(function (int $anneeId) use ($maintenant) {
            DB::table('rapports_ingridd')->insertOrIgnore([
                'annee_academique_id' => $anneeId,
                'rapport_rentree_document_id' => null,
                'rapport_fin_annee_document_id' => null,
                'created_by' => null,
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rapports_ingridd');
    }
};
