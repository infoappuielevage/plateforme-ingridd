<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lien OPTIONNEL d'un PV de soutenance vers sa "session de soutenance"
 * (App\Models\SessionSoutenance, voir le docblock de
 * 2026_10_31_000006_create_sessions_soutenance_table.php) — demande
 * explicite du client, "il faudrait aussi qu'on intègre les periode de
 * soutenance dans le PV de soutenance".
 *
 * VOLONTAIREMENT nullable/facultatif (décision explicite du client,
 * question posée avant implémentation : "Facultatif (Recommandé)") — tous
 * les PV de soutenance déjà en base avant ce changement restent valides
 * sans aucune session rattachée, et un PV créé après coup peut tout aussi
 * bien n'être lié à aucune session (soutenance isolée, hors d'une session
 * organisée). `nullOnDelete()` : la suppression définitive d'une session ne
 * doit jamais entraîner celle de ses PV, seulement détacher le lien.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pv_soutenances', function (Blueprint $table) {
            $table->foreignId('session_soutenance_id')->nullable()->after('numero_pv')->constrained('sessions_soutenance')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pv_soutenances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('session_soutenance_id');
        });
    }
};
