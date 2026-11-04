<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restructuration de "Candidats BTS" — demande explicite du client : "les
 * candidat du BTS sont par anné academique et un fichier a importer".
 * Contrairement à Sortie d'étude/Bilan des cours du soir ci-dessus, PAS de
 * `libelle` ici : le client n'a demandé que le remplacement de l'année
 * civile par l'année académique, la structure reste donc "un enregistrement
 * par année académique" (contrainte UNIQUE conservée, juste déplacée de
 * `annee` vers `annee_academique_id`) — `observation` reste également
 * inchangé, non mentionné par le client.
 *
 * Ce module vient d'être créé dans la même conversation (voir
 * 2026_11_06_000002_create_candidats_bts_table.php) : aucune donnée réelle
 * n'est attendue, cette migration reste néanmoins idempotente et réversible
 * par prudence.
 *
 * `dropUnique(['annee'])` AVANT `dropColumn('annee')` : même défaut que
 * celui corrigé dans 2026_10_31_000011_retirer_comptes_enseignants.php (voir
 * son docblock) et dans 2026_11_07_000001_restructurer_sorties_etude.php —
 * `annee` était créée avec `->unique()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('candidats_bts', 'annee_academique_id')) {
            Schema::table('candidats_bts', function (Blueprint $table) {
                $table->foreignId('annee_academique_id')->nullable()->unique()->after('id')->constrained('annees_academiques')->nullOnDelete();
            });
        }

        if (Schema::hasColumn('candidats_bts', 'annee')) {
            Schema::table('candidats_bts', function (Blueprint $table) {
                $table->dropUnique(['annee']);
                $table->dropColumn('annee');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('candidats_bts', 'annee')) {
            Schema::table('candidats_bts', function (Blueprint $table) {
                $table->unsignedSmallInteger('annee')->nullable()->after('id');
            });
        }

        if (Schema::hasColumn('candidats_bts', 'annee_academique_id')) {
            Schema::table('candidats_bts', function (Blueprint $table) {
                $table->dropConstrainedForeignId('annee_academique_id');
            });
        }
    }
};
