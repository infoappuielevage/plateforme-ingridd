<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/**
 * Génère UNE PAIRE de clés VAPID (publique/privée) pour le Web Push
 * (demande explicite du client, "intégrer des notifications push") — à
 * lancer UNE SEULE FOIS :
 *
 *     php artisan ingridd:generer-cles-vapid
 *
 * puis à coller dans .env (VAPID_PUBLIC_KEY/VAPID_PRIVATE_KEY, voir
 * config/webpush.php) — JAMAIS à commiter en clair dans le dépôt. Si ces
 * clés sont régénérées plus tard, tous les abonnements existants
 * (App\Models\PushSubscription) deviennent invalides : chaque navigateur
 * devra se réabonner.
 */
class GenererClesVapid extends Command
{
    protected $signature = 'ingridd:generer-cles-vapid';

    protected $description = 'Génère une paire de clés VAPID pour les notifications Web Push, à coller dans .env';

    public function handle(): int
    {
        $cles = VAPID::createVapidKeys();

        $this->info('Clés VAPID générées — copiez-les dans votre fichier .env :');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY='.$cles['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$cles['privateKey']);
        $this->newLine();
        $this->warn('Ne commitez jamais VAPID_PRIVATE_KEY dans le dépôt (même principe que n\'importe quel secret de ce projet).');

        return self::SUCCESS;
    }
}
