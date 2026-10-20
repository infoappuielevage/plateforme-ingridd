<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Document INGRIDD" (voir le docblock de 2026_10_29_000004_create_statistiques_ingridd_table.php
 * pour le contexte général) — nouveau volet : la gestion du Cahier
 * pédagogique (demande explicite du client, "Gestion Cahier Pédagogique
 * (Par année académique, Filière, Niveau)").
 *
 * Un "cahier pédagogique" = la combinaison d'UNE année académique, D'UNE
 * filière ET D'UN niveau — EXACT MIROIR de App\Models\Programme (voir le
 * docblock de 2026_10_29_000007_create_programmes_table.php), avec UNE
 * dimension supplémentaire (l'année académique, un cahier pédagogique étant
 * propre à chaque année contrairement au curriculum). CRÉÉ EXPLICITEMENT par
 * l'administration plutôt que généré automatiquement pour TOUTES les
 * combinaisons possibles — même choix, confirmé par le client lors d'une
 * question de clarification (réponse : "Oui, création manuelle de chaque
 * combinaison") : toutes les filières n'existent pas forcément à tous les
 * niveaux ni à toutes les années.
 *
 * `document_id` directement sur cette table plutôt qu'une table de "cases" à
 * part : UN SEUL fichier par cahier pédagogique, jamais répété — même
 * principe que `curriculum_document_id` sur `programmes`.
 *
 * Réutilise le type de document `CAHIER_PEDAGOGIQUE`, déjà présent dans
 * database/seeders/TypeDocumentSeeder.php (recensé par le client dès la
 * refonte du référentiel des types, mais resté inactif jusqu'ici, faute
 * d'écran dédié) — voir 2026_10_31_000003_activer_cahier_pedagogique.php
 * pour sa réactivation sur une base déjà en service.
 *
 * `SoftDeletes` : référentiel administrable comme Programme, avec sa propre
 * corbeille (voir App\Http\Controllers\CahierPedagogiqueController::destroy()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cahiers_pedagogiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_academique_id')->constrained('annees_academiques')->restrictOnDelete();
            $table->foreignId('niveau_id')->constrained('niveaux')->restrictOnDelete();
            $table->foreignId('filiere_id')->constrained('filieres')->restrictOnDelete();
            // Facultatif : repli automatique sur "{année} — {niveau} —
            // {filière}" si vide (voir App\Models\CahierPedagogique::libelleAffiche()),
            // même principe que App\Models\Programme::libelleAffiche().
            $table->string('libelle', 150)->nullable();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['annee_academique_id', 'niveau_id', 'filiere_id'], 'cahiers_pedagogiques_combinaison_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cahiers_pedagogiques');
    }
};
