<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conseil scientifique / Conseil d'établissement — demande explicite du
 * client : "on a la gestion du conseil scientifique et la gestion du
 * conseil d'établissement. pour les deux, il y'a au moins deux conseils au
 * minimum par année académique" (purement informatif sur le NOMBRE — choix
 * explicite du client, aucune limite ni alerte codée ici, voir le docblock
 * de App\Http\Controllers\ConseilController).
 *
 * MIROIR EXACT de `reunions` (voir 2026_10_07_000001_create_reunions_table.php
 * pour le détail des choix communs — même décision explicite du client :
 * "comme les réunions"), SAUF l'absence de `sous_type_document_id` : un
 * conseil n'a pas de "type" à préciser (contrairement à une réunion, qui
 * peut être "hebdomadaire"/"extraordinaire"...), seulement une date, une
 * année académique et une description.
 *
 * UNE SEULE table pour les deux (colonne `type` discriminante) plutôt que
 * deux tables dupliquées : les deux conseils partagent EXACTEMENT la même
 * forme — même principe que `filieres`/`niveaux`/`annees_academiques`
 * partageant App\Http\Controllers\ReferentielController. Chacun garde
 * néanmoins son propre droit App\Support\ResourceAccess (voir
 * App\Http\Controllers\ConseilController::DEFINITIONS) — décision déjà
 * actée pour les cinq premiers volets de "Document INGRIDD" ("un droit
 * séparé par sous-section"), reconduite ici malgré le contrôleur/la table
 * partagés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conseils', function (Blueprint $table) {
            $table->id();
            // 'scientifique' | 'etablissement' — voir App\Models\Conseil::TYPE_*.
            $table->string('type', 20);
            $table->foreignId('annee_academique_id')->constrained('annees_academiques')->restrictOnDelete();
            $table->date('date_conseil');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conseils');
    }
};
