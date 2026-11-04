<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * LISTE_ETUDIANTS reçoit désormais son propre écran dédié (voir le docblock
 * de 2026_11_10_000005_create_listes_etudiants_table.php) — EXACT MIROIR de
 * 2026_11_10_000004_activer_attestation.php : il doit donc redevenir `actif`
 * pour apparaître dans le menu "Documents > Types de documents" (voir
 * App\Support\MenuDocuments), un usage qui reste indépendant de l'écran
 * dédié lui-même (voir App\Http\Controllers\ListeEtudiantController::
 * uploaderFichier(), qui récupère le type par son code sans condition sur
 * `actif`, même principe que AttestationController/SortieEtudeController).
 *
 * `LISTE_ETUDIANTS` était resté `actif = false` depuis sa création
 * (database/seeders/TypeDocumentSeeder.php, section `$typesRetires` —
 * jamais explicitement désactivé par une migration, simplement jamais
 * activé, voir son docblock) : l'un des sept types confirmés par le client
 * comme "fourre-tout générique assumé", jusqu'à cette demande explicite d'un
 * écran dédié ("COMME POUR LES FICHES DE RENSEIGNEMENTS... FAIT DE MEME POUR
 * LA GESTION DE LA LISTE DES ETUDIANTS DANS UN ECRAN A PART").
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
        DB::table('type_documents')->where('code', 'LISTE_ETUDIANTS')->update(['actif' => true]);
    }

    public function down(): void
    {
        DB::table('type_documents')->where('code', 'LISTE_ETUDIANTS')->update(['actif' => false]);
    }
};
