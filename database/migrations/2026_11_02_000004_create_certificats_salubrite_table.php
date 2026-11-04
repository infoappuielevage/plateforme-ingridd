<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Certificat de salubrité — nouveau menu "annuel" (demande explicite du
 * client, "Gestion Certificat de Salubrité qui est par année"), STRICTEMENT
 * LE MÊME PRINCIPE que etats_financiers — voir le docblock de la migration
 * 2026_11_02_000003_create_classements_mesri_table.php (ce module-ci est son
 * exact miroir) et de App\Http\Controllers\CertificatSalubriteController.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificats_salubrite', function (Blueprint $table) {
            $table->id();
            // BUG CORRIGÉ ICI : voir le docblock de la migration
            // 2026_11_02_000003_create_classements_mesri_table.php (son exact
            // miroir) — `unique()` bloquait la recréation d'un enregistrement
            // dont l'ancien est seulement à la corbeille ; contrainte
            // désormais portée uniquement par la validation applicative.
            $table->unsignedSmallInteger('annee');
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('observation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificats_salubrite');
    }
};
