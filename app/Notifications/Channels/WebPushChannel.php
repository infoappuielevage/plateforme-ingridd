<?php

namespace App\Notifications\Channels;

use App\Support\WebPushService;
use Illuminate\Notifications\Notification;

/**
 * Canal de notification Laravel "maison" pour le Web Push (demande explicite
 * du client) — voir App\Support\WebPushService pour l'envoi réel.
 *
 * Une notification n'est envoyée en push QUE si elle définit une méthode
 * `toWebPush($notifiable): array` (duck-typing via method_exists, comme le
 * fait Laravel lui-même pour `toMail`/`toArray`...) — permet à une même
 * classe de notification de personnaliser le contenu envoyé en push
 * différemment de celui stocké en base (canal `database`).
 *
 * `Notification::fake()` (utilisé partout dans les tests de ce projet)
 * intercepte AVANT que ce canal ne s'exécute — aucun mock HTTP nécessaire
 * pour tester les notifications qui utilisent ce canal.
 */
class WebPushChannel
{
    public function __construct(private WebPushService $service)
    {
    }

    public function send(mixed $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toWebPush')) {
            return;
        }

        $donnees = $notification->toWebPush($notifiable);

        if (empty($donnees)) {
            return;
        }

        $this->service->envoyerA($notifiable, $donnees);
    }
}
