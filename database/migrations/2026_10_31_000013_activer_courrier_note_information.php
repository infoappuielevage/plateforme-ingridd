<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Gestion des courriers" et "gestion des notes d'information" — demande
 * explicite du client, voir le docblock de database/seeders/TypeDocumentSeeder.php
 * (CONFIGURATION/CODES_ACTIFS_PAR_DEFAUT, mis à jour en même temps). Même
 * mécanisme déjà en place pour ATTESTATION : `actif = true` +
 * `epingle_secretariat = true` donne directement un lien dans le menu
 * "Secrétariat" (voir resources/views/layouts/gestion.blade.php) et une page
 * de liste/dépôt/téléchargement déjà fonctionnelle, réutilisant entièrement
 * App\Http\Controllers\SecretariatController/DocumentController — AUCUN
 * nouveau contrôleur/vue/route nécessaire pour ce volet.
 *
 * Une MIGRATION plutôt qu'un simple ajout dans TypeDocumentSeeder::
 * CODES_ACTIFS_PAR_DEFAUT (fait en même temps, voir son docblock) : ce
 * tableau ne s'applique qu'à une ligne qui n'existe pas encore — COURRIER et
 * NOTE_INFORMATION existent déjà dans $types (désactivés et non épinglés
 * jusqu'ici), il faut donc les réactiver explicitement ici pour une base
 * déjà en service. Réversible via `down()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('type_documents')
            ->whereIn('code', ['COURRIER', 'NOTE_INFORMATION'])
            ->update(['actif' => true, 'epingle_secretariat' => true]);
    }

    public function down(): void
    {
        DB::table('type_documents')
            ->whereIn('code', ['COURRIER', 'NOTE_INFORMATION'])
            ->update(['actif' => false, 'epingle_secretariat' => false]);
    }
};
