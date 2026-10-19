<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MIROIR volontaire de 2026_10_28_000001_add_validation_to_personnels_table.php
 * (voir son docblock pour le détail des choix) — même principe pour le
 * module Enseignant (demande explicite du client, "valider le dossier d'un
 * agent OU d'un enseignant").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->timestamp('valide_le')->nullable()->after('created_by');
            $table->foreignId('valide_par_id')->nullable()->after('valide_le')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('valide_par_id');
            $table->dropColumn('valide_le');
        });
    }
};
