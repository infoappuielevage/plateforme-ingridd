<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Document INGRIDD" (voir le docblock de 2026_10_29_000004_create_statistiques_ingridd_table.php
 * pour le contexte général) — nouveau volet : la gestion des fiches de
 * renseignement (demande explicite du client, "la gestion des fiche de
 * renseignement(il y'aura plusieurs fiche de renseignement, des fiche de
 * renseignement par filière, des fiches de renseignement en version( pdf,
 * images, word, etc...) ou des fiche de renseignement qui n'ont pas de lien
 * avec les filieres").
 *
 * DISTINCT du type de document `NOTICE_RENSEIGNEMENT` déjà présent dans
 * database/seeders/TypeDocumentSeeder.php — confirmé explicitement par le
 * client lors d'une question de clarification ("Non, c'est différent") :
 * ce dernier reste un type générique inactif, sans rapport avec ce nouveau
 * module.
 *
 * Référentiel "type" + table de "cases" séparée — EXACT MIROIR de
 * App\Models\TypePieceEnseignant/EnseignantFichier (voir leurs docblocks) :
 * contrairement à "Dossier INGRIDD" (une seule case par pièce, voir le
 * docblock de 2026_10_31_000001_create_dossier_ingridd_pieces_table.php),
 * une fiche de renseignement "par filière" a potentiellement PLUSIEURS cases
 * (une par filière active) — la dimension "par propriétaire" existe bel et
 * bien ici (le propriétaire étant une filière, pas un enseignant/étudiant).
 *
 * `lie_a_filiere` : drapeau confirmé par le client lors d'une question de
 * clarification ("Oui, génération automatique") — un type À `true` reçoit
 * automatiquement une case PAR FILIÈRE ACTIVE (synchronisation bidirectionnelle,
 * voir App\Models\TypeFicheRenseignement::synchroniserCasesRetroactives()/
 * synchroniserPourFiliere() et App\Models\Filiere::booted()) ; un type à
 * `false` ("fiches qui n'ont pas de lien avec les filières") reçoit une
 * SEULE case, avec `filiere_id` null (voir 2026_10_31_000005_create_fiches_renseignement_table.php).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('types_fiche_renseignement', function (Blueprint $table) {
            $table->id();
            // BUG CORRIGÉ ICI : `unique()` brut bloquait la recréation d'un
            // type dont l'ancien est seulement à la corbeille (SoftDeletes
            // ne retire pas la ligne) — alors que l'écran présente la mise à
            // la corbeille comme réversible et courante. Contrainte
            // désormais portée uniquement par la validation applicative
            // (Rule::unique(...)->where(fn ($q) => $q->whereNull('deleted_at')),
            // voir App\Http\Controllers\TypeFicheRenseignementController::
            // valider()) : MySQL (connexion de production, voir .env) ne
            // supporte pas les index uniques partiels.
            $table->string('code', 50);
            $table->string('libelle', 150);
            $table->boolean('lie_a_filiere')->default(false);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('types_fiche_renseignement');
    }
};
