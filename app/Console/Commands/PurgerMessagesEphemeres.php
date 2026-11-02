<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * La messagerie (Administration > Messagerie) a été entièrement retirée de
 * l'application (demande explicite du client, "supprime la messagerie de
 * façon générale") : plus de route, de lien de menu, de réglage ("Messages
 * éphémères") ni de planification (voir routes/console.php, qui n'appelle
 * plus cette commande). Les tables `conversations`/`messages`/
 * `conversation_lectures` et la colonne `purge_messagerie_jours` de
 * `parametres` ont été supprimées par une migration dédiée — voir son
 * docblock.
 *
 * Cette classe est laissée en l'état (vidée de toute logique) plutôt que
 * supprimée du disque : voir le docblock de
 * Tests\Feature\MessagerieControllerTest pour la liste complète des fichiers
 * qui peuvent être supprimés sans risque dès qu'un accès direct au disque
 * est disponible. Le signature reste enregistrée (découverte automatique du
 * dossier Commands par Laravel) mais ne fait plus rien, pour qu'un appel
 * manuel resté dans un script/une documentation externe échoue proprement
 * plutôt que d'interroger une table qui n'existe plus.
 */
class PurgerMessagesEphemeres extends Command
{
    protected $signature = 'ingridd:purger-messages-ephemeres';

    protected $description = 'Commande retirée : la messagerie a été entièrement supprimée de la plateforme';

    public function handle(): int
    {
        $this->info('La messagerie a été retirée de la plateforme : cette commande ne fait plus rien.');

        return self::SUCCESS;
    }
}
