<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EXACT MIROIR de 2026_11_04_000001_add_document_id_to_courriers_arrivee_table.php
 * (voir son docblock) pour "Courrier — Départ" — même demande explicite du
 * client, même revirement sur le choix initial "sans document" de
 * 2026_11_03_000003_create_courriers_depart_table.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers_depart', function (Blueprint $table) {
            $table->foreignId('document_id')
                ->nullable()
                ->after('observation')
                ->constrained('documents')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('courriers_depart', function (Blueprint $table) {
            $table->dropForeign(['document_id']);
            $table->dropColumn('document_id');
        });
    }
};
