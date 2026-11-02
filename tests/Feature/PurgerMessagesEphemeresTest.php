<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * La messagerie et sa purge automatique (App\Console\Commands\
 * PurgerMessagesEphemeres) ont été entièrement retirées de l'application
 * (demande explicite du client, "supprime la messagerie de façon générale")
 * — voir le docblock de MessagerieControllerTest::class pour le détail
 * complet de ce qui a été retiré et des fichiers qui peuvent être supprimés
 * du disque sans risque.
 */
class PurgerMessagesEphemeresTest extends TestCase
{
    // Intentionnellement sans test : voir le docblock de la classe.
}
