<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Courrier départ — EXACT MIROIR de
 * 2026_11_03_000002_create_courriers_arrivee_table.php (voir son docblock
 * pour le contexte "sans document"), demande explicite du client ("la
 * gestion des courrier de depart (par anné, Numero d'ordre, date de depart,
 * destinataire, Objet, observation)").
 *
 * `numero_ordre` : unique PAR ANNÉE (chaque registre annuel de courrier
 * départ a sa propre numérotation, EXACT MIROIR d'App\Models\PvSoutenance::
 * $numero_ordre_registre, unique par niveau) — renseigné à la main par
 * l'utilisateur, jamais généré automatiquement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courriers_depart', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('annee');
            $table->string('numero_ordre', 50);
            $table->date('date_depart');
            $table->string('destinataire', 200);
            $table->text('objet');
            $table->text('observation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // BUG CORRIGÉ ICI : voir le docblock de la migration
            // 2026_10_04_000001_create_pv_soutenances_table.php (dont ce
            // registre annuel est le MIROIR explicite) — `unique()` bloquait
            // la recréation d'un courrier dont l'ancien est seulement à la
            // corbeille ; contrainte désormais portée uniquement par la
            // validation applicative.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courriers_depart');
    }
};
