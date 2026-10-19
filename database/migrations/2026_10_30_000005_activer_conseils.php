<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CONSEIL_SCIENTIFIQUE et CONSEIL_ETABLISSEMENT reçoivent désormais chacun
 * leur propre écran dédié (demande explicite du client, "on a la gestion du
 * conseil scientifique et la gestion du conseil d'établissement" — voir
 * App\Http\Controllers\ConseilController) — comme SYLLABUS_FILIERES/
 * PV_REUNION/CONTRAT avant eux (voir 2026_10_29_000003_activer_syllabus_filieres.php),
 * ils doivent donc redevenir `actif` pour apparaître dans le menu "Documents
 * > Types de documents" et le filtre "Type" de "Tous les documents" (voir
 * App\Support\MenuDocuments) — deux usages qui restent indépendants des
 * écrans dédiés eux-mêmes.
 *
 * Une MIGRATION plutôt qu'un simple ajout dans TypeDocumentSeeder::
 * CODES_ACTIFS_PAR_DEFAUT : ce tableau ne s'applique qu'à une ligne qui
 * n'existe pas encore — sur la base déjà en service, ces deux codes ont été
 * désactivés une fois pour toutes par la migration
 * 2026_10_06_000001_desactiver_types_document_non_prioritaires, il faut donc
 * l'inverse ici pour ces deux lignes précises. Réversible via `down()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('type_documents')->whereIn('code', ['CONSEIL_SCIENTIFIQUE', 'CONSEIL_ETABLISSEMENT'])->update(['actif' => true]);
    }

    public function down(): void
    {
        DB::table('type_documents')->whereIn('code', ['CONSEIL_SCIENTIFIQUE', 'CONSEIL_ETABLISSEMENT'])->update(['actif' => false]);
    }
};
