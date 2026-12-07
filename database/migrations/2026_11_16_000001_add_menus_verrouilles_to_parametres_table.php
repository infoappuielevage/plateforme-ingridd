<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verrouillage de menu (générique) — demande explicite du client
 * ("integre l'option verrouillage de menue dans l'admin pour me permettre
 * de verrouiller un menu (un menu verrouiller est visible mais
 * innaccessible)"). Liste JSON des clés App\Support\ResourceAccess::
 * RESSOURCES actuellement verrouillées, réglable depuis Administration >
 * Paramètres > Verrouillage des menus (voir App\Support\VerrouillageMenu et
 * App\Http\Middleware\VerifierMenuNonVerrouille pour le détail du
 * mécanisme) — MÊME PRINCIPE que `types_fichiers_autorises` déjà sur cette
 * table (colonne JSON, nullable, NULL == tableau vide == rien de verrouillé
 * tant que l'administrateur n'a rien coché).
 *
 * DÉLIBÉRÉMENT SÉPARÉ de `verrouillage_annee_academique_id`/
 * `verrouillage_date` ci-dessus sur cette même table (App\Support\
 * Verrouillage) : ce mécanisme-ci verrouille des DOCUMENTS individuels
 * selon des seuils, celui-ci verrouille un ÉCRAN ENTIER en un geste —
 * deux concepts différents, jamais fusionnés (voir le docblock de
 * VerrouillageMenu pour pourquoi un seul des deux peut s'appuyer sur
 * ResourceAccess::can() sans casser l'autre).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->json('menus_verrouilles')->nullable()->after('verrouillage_date');
        });
    }

    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->dropColumn('menus_verrouilles');
        });
    }
};
