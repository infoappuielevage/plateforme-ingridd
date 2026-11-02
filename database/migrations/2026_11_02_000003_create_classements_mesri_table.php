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
        Schema::dropIfExists('classements_mesri');
    }
};
