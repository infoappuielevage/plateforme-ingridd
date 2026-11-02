<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Autres documents" (demande explicite du client : un volet générique pour
 * tout document institutionnel qui n'a pas encore d'écran dédié, "créer des
 * champs de sauvegarde à l'avenir pour tout autre document à l'avenir") —
 * référentiel des TYPES, EXACT MIROIR de
 * 2026_10_31_000004_create_types_fiche_renseignement_table.php (voir son
 * docblock pour le contexte complet du principe "type" + table de "cases"
 * séparée, et de `lie_a_filiere`).
 *
 * Contrairement à "Dossier INGRIDD" (une seule table, voir le docblock de
 * 2026_10_31_000001_create_dossier_ingridd_pieces_table.php), ce volet garde
 * la même séparation "type" (ce fichier) / "case" (voir
 * 2026_10_31_000009_create_autres_documents_table.php) que "Types de fiches
 * de renseignement" : chaque nouveau besoin futur ("tout autre document à
 * l'avenir") devient un nouveau type, créé depuis l'écran dédié sans jamais
 * toucher au code, avec la même option `lie_a_filiere` (une case par filière
 * active, ou une seule case générique) pour rester aussi extensible que son
 * modèle.
 *
 * Pas de colonne `code` (contrairement à `types_fiche_renseignement`) : un
 * identifiant technique obligatoire ajoutait une friction inutile pour ce
 * volet volontairement générique ("extensible, filtrable facilement") — même
 * principe que `dossier_ingridd_pieces`, qui n'en a pas non plus. Le
 * libellé seul identifie le type pour l'administrateur qui le crée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('types_autres_documents', function (Blueprint $table) {
            $table->id();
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
        Schema::dropIfExists('types_autres_documents');
    }
};
