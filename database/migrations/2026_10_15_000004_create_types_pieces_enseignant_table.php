<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référentiel des pièces attendues dans un dossier "Enseignant" — MIROIR
 * volontaire de 2026_10_15_000001_create_types_pieces_personnel_table.php
 * (voir son docblock pour le détail des choix communs). Table séparée de
 * `types_pieces_personnel` (et non une simple catégorie partagée) : demande
 * explicite du client, "Personnel" et "Enseignant" sont DEUX modules
 * distincts (voir le docblock de App\Http\Controllers\EnseignantController).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('types_pieces_enseignant', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('libelle', 150);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('types_pieces_enseignant');
    }
};
