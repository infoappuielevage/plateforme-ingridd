<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suppression d'un message (Administration > Messagerie) — demande
 * explicite du client ("on ne peut pas supprimer un message ou une
 * discussion sur la messagerie"). Voir App\Models\Message et
 * App\Http\Controllers\MessagerieController::supprimerMessage().
 *
 * VOLONTAIREMENT un timestamp dédié plutôt que SoftDeletes (`deleted_at`) :
 * un message supprimé reste visible dans le fil (bulle remplacée par
 * "Message supprimé", comme la plupart des messageries grand public) au
 * lieu de disparaître de la liste — SoftDeletes masquerait la ligne des
 * requêtes par défaut, ce qui casserait le fil (numérotation/ordre des
 * bulles) pour tout le monde dans la conversation. `contenu`/`titre` sont
 * vidés au moment de la suppression (voir le contrôleur) : `supprime_le`
 * sert uniquement à savoir QUAND/SI remplacer l'affichage par le texte de
 * substitution, jamais à retrouver le contenu d'origine.
 *
 * Même colonne réutilisée par la purge automatique des messages éphémères
 * (voir App\Console\Commands\PurgerMessagesEphemeres et
 * Parametre::purge_messagerie_jours) : un message auto-purgé passe par
 * exactement le même mécanisme qu'une suppression manuelle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->timestamp('supprime_le')->nullable()->after('contenu');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('supprime_le');
        });
    }
};
