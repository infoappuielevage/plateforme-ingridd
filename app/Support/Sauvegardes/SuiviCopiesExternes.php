<?php

namespace App\Support\Sauvegardes;

use App\Models\Parametre;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Suivi des copies HORS du serveur — refonte des sauvegardes (07/12/2026).
 *
 * Une sauvegarde qui reste uniquement sur l'hébergement disparaît avec lui
 * (piratage, compte suspendu, disque perdu...). On note donc la date de
 * chaque téléchargement d'une sauvegarde (et de chaque sauvegarde importée
 * depuis un ordinateur, qui existe forcément ailleurs) ; l'écran
 * Sauvegardes, le tableau de bord et les notifications rappellent de
 * télécharger une sauvegarde quand la dernière copie externe est trop
 * ancienne (délai réglable : Administration > Paramètres > Sauvegardes).
 */
class SuiviCopiesExternes
{
    protected const FICHIER = '.copies-externes.json';

    /** @return array<string, string> nom de la sauvegarde => date ISO 8601 */
    public static function liste(): array
    {
        $disque = Storage::disk('sauvegardes');

        if (! $disque->exists(self::FICHIER)) {
            return [];
        }

        $donnees = json_decode((string) $disque->get(self::FICHIER), true);

        return is_array($donnees) ? array_filter($donnees, 'is_string') : [];
    }

    public static function enregistrer(string $nom): void
    {
        $liste = self::liste();
        $liste[$nom] = now()->toIso8601String();

        // Ne garder que les sauvegardes encore présentes (+ la dernière date
        // connue, utile même si la sauvegarde a depuis été supprimée).
        $presentes = array_flip(app(ServiceSauvegarde::class)->fichiersZip());
        $derniere = self::derniereDate($liste);
        $liste = array_intersect_key($liste, $presentes);
        $liste['__derniere__'] = $derniere?->toIso8601String() ?? now()->toIso8601String();

        Storage::disk('sauvegardes')->put(self::FICHIER, json_encode($liste, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public static function derniere(): ?Carbon
    {
        return self::derniereDate(self::liste());
    }

    /**
     * Rappel à afficher, ou null si tout va bien (ou rappel désactivé, ou
     * aucune sauvegarde de données encore créée).
     */
    public static function rappel(): ?string
    {
        $jours = Parametre::actuel()->rappelCopieExterneJoursEffectif();

        if ($jours <= 0) {
            return null;
        }

        $service = app(ServiceSauvegarde::class);

        if ($service->derniere('base', 'documents', 'complete') === null) {
            return null;
        }

        $derniere = self::derniere();

        if ($derniere === null) {
            return "Aucune sauvegarde n'a encore été téléchargée : elles n'existent que sur ce serveur. Téléchargez-en une et gardez-la sur un autre support (ordinateur, clé USB, Google Drive...).";
        }

        if ($derniere->lt(now()->subDays($jours))) {
            return 'Dernière copie hors du serveur : '.$derniere->format('d/m/Y').' ('.$derniere->diffForHumans().'). Téléchargez une sauvegarde récente et gardez-la sur un autre support.';
        }

        return null;
    }

    /** @param  array<string, string>  $liste */
    protected static function derniereDate(array $liste): ?Carbon
    {
        $dates = array_filter(array_map(function (string $date) {
            try {
                return Carbon::parse($date);
            } catch (\Throwable) {
                return null;
            }
        }, $liste));

        if ($dates === []) {
            return null;
        }

        usort($dates, fn (Carbon $a, Carbon $b) => $a <=> $b);

        return end($dates);
    }
}
