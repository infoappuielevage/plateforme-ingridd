<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les cases du dossier d'un App\Models\Enseignant — MIROIR volontaire de
 * 2026_10_15_000003_create_personnel_fichiers_table.php (voir son docblock
 * pour le détail des choix communs, en particulier pourquoi
 * `type_piece_enseignant_id` est nullable + `nullOnDelete()` plutôt que
 * `restrictOnDelete()`). Table séparée (demande explicite du client, deux
 * modules distincts) : un enseignant dépose ses propres pièces depuis son
 * espace personnel (voir
 * App\Http\Controllers\Portail\PortailController::uploaderFichier()), mais
 * la STRUCTURE des cases (liste fixe par type, pré-créée vide) est
 * strictement identique à celle du personnel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enseignant_fichiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enseignant_id')->constrained('enseignants')->cascadeOnDelete();
            $table->unsignedInteger('numero');
            $table->foreignId('type_piece_enseignant_id')->nullable()->constrained('types_pieces_enseignant')->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamps();

            $table->unique(['enseignant_id', 'numero'], 'enseignant_fichiers_numero_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enseignant_fichiers');
    }
};
