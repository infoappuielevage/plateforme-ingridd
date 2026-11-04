<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CONGE reçoit désormais son propre écran dédié (voir le docblock de
 * 2026_11_10_000009_create_conges_table.php) — EXACT MIROIR de
 * 2026_11_10_000007_activer_liste_etudiants.php : il doit donc redevenir
 * `actif` pour apparaître dans le menu "Documents > Types de documents"
 * (voir App\Support\MenuDocuments), un usage qui reste indépendant de
 * l'écran dédié lui-même (voir App\Http\Controllers\CongeController::
 * typeDocumentConge(), qui récupère le type par son code sans condition sur
 * `actif`, même principe que DepenseController/AttestationController).
 *
 * `CONGE` était resté `actif = false` depuis la refonte du référentiel
 * (database/seeders/TypeDocumentSeeder.php) : l'un des types confirmés par
 * le client comme "fourre-tout générique assumé", jusqu'à cette demande
 * explicite d'un écran dédié ("FAIT un autre ecrran pour les AUTORISATION DE
 * congés et reprise comme pour la gestion des depenses").
 *
 * Une MIGRATION plutôt qu'un simple ajout dans TypeDocumentSeeder::
 * CODES_ACTIFS_PAR_DEFAUT (fait en même temps, voir son docblock) : ce
 * tableau ne s'applique qu'à une ligne qui n'existe pas encore — sur la base
 * déjà en service, il faut l'inverse ici. Réversible via `down()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('type_documents')->where('code', 'CONGE')->update(['actif' => true]);
    }

    public function down(): void
    {
        DB::table('type_documents')->where('code', 'CONGE')->update(['actif' => false]);
    }
};
