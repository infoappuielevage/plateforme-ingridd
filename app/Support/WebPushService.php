<?php

namespace App\Support;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Envoi des notifications "Web Push" du navigateur (demande explicite du
 * client, "intégrer des notifications push") — s'appuie sur la librairie
 * minishlink/web-push (à installer : `composer require minishlink/web-push:^9.0`,
 * pas encore présente dans vendor/ au moment où ce fichier est écrit, donc
 * jamais exécutée/vérifiée dans ce sandbox — seulement lintée avec `php -l`).
 *
 * Tant que VAPID_PUBLIC_KEY/VAPID_PRIVATE_KEY (voir config/webpush.php) ne
 * sont pas renseignées, configure() renvoie `null` et App\Notifications\
 * Channels\WebPushChannel n'envoie simplement rien — pas d'erreur bloquante
 * pour les installations qui n'ont pas encore activé le Web Push.
 *
 * Envoi SYNCHRONE (pas de job en file d'attente) : rien ne garantit qu'un
 * worker (`php artisan queue:work`) tourne en continu sur le poste du
 * client — un envoi mis en file risquerait de ne jamais partir. Un envoi
 * push reste rapide (quelques requêtes HTTP vers Chrome/Firefox/Edge), donc
 * le faire sur la requête en cours est acceptable ici.
 */
class WebPushService
{
    public function configure(): ?WebPush
    {
        $publicKey = config('webpush.public_key');
        $privateKey = config('webpush.private_key');

        if (! $publicKey || ! $privateKey) {
            return null;
        }

        return new WebPush([
            'VAPID' => [
                'subject' => config('webpush.subject'),
                'publicKey' => $publicKey,
                'privateKey' => $privateKey,
            ],
        ]);
    }

    /**
     * Envoie `$donnees` (titre/message/url...) à TOUS les abonnements
     * (navigateurs/appareils) de $utilisateur. Supprime automatiquement les
     * abonnements expirés/invalides (navigateur désinstallé, permission
     * révoquée...) d'après le rapport renvoyé par chaque envoi — évite de
     * ré-essayer indéfiniment un abonnement mort.
     */
    public function envoyerA(User $utilisateur, array $donnees): void
    {
        $webPush = $this->configure();

        if (! $webPush) {
            return;
        }

        $abonnements = PushSubscription::where('user_id', $utilisateur->id)->get();

        if ($abonnements->isEmpty()) {
            return;
        }

        $payload = json_encode($donnees);

        foreach ($abonnements as $abonnement) {
            $webPush->queueNotification(
                Subscription::create([
                    'endpoint' => $abonnement->endpoint,
                    'publicKey' => $abonnement->cle_publique,
                    'authToken' => $abonnement->jeton_auth,
                ]),
                $payload
            );
        }

        foreach ($webPush->flush() as $rapport) {
            if ($rapport->isSuccess()) {
                continue;
            }

            if ($rapport->isSubscriptionExpired()) {
                PushSubscription::where('user_id', $utilisateur->id)
                    ->where('endpoint', $rapport->getEndpoint())
                    ->delete();

                continue;
            }

            Log::warning('Échec envoi notification Web Push.', [
                'user_id' => $utilisateur->id,
                'endpoint' => $rapport->getEndpoint(),
                'raison' => $rapport->getReason(),
            ]);
        }
    }
}
