<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trois nouveaux champs sur le PV de soutenance — demande explicite du
 * client ("revenons sur les PV de soutenance, je veux que tu ajoutes le
 * contact de l'étudiant, la structure de stage, la nationalité") :
 *
 * - `contact_etudiant` : téléphone/contact de l'étudiant, ajouté près des
 *   autres informations d'identité (nom/prénoms/date et lieu de naissance).
 * - `nationalite` : saisie libre (pas de référentiel dédié demandé par le
 *   client), ajoutée au même endroit.
 * - `structure_stage` : nom de la structure d'accueil du stage, ajouté près
 *   de `maitre_stage` (même thématique "stage"), déjà présent sur cette
 *   table.
 *
 * Les trois sont nullable : un PV déjà existant n'a évidemment pas ces
 * informations, et rien n'indique que le client souhaite les rendre
 * obligatoires rétroactivement — voir App\Http\Controllers\
 * PvSoutenanceController::valider(), qui les traite comme facultatives.
 *
 * Idempotent colonne par colonne — même précaution que
 * 2026_10_29_000002_add_retrait_attestation_succes_to_pv_soutenances_table.php
 * (DDL non transactionnel sur MySQL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pv_soutenances', function (Blueprint $table) {
            if (! Schema::hasColumn('pv_soutenances', 'contact_etudiant')) {
                $table->string('contact_etudiant', 30)->nullable()->after('lieu_naissance');
            }
            if (! Schema::hasColumn('pv_soutenances', 'nationalite')) {
                $table->string('nationalite', 100)->nullable()->after('contact_etudiant');
            }
            if (! Schema::hasColumn('pv_soutenances', 'structure_stage')) {
                $table->string('structure_stage', 150)->nullable()->after('maitre_stage');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pv_soutenances', function (Blueprint $table) {
            $table->dropColumn(['contact_etudiant', 'nationalite', 'structure_stage']);
        });
    }
};
