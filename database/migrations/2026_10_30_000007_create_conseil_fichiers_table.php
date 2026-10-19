<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les fichiers d'un App\Models\Conseil (voir 2026_10_30_000006_create_conseils_table.php)
 * — MIROIR EXACT de `reunion_fichiers` (voir
 * 2026_10_07_000002_create_reunion_fichiers_table.php pour le détail complet
 * des deux rôles) : `rapport` (case fixe unique, pré-créée vide à la
 * création du conseil, voir App\Http\Controllers\ConseilController::
 * creerCasesVides()) et `piece_jointe` (liste en nombre libre, une ligne par
 * fichier réellement ajouté).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conseil_fichiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conseil_id')->constrained('conseils')->cascadeOnDelete();
            // 'rapport' | 'piece_jointe' — voir App\Models\ConseilFichier::ROLE_*.
            $table->string('role', 20);
            $table->unsignedInteger('numero')->nullable();
            $table->string('libelle', 150)->nullable();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamps();

            $table->unique(['conseil_id', 'role', 'numero'], 'conseil_fichiers_case_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conseil_fichiers');
    }
};
