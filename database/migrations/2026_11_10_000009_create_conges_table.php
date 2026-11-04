<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un congé = UNE catégorie (App\Models\TypeConge) × UNE année académique,
 * avec exactement DEUX cases fixes — l'autorisation de congé et la reprise —
 * demande explicite du client, "FAIT un autre ecrran pour les AUTORISATION
 * DE congés et reprise comme pour la gestion des depenses", EXACT MIROIR de
 * 2026_10_20_000002_create_depenses_table.php (voir son docblock pour le
 * raisonnement complet sur la structure minimale à deux colonnes
 * `document_id` plutôt qu'une table de "cases" séparée).
 *
 * Réutilise le type de document CONGE déjà existant dans le référentiel
 * (libellé "Autorisation de congé", voir database/seeders/TypeDocumentSeeder.php)
 * pour les DEUX cases — même principe qu'App\Models\Depense, qui réutilise
 * un seul type DEPENSE pour bordereau ET Excel.
 *
 * Une ligne ici est créée AUTOMATIQUEMENT (jamais par un formulaire "Nouveau
 * congé") : par App\Models\TypeConge::synchroniserCasesRetroactives()
 * (nouvelle catégorie ajoutée en administration) ou par le hook
 * App\Models\AnneeAcademique::booted() (nouvelle année académique créée) —
 * pour que CHAQUE catégorie active ait déjà sa ligne (vide) sur CHAQUE année
 * académique, sans étape de création manuelle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_academique_id')->constrained('annees_academiques')->restrictOnDelete();
            $table->foreignId('type_conge_id')->constrained('types_conges')->restrictOnDelete();
            $table->foreignId('autorisation_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('reprise_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['annee_academique_id', 'type_conge_id'], 'conges_annee_type_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conges');
    }
};
