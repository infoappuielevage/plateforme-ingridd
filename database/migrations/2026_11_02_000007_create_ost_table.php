<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OST ("Office de santé des travailleurs") — nouveau menu "annuel" (demande
 * explicite du client, "Gestion OST (composé de la Visite médicale et la
 * visite des locaux ; également annuel)"). MÊME PRINCIPE que
 * etats_financiers (`annee` civile libre, SoftDeletes, un vrai
 * App\Models\Document par fichier déposé) — SEULE différence : DEUX fichiers
 * par enregistrement au lieu d'un seul (`document_id_visite_medicale` et
 * `document_id_visite_locaux`), un enregistrement = une année, pas deux —
 * voir le docblock d'App\Http\Controllers\OstController.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ost', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('annee')->unique();
            $table->foreignId('document_id_visite_medicale')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('document_id_visite_locaux')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('observation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ost');
    }
};
