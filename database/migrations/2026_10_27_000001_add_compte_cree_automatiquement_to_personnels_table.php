<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ressources humaines > Personnel — demande explicite du client : "il y a
 * des personnel qui ont d'autres rôles dans le système (ex. secrétaire,
 * chargée de cours...)". App\Http\Controllers\PersonnelController::store()
 * ne pouvait QUE créer un nouveau compte de connexion avec chaque fiche —
 * si la personne avait déjà un compte pour un autre usage (secrétariat,
 * chargée de cours...), la fiche en créait un second, en double.
 *
 * Désormais, à la création, l'administrateur peut choisir de LIER la fiche
 * à un compte déjà existant plutôt que d'en créer un nouveau (voir
 * PersonnelController::store()/create()). `compte_cree_automatiquement`
 * distingue les deux cas, pour une seule raison concrète :
 * PersonnelController::forceDestroy()/viderCorbeille() supprime le compte
 * lié en même temps que la fiche (cohérent quand ce compte a été créé
 * SPÉCIALEMENT pour elle) — mais ne doit JAMAIS supprimer un compte
 * préexistant, partagé avec d'autres usages de la plateforme, simplement
 * parce que sa fiche personnel a été supprimée définitivement.
 *
 * `default(true)` : toutes les fiches déjà créées avant cette colonne
 * (migration 2026_10_15_000002) l'ont forcément été par la voie "nouveau
 * compte", seule possible jusqu'ici — comportement inchangé pour elles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personnels', function (Blueprint $table) {
            $table->boolean('compte_cree_automatiquement')->default(true)->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('personnels', function (Blueprint $table) {
            $table->dropColumn('compte_cree_automatiquement');
        });
    }
};
