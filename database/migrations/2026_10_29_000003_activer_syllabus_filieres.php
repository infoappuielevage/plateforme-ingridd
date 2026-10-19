<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SYLLABUS_FILIERES reçoit désormais son propre écran dédié (demande
 * explicite du client, "un menu pour DOCUMENT INGRIDD" — voir
 * App\Http\Controllers\SyllabusController) — comme PV_REUNION/CONTRAT avant
 * lui (voir 2026_10_07_000003_activer_pv_reunion.php/2026_10_23_000004_activer_contrat.php),
 * il doit donc redevenir `actif` pour apparaître dans le menu "Documents >
 * Types de documents" et le filtre "Type" de "Tous les documents" (voir
 * App\Support\MenuDocuments) — deux usages qui restent indépendants de
 * l'écran dédié lui-même.
 *
 * Une MIGRATION plutôt qu'un simple ajout dans TypeDocumentSeeder::
 * CODES_ACTIFS_PAR_DEFAUT (fait en même temps, voir son docblock) : ce
 * tableau ne s'applique qu'à une ligne qui n'existe pas encore — sur la base
 * déjà en service, SYLLABUS_FILIERES a été désactivé une fois pour toutes
 * par la migration 2026_10_06_000001_desactiver_types_document_non_prioritaires,
 * il faut donc l'inverse ici pour cette seule ligne. Réversible via `down()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('type_documents')->where('code', 'SYLLABUS_FILIERES')->update(['actif' => true]);
    }

    public function down(): void
    {
        DB::table('type_documents')->where('code', 'SYLLABUS_FILIERES')->update(['actif' => false]);
    }
};
