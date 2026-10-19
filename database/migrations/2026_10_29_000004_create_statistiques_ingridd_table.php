<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Document INGRIDD" (demande explicite du client, "comme pour les PV de
 * soutenance, je veux un menu pour Document INGRIDD") — premier des cinq
 * volets : la gestion des statistiques INGRIDD, UN FICHIER PAR ANNÉE
 * ACADÉMIQUE à importer (voir App\Models\StatistiqueIngridd/
 * App\Http\Controllers\StatistiqueIngriddController).
 *
 * MÊME PRINCIPE que App\Models\EnseignantFichier/PvSoutenanceFichier : une
 * "case" par année, jamais supprimée elle-même (seul le document qu'elle
 * pointe peut être remplacé/retiré) — donc PAS de SoftDeletes ici, voir leurs
 * docblocks respectifs. Une ligne est créée automatiquement pour CHAQUE
 * année académique (déjà existante — backfill ci-dessous — ou future, voir
 * le hook ajouté à App\Models\AnneeAcademique::booted(), même principe que
 * App\Models\TypeDepense::synchroniserPourAnnee()) : l'utilisateur n'a donc
 * jamais besoin de "créer" une case lui-même, seulement déposer/remplacer le
 * fichier correspondant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statistiques_ingridd', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_academique_id')->unique()->constrained('annees_academiques')->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Backfill : une case pour CHAQUE année académique déjà existante —
        // voir le docblock de la classe (les futures années sont couvertes
        // par le hook sur App\Models\AnneeAcademique::booted()).
        $maintenant = now();

        // whereNull('deleted_at') : une année académique déjà à la corbeille
        // n'a pas besoin de sa case.
        DB::table('annees_academiques')->whereNull('deleted_at')->orderBy('id')->pluck('id')->each(function (int $anneeId) use ($maintenant) {
            DB::table('statistiques_ingridd')->insertOrIgnore([
                'annee_academique_id' => $anneeId,
                'document_id' => null,
                'created_by' => null,
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statistiques_ingridd');
    }
};
