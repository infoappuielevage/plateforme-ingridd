<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EXACT MIROIR de 2026_11_04_000001_add_document_id_to_courriers_arrivee_table.php
 * (voir son docblock) pour "Notes d'information" — même demande explicite du
 * client, même revirement sur le choix initial "sans document" de
 * 2026_11_03_000004_create_notes_information_table.php. Réutilise le type de
 * document NOTE_INFORMATION déjà existant dans le référentiel (voir
 * App\Http\Controllers\NoteInformationController::typeDocument()), plutôt
 * qu'un nouveau code — MÊME PRINCIPE que App\Models\Programme réutilisant
 * SYLLABUS_FILIERES (voir le docblock de database/seeders/TypeDocumentSeeder.php).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notes_information', function (Blueprint $table) {
            $table->foreignId('document_id')
                ->nullable()
                ->after('observation')
                ->constrained('documents')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('notes_information', function (Blueprint $table) {
            $table->dropForeign(['document_id']);
            $table->dropColumn('document_id');
        });
    }
};
