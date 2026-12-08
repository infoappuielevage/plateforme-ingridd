<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pièces libres du dossier du personnel (07/12/2026, demande explicite du
 * client) — MIROIR de 2026_12_07_000003_add_libelle_to_enseignant_fichiers_table.php :
 * une pièce sans type de pièce (type_piece_personnel_id NULL) porte ce
 * libellé saisi à l'ajout.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personnel_fichiers', function (Blueprint $table) {
            if (! Schema::hasColumn('personnel_fichiers', 'libelle')) {
                $table->string('libelle', 150)->nullable()->after('type_piece_personnel_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('personnel_fichiers', function (Blueprint $table) {
            $table->dropColumn('libelle');
        });
    }
};
