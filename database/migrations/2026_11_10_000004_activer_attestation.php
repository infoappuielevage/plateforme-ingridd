<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ATTESTATION reçoit désormais son propre écran dédié (voir le docblock de
 * 2026_11_10_000001_create_attestations_table.php) — comme BILAN_COURS_SOIR/
 * CANDIDAT_BTS avant lui (voir 2026_11_06_000003_activer_bilan_cours_ligne_et_candidat_bts.php),
 * il doit donc redevenir `actif` pour apparaître dans le menu "Documents >
 * Types de documents" (voir App\Support\MenuDocuments) — un usage qui reste
 * indépendant de l'écran dédié lui-même, qui ne vérifie jamais ce drapeau
 * (voir App\Http\Controllers\AttestationController::typeDocument(), qui
 * récupère le type par son code sans condition sur `actif`, même principe
 * que SortieEtudeController/ClassementMesriController et consorts).
 *
 * `ATTESTATION` avait été désactivé par
 * 2026_11_09_000001_cloturer_audit_tous_les_documents.php, sur la base d'une
 * compréhension depuis affinée par le client ("rien à construire, déjà
 * couvert par PV de soutenance") qui ne vaut en réalité que pour le
 * sous-type "Succès" — les sept autres sous-types ont besoin de leur propre
 * écran, objet de la présente migration et des précédentes de cette série.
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
        DB::table('type_documents')->where('code', 'ATTESTATION')->update(['actif' => true]);
    }

    public function down(): void
    {
        DB::table('type_documents')->where('code', 'ATTESTATION')->update(['actif' => false]);
    }
};
