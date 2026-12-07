<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refonte des sauvegardes (07/12/2026) :
 *
 *  - frequence_sauvegarde_documents : rythme propre à la sauvegarde des
 *    DOCUMENTS (lourde), séparé de celui de la base (léger, réglé par
 *    frequence_sauvegarde_auto). NULL = hebdomadaire (voir
 *    Parametre::frequenceSauvegardeDocumentsEffective()).
 *  - rappel_copie_externe_jours : délai après lequel un rappel invite à
 *    télécharger une sauvegarde pour la garder hors du serveur. NULL = 7
 *    jours ; 0 = rappel désactivé.
 *
 * Nullable, sans valeur par défaut SQL : une ligne existante reçoit NULL,
 * interprété par les méthodes "...Effective()" du modèle (même principe que
 * les autres réglages ajoutés après coup).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            if (! Schema::hasColumn('parametres', 'frequence_sauvegarde_documents')) {
                $table->string('frequence_sauvegarde_documents', 20)->nullable();
            }

            if (! Schema::hasColumn('parametres', 'rappel_copie_externe_jours')) {
                $table->unsignedSmallInteger('rappel_copie_externe_jours')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->dropColumn(['frequence_sauvegarde_documents', 'rappel_copie_externe_jours']);
        });
    }
};
