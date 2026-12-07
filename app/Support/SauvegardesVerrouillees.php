<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Verrouillage de sauvegardes contre la suppression — demande explicite du
 * client ("pour la gestion des sauvegarde propose moi mieu... une
 * sauvegarde de la base de donnée avec une option verrouillage et
 * restauration"), protège une sauvegarde à la fois contre la suppression
 * MANUELLE (voir App\Http\Controllers\SauvegardeController::destroy()) ET
 * contre la purge AUTOMATIQUE par ancienneté (voir App\Console\Commands\
 * CreerSauvegarde::purgerAnciennes()).
 *
 * Pas de table Eloquent pour les sauvegardes elles-mêmes (voir le docblock
 * de SauvegardeController : ce sont de simples fichiers sur le disque
 * `sauvegardes`, voir config/filesystems.php) : la liste des noms
 * verrouillés est donc elle aussi un simple fichier JSON sur ce même
 * disque, jamais renvoyé par SauvegardeController::lister() (qui ne garde
 * que les fichiers ".zip", voir son filtre str_ends_with()).
 */
class SauvegardesVerrouillees
{
    protected const FICHIER = '.verrouillees.json';

    /** @return array<int, string> */
    public static function liste(): array
    {
        if (! Storage::disk('sauvegardes')->exists(self::FICHIER)) {
            return [];
        }

        $contenu = json_decode(Storage::disk('sauvegardes')->get(self::FICHIER) ?: '[]', true);

        return is_array($contenu) ? array_values(array_filter($contenu, 'is_string')) : [];
    }

    public static function estVerrouillee(string $nom): bool
    {
        return in_array($nom, self::liste(), true);
    }

    public static function verrouiller(string $nom): void
    {
        $liste = self::liste();

        if (! in_array($nom, $liste, true)) {
            $liste[] = $nom;
            self::enregistrer($liste);
        }
    }

    public static function deverrouiller(string $nom): void
    {
        self::enregistrer(array_values(array_diff(self::liste(), [$nom])));
    }

    /** @param  array<int, string>  $liste */
    protected static function enregistrer(array $liste): void
    {
        Storage::disk('sauvegardes')->put(self::FICHIER, json_encode(array_values($liste)));
    }
}
