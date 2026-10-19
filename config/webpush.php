<?php

/**
 * Clés VAPID pour le Web Push (demande explicite du client, "intégrer des
 * notifications push") — voir App\Support\WebPushService et
 * App\Console\Commands\GenererClesVapid, qui génère ces deux clés en une
 * commande à lancer une seule fois :
 *
 *     php artisan ingridd:generer-cles-vapid
 *
 * puis à coller dans le fichier .env (jamais à commiter en clair — même
 * principe que n'importe quel secret de ce projet). Tant que
 * VAPID_PUBLIC_KEY/VAPID_PRIVATE_KEY sont vides, WebPushService::configure()
 * renvoie `null` et aucune notification push n'est envoyée (mais la cloche
 * et le canal `database` continuent de fonctionner normalement) — pas
 * d'erreur bloquante pour les installations qui n'ont pas encore activé le
 * Web Push.
 *
 * `subject` doit être une URL ou une adresse "mailto:" jusque laquelle les
 * services push (Chrome, Firefox...) peuvent remonter en cas de souci avec
 * cette installation — l'URL de l'application elle-même convient tant
 * qu'aucune adresse dédiée n'est réglée.
 */
return [
    'public_key' => env('VAPID_PUBLIC_KEY'),
    'private_key' => env('VAPID_PRIVATE_KEY'),
    'subject' => env('VAPID_SUBJECT', config('app.url')),
];
