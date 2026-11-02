<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * La messagerie (Administration > Messagerie — App\Http\Controllers\
 * MessagerieController, App\Models\Conversation/Message/ConversationLecture)
 * a été entièrement retirée de l'application (demande explicite du client,
 * "supprime la messagerie de façon générale") : routes, liens de menu, badge
 * "non lus", section de réglages ("Messages éphémères") et commande planifiée
 * associée (App\Console\Commands\PurgerMessagesEphemeres) ont tous été
 * retirés — voir la migration qui supprime les tables `conversations`/
 * `messages`/`conversation_lectures` et la colonne `purge_messagerie_jours`.
 *
 * Cette classe de test est laissée volontairement VIDE (aucune méthode
 * test_*) plutôt que supprimée : ce contrôleur n'a plus accès à l'outil
 * d'édition de fichiers du client pour retirer des fichiers de son disque,
 * seulement pour en modifier le contenu. Ce fichier — ainsi que
 * PurgerMessagesEphemeresTest.php, App\Http\Controllers\MessagerieController,
 * App\Models\Conversation/Message/ConversationLecture,
 * App\Console\Commands\PurgerMessagesEphemeres,
 * App\Notifications\NouveauMessageNotification/AnnonceAdministrateurNotification
 * et tout resources/views/gestion/messagerie/ — peuvent être supprimés sans
 * risque dès qu'un accès direct au disque est disponible : plus aucun code ne
 * les référence.
 */
class MessagerieControllerTest extends TestCase
{
    // Intentionnellement sans test : voir le docblock de la classe.
}
