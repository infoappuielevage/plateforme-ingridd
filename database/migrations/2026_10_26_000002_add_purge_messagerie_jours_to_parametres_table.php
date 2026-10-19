<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purge automatique des messages de la messagerie ("messages éphémères") —
 * demande explicite du client, réglable depuis Administration > Paramètres >
 * Messagerie, EXACTEMENT LE MÊME PRINCIPE que `purge_corbeille_jours` (voir
 * la migration 2026_10_24_000001_add_purge_corbeille_jours_to_parametres_table.php
 * et App\Console\Commands\PurgerMessagesEphemeres) : nullable, SANS valeur
 * par défaut dans App\Models\Parametre::VALEURS_PAR_DEFAUT — NULL = purge
 * désactivée, aucun message n'est jamais effacé automatiquement tant que
 * l'administrateur n'a pas explicitement renseigné un nombre de jours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->unsignedInteger('purge_messagerie_jours')->nullable()->after('purge_corbeille_jours');
        });
    }

    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->dropColumn('purge_messagerie_jours');
        });
    }
};
