<?php

namespace App\Support;

/**
 * Nombre de lignes par page des listes (07/12/2026) : chaque écran garde son
 * nombre habituel par défaut, et l'utilisateur peut choisir 10, 25, 50 ou
 * 100 dans le pied du tableau (?par_page=..., voir le composant
 * resources/views/components/pied-liste.blade.php).
 */
class ParPage
{
    public const CHOIX = [10, 25, 50, 100];

    public static function valeur(int $defaut): int
    {
        $demande = (int) request()->query('par_page');

        return in_array($demande, self::choix($defaut), true) ? $demande : $defaut;
    }

    /** @return array<int, int> */
    public static function choix(int $defaut): array
    {
        $choix = array_unique(array_merge(self::CHOIX, [$defaut]));
        sort($choix);

        return array_values($choix);
    }
}
