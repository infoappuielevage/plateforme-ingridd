<?php

namespace App\Support\Sauvegardes;

use Illuminate\Support\Carbon;

/**
 * Contrôle du planificateur (tâche cron) — refonte des sauvegardes
 * (07/12/2026).
 *
 * Les sauvegardes automatiques, alertes et purges ne tournent que si
 * l'hébergeur lance `php artisan schedule:run` régulièrement (tâche cron
 * configurée dans cPanel). Sans elle, rien ne se passe — silencieusement.
 * Le planificateur note donc chaque minute qu'il est vivant
 * (routes/console.php) ; l'écran Sauvegardes affiche s'il tourne, et les
 * instructions pour le configurer s'il ne tourne pas.
 */
class Planificateur
{
    /** Au-delà, le planificateur est considéré arrêté (tolère un cron toutes les 15 min). */
    public const MINUTES_TOLEREES = 20;

    public static function battement(): void
    {
        @file_put_contents(self::chemin(), now()->toIso8601String());
    }

    public static function dernierBattement(): ?Carbon
    {
        if (! is_file(self::chemin())) {
            return null;
        }

        try {
            return Carbon::parse(trim((string) file_get_contents(self::chemin())));
        } catch (\Throwable) {
            return null;
        }
    }

    public static function estActif(): bool
    {
        $dernier = self::dernierBattement();

        return $dernier !== null && $dernier->gt(now()->subMinutes(self::MINUTES_TOLEREES));
    }

    /** Commande à coller dans cPanel > Tâches Cron (« Une fois par minute »). */
    public static function commandeCron(): string
    {
        $php = PHP_BINARY;

        // En contexte web, PHP_BINARY désigne souvent php-fpm / lsphp, qui
        // ne convient pas à une tâche cron : on propose alors le php
        // classique des hébergements cPanel.
        if ($php === '' || preg_match('/(fpm|lsphp|cgi|httpd|apache)/i', basename($php))) {
            $php = '/usr/local/bin/php';
        }

        return 'cd '.base_path().' && '.$php.' artisan schedule:run >> /dev/null 2>&1';
    }

    protected static function chemin(): string
    {
        return storage_path('app/planificateur-battement.txt');
    }
}
