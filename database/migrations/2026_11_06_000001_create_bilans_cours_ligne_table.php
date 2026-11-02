<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bilan des cours en ligne — nouveau menu "annuel", trouvé sans écran dédié
 * lors de l'audit du menu "Tous les documents" (demande explicite du client,
 * "verifiont le MENU tous les document pour les types qui n'on pas d'ecran
 * sur le menue creons en comme comme pour les autres"). Confirmé par le
 * client comme un type vraiment nouveau (ni redondant avec un écran
 * existant, ni à ranger dans "Dossier INGRIDD" ou "Fiche de renseignement").
 *
 * EXACT MIROIR structurel de 2026_11_05_000001_create_sorties_etude_table.php
 * (voir le docblock d'App\Http\Controllers\SortieEtudeController pour le
 * détail complet des choix de structure) : un enregistrement = une année
 * civile + un fichier déposé (un vrai App\Models\Document) + une
 * observation, `annee` en entier libre (unsignedSmallInteger), SoftDeletes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bilans_cours_ligne', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('annee')->unique();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('observation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bilans_cours_ligne');
    }
};
