<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suppression de la messagerie (Administration > Messagerie) — demande
 * explicite du client, "supprime la messagerie de façon générale" : retire
 * ce que les migrations 2026_10_25_000001 à 2026_10_26_000002 avaient mis en
 * place (voir leurs docblocks pour le contexte d'origine — remplaçait
 * l'ancien écran "Annonces"). App\Http\Controllers\MessagerieController, les
 * modèles App\Models\Conversation/Message/ConversationLecture, les vues
 * resources/views/gestion/messagerie/, les notifications
 * App\Notifications\NouveauMessageNotification/AnnonceAdministrateurNotification
 * et la commande planifiée App\Console\Commands\PurgerMessagesEphemeres ont
 * tous été retirés du code applicatif à la même occasion (routes, lien de
 * menu, badge "non lus", section de réglages, planification) — cette
 * migration retire ce qui restait côté base de données.
 *
 * `messages`/`conversation_lectures` AVANT `conversations` : les deux la
 * référencent par clé étrangère (`cascadeOnDelete()`), il faut les
 * supprimer d'abord pour ne jamais laisser une contrainte pointer vers une
 * table absente (MySQL refuse de dropper une table encore référencée).
 *
 * `down()` ne recrée PAS ces tables : une fois la fonctionnalité retirée du
 * code applicatif, revenir en arrière recréerait un schéma vide qu'aucun
 * modèle/contrôleur ne sait plus utiliser — cela ne "restaurerait" rien.
 * Un vrai retour en arrière suppose de restaurer aussi le code (via le
 * contrôle de version) puis d'écrire, à ce moment-là, une migration dédiée
 * plutôt que d'inverser celle-ci.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversation_lectures');
        Schema::dropIfExists('conversations');

        if (Schema::hasColumn('parametres', 'purge_messagerie_jours')) {
            Schema::table('parametres', function (Blueprint $table) {
                $table->dropColumn('purge_messagerie_jours');
            });
        }
    }

    public function down(): void
    {
        // Volontairement irréversible — voir le docblock de la classe.
    }
};
