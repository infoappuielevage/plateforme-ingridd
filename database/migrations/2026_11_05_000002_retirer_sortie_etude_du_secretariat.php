<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retire SORTIE_ETUDE du menu "Secrétariat" — EXACT MIROIR de
 * 2026_11_03_000001_retirer_courrier_note_information_du_secretariat.php
 * (voir son docblock pour le contexte complet) : ce type avait été activé
 * par le seeder comme un simple type App\Models\Document épinglé au
 * Secrétariat (voir le docblock de database/seeders/TypeDocumentSeeder.php,
 * section CONFIGURATION), il reçoit maintenant un véritable écran dédié
 * (App\Models\SortieEtude, voir 2026_11_05_000001_create_sorties_etude_table.php) —
 * demande explicite du client ("ajoute un menu pour les sorties d'étude").
 *
 * `actif` n'est PAS touché ici : ce type reste utilisable comme type
 * générique depuis l'écran "Documents" si besoin — seul le RACCOURCI
 * "Secrétariat" (qui servait jusqu'ici de seule interface de gestion) est
 * retiré. Réversible via `down()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('type_documents')
            ->where('code', 'SORTIE_ETUDE')
            ->update(['epingle_secretariat' => false]);
    }

    public function down(): void
    {
        DB::table('type_documents')
            ->where('code', 'SORTIE_ETUDE')
            ->update(['epingle_secretariat' => true]);
    }
};
