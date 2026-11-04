<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retire ATTESTATION du menu "Accès rapides" (ex-"Secrétariat") — EXACT
 * MIROIR de 2026_11_05_000002_retirer_sortie_etude_du_secretariat.php (voir
 * son docblock pour le contexte complet) : ce type était jusqu'ici épinglé
 * au Secrétariat (voir le docblock de database/seeders/TypeDocumentSeeder.php,
 * section CONFIGURATION, `'ATTESTATION' => [..., 'epingle_secretariat' => true]`),
 * il reçoit désormais un véritable écran dédié (App\Models\Attestation, voir
 * 2026_11_10_000001_create_attestations_table.php) — demande explicite du
 * client ("peut tu creer un ecran dedier uniquement pour les attestations a
 * part").
 *
 * DIFFÉRENCE avec le docblock de SORTIE_ETUDE cité ci-dessus : ATTESTATION
 * ayant rejoint App\Support\TypesEcranDedie (voir 2026_11_10_000001_...),
 * il n'est PLUS du tout utilisable comme type générique depuis l'écran
 * "Documents" (contrairement à SORTIE_ETUDE à l'époque de sa propre
 * migration, qui n'avait pas encore rejoint cette liste) — seul le nouvel
 * écran "Attestations" permet désormais d'en déposer. Réversible via
 * `down()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('type_documents')
            ->where('code', 'ATTESTATION')
            ->update(['epingle_secretariat' => false]);
    }

    public function down(): void
    {
        DB::table('type_documents')
            ->where('code', 'ATTESTATION')
            ->update(['epingle_secretariat' => true]);
    }
};
