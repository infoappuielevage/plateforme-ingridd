<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visa de publicité — nouveau menu "annuel" (demande explicite du client,
 * "Gestion Visa de Publicité qui est par année"), STRICTEMENT LE MÊME
 * PRINCIPE que etats_financiers — voir le docblock de la migration
 * 2026_11_02_000003_create_classements_mesri_table.php (ce module-ci est son
 * exact miroir) et de App\Http\Controllers\VisaPubliciteController.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visas_publicite', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('annee')->unique();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('observation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visas_publicite');
    }
};
