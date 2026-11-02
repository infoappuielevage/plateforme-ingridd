<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sortie d'étude — nouveau menu "annuel", demande explicite du client
 * ("ajoute un menu pour les sorties d'étude"), promu depuis l'ancien
 * fonctionnement "épinglé Secrétariat" (code TypeDocument SORTIE_ETUDE, voir
 * database/seeders/TypeDocumentSeeder.php) vers un véritable écran dédié —
 * EXACT MIROIR structurel de 2026_11_02_000003_create_classements_mesri_table.php
 * (voir le docblock d'App\Http\Controllers\ClassementMesriController pour le
 * détail complet des choix de structure), sur choix explicite du client
 * ("registre annuel simple") plutôt qu'une fiche détaillée par sortie ou une
 * liste libre de fichiers : un enregistrement = une année civile + un
 * fichier déposé (un vrai App\Models\Document) + une observation,
 * `annee` en entier libre (unsignedSmallInteger), SoftDeletes.
 *
 * Voir aussi 2026_11_05_000002_retirer_sortie_etude_du_secretariat.php, qui
 * retire SORTIE_ETUDE du menu "Secrétariat" une fois cet écran en place —
 * EXACT MIROIR de 2026_11_03_000001_retirer_courrier_note_information_du_secretariat.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sorties_etude', function (Blueprint $table) {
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
        Schema::dropIfExists('sorties_etude');
    }
};
