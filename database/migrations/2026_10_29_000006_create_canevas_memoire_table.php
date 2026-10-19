<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Document INGRIDD" (voir le docblock de 2026_10_29_000004_create_statistiques_ingridd_table.php
 * pour le contexte général) — troisième volet : le canevas des mémoires, UN
 * SEUL fichier pour TOUTE la plateforme (demande explicite du client, "de
 * façon générale et non par année académique") — voir App\Models\CanevasMemoire/
 * App\Http\Controllers\CanevasMemoireController.
 *
 * Table à une seule ligne (id=1), EXACT MIROIR du principe déjà en place pour
 * App\Models\Parametre (voir sa méthode actuel(), `firstOrCreate(['id' => 1], ...)`) :
 * aucune notion d'"année" ou de "programme" ici, un simple singleton.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canevas_memoire', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canevas_memoire');
    }
};
