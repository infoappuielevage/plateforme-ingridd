<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pièces libres du dossier enseignant (07/12/2026, demande explicite du
 * client : « ajouter des documents au besoin, avec un libellé, comme ce qui
 * est fait ailleurs » — même principe que les pièces jointes des PV de
 * réunion). Une pièce libre n'a pas de type de pièce
 * (type_piece_enseignant_id NULL) : son nom est ce libellé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enseignant_fichiers', function (Blueprint $table) {
            if (! Schema::hasColumn('enseignant_fichiers', 'libelle')) {
                $table->string('libelle', 150)->nullable()->after('type_piece_enseignant_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('enseignant_fichiers', function (Blueprint $table) {
            $table->dropColumn('libelle');
        });
    }
};
