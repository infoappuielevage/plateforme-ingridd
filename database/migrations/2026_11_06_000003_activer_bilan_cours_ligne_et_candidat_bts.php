<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * BILAN_COURS_LIGNE et CANDIDAT_BTS reçoivent désormais chacun leur propre
 * écran dédié (voir le docblock des migrations
 * 2026_11_06_000001_create_bilans_cours_ligne_table.php/
 * 2026_11_06_000002_create_candidats_bts_table.php) — comme
 * SYLLABUS_FILIERES/CAHIER_PEDAGOGIQUE avant eux (voir
 * 2026_10_29_000003_activer_syllabus_filieres.php/
 * 2026_10_31_000003_activer_cahier_pedagogique.php), ils doivent donc
 * redevenir `actif` pour apparaître dans le menu "Documents > Types de
 * documents" et le filtre "Type" de "Tous les documents" (voir
 * App\Support\MenuDocuments) — deux usages qui restent indépendants de
 * l'écran dédié lui-même.
 *
 * Une MIGRATION plutôt qu'un simple ajout dans TypeDocumentSeeder::
 * CODES_ACTIFS_PAR_DEFAUT (fait en même temps, voir son docblock) : ce
 * tableau ne s'applique qu'à une ligne qui n'existe pas encore — sur la base
 * déjà en service, ces deux codes ont été désactivés une fois pour toutes
 * par la migration 2026_10_06_000001_desactiver_types_document_non_prioritaires,
 * il faut donc l'inverse ici pour ces deux lignes. Réversible via `down()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('type_documents')->whereIn('code', ['BILAN_COURS_LIGNE', 'CANDIDAT_BTS'])->update(['actif' => true]);
    }

    public function down(): void
    {
        DB::table('type_documents')->whereIn('code', ['BILAN_COURS_LIGNE', 'CANDIDAT_BTS'])->update(['actif' => false]);
    }
};
