<?php

namespace App\Console\Commands;

use App\Models\Message;
use App\Models\Parametre;
use Illuminate\Console\Command;

/**
 * Purge automatique des messages de la messagerie ("messages éphémères") —
 * demande explicite du client, réglable (nombre de jours, désactivée par
 * défaut) depuis Administration > Paramètres > Messagerie — voir
 * App\Models\Parametre::$purge_messagerie_jours et sa migration. Planifiée
 * quotidiennement (voir routes/console.php), EXACTEMENT LE MÊME PRINCIPE que
 * App\Console\Commands\PurgerCorbeilles pour la corbeille.
 *
 * Contrairement à PurgerCorbeilles, pas de cascade à gérer ici (un message
 * n'a aucune ressource attachée) : "purger" un message ancien revient donc
 * exactement à ce que fait App\Http\Controllers\MessagerieController::
 * supprimerMessage() manuellement — vider titre/contenu et renseigner
 * `supprime_le`, JAMAIS supprimer la ligne elle-même (voir le docblock de la
 * migration 2026_10_26_000001_add_supprime_le_to_messages_table.php) — pour
 * que le fil garde sa forme (bulle "Message supprimé") plutôt que de voir
 * des messages disparaître silencieusement d'une conversation encore
 * ouverte.
 *
 * Aucun utilisateur authentifié dans ce contexte (tâche planifiée), mais
 * contrairement à PurgerCorbeilles cette commande ne passe par AUCUN
 * contrôleur (donc aucun abort_unless(ResourceAccess::can(...)) à
 * neutraliser) : elle touche directement App\Models\Message, un modèle
 * volontairement SANS App\Models\Concerns\Auditable (voir son docblock) —
 * rien à journaliser dans l'historique pour ces suppressions non plus,
 * cohérent avec le caractère privé de la messagerie.
 */
class PurgerMessagesEphemeres extends Command
{
    protected $signature = 'ingridd:purger-messages-ephemeres';

    protected $description = 'Supprime (texte de substitution "Message supprimé") les messages de la messagerie plus anciens que le réglage "Messages éphémères" (Administration > Paramètres > Messagerie)';

    public function handle(): int
    {
        $jours = Parametre::actuel()->purge_messagerie_jours;

        // Désactivée (réglage vide) : voir le docblock de la migration qui
        // ajoute cette colonne — c'est le réglage par défaut, aucun message
        // n'est jamais supprimé automatiquement tant que l'administrateur
        // ne l'a pas explicitement activé.
        if ($jours === null) {
            $this->info('Purge automatique de la messagerie désactivée : aucun nombre de jours n\'est renseigné dans Administration > Paramètres > Messagerie.');

            return self::SUCCESS;
        }

        try {
            return $this->purger($jours);
        } catch (\Throwable $exception) {
            // Même filet de sécurité que App\Console\Commands\PurgerCorbeilles :
            // une exception échappée d'une tâche planifiée se termine
            // silencieusement dans les journaux du planificateur.
            report($exception);
            $this->error('Erreur inattendue pendant la purge des messages éphémères : '.$exception->getMessage());

            return self::FAILURE;
        }
    }

    protected function purger(int $jours): int
    {
        $messages = Message::query()
            ->whereNull('supprime_le')
            ->where('created_at', '<', now()->subDays($jours))
            ->get();

        if ($messages->isEmpty()) {
            $this->info("Rien à purger (aucun message n'a plus de {$jours} jour(s)).");

            return self::SUCCESS;
        }

        foreach ($messages as $message) {
            $message->update(['titre' => null, 'contenu' => '', 'supprime_le' => now()]);
        }

        $this->info($messages->count()." message(s) supprimé(s) automatiquement (plus de {$jours} jour(s)).");

        return self::SUCCESS;
    }
}
