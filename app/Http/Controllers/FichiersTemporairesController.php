<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Formatage;
use FilesystemIterator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Fichiers temporaires & cache (Administration > Système > Fichiers
 * temporaires & cache) — demande explicite du client ("intégrer la gestion
 * des fichiers temporaires, le nettoyage du cache"), pour faire depuis cet
 * écran ce qu'il aurait fallu faire jusqu'ici en ligne de commande sur le
 * serveur (même esprit que Mode maintenance / Mises à jour, voir leurs
 * contrôleurs — MaintenanceController, MiseAJourController). Réservé en dur
 * au rôle admin, comme ces deux écrans.
 *
 * Deux actions volontairement séparées, chacune sans risque pour les
 * données de la plateforme :
 *
 *  - viderCache() : ne touche qu'aux fichiers de cache/compilation que
 *    Laravel régénère tout seul au prochain accès (configuration, routes,
 *    vues compilées, cache applicatif — voir `php artisan optimize:clear`,
 *    déjà utilisé par MiseAJourController après une mise à jour). Rien
 *    d'irréversible : au pire, la toute première page après le nettoyage
 *    est un peu plus lente à charger, le temps que Laravel recompile.
 *
 *  - nettoyerFichiersTemporaires() : supprime les fichiers de travail
 *    laissés dans storage/app/sauvegardes-tmp par une sauvegarde interrompue
 *    (plantage, coupure de courant, redémarrage du serveur en plein milieu
 *    — voir App\Console\Commands\CreerSauvegarde::nettoyerDebrisAnciens(),
 *    qui ne le fait jusqu'ici qu'au DÉBUT de la sauvegarde SUIVANTE). Ce
 *    bouton permet de le faire à la demande, sans attendre la prochaine
 *    sauvegarde. Jamais de documents ni de sauvegardes déjà terminées dans
 *    ce dossier : seulement des fichiers de travail intermédiaires (dump
 *    MySQL temporaire, archive .zip en cours de constitution).
 */
class FichiersTemporairesController extends Controller
{
    /**
     * Dossiers de cache Laravel vidés par `optimize:clear` (voir
     * viderCache() ci-dessous) — listés ici uniquement pour donner une idée
     * de la place qu'ils occupent avant de vider, jamais lus/écrits
     * directement en dehors de cet aperçu.
     *
     * @var array<string, string> libellé => chemin relatif à storage/ (ou
     *      "base:" + chemin relatif à la racine du projet)
     */
    protected const DOSSIERS_CACHE = [
        'Configuration et routes' => 'base:bootstrap/cache',
        'Vues compilées' => 'framework/views',
        'Cache applicatif' => 'framework/cache',
    ];

    public function index(): View
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        return view('gestion.fichiers-temporaires.index', [
            'dossiersCache' => $this->tailleDossiersCache(),
            'fichiersTemporaires' => $this->resumeFichiersTemporaires(),
        ]);
    }

    public function viderCache(): RedirectResponse
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        try {
            Artisan::call('optimize:clear');
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors([
                'fichiers_temporaires' => 'Erreur inattendue : '.$exception->getMessage(),
            ]);
        }

        return back()->with('succes', 'Cache vidé (configuration, routes, vues compilées, cache applicatif). La plateforme reste utilisable normalement : tout est régénéré automatiquement au prochain accès.');
    }

    public function nettoyerFichiersTemporaires(): RedirectResponse
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        // Jamais pendant une sauvegarde ou une restauration : ses fichiers
        // de travail sont peut-être en cours d'utilisation.
        if (app(\App\Support\Sauvegardes\ServiceSauvegarde::class)->etat()->operationEnCours()) {
            return back()->withErrors([
                'fichiers_temporaires' => 'Une sauvegarde ou une restauration est en cours : réessayez une fois terminée.',
            ]);
        }

        $nombreSupprimes = 0;

        foreach ($this->fichiersTemporaires() as $chemin) {
            if (is_dir($chemin)) {
                \App\Support\Sauvegardes\ArchiveSauvegarde::supprimerDossier($chemin);
                $nombreSupprimes += is_dir($chemin) ? 0 : 1;
            } elseif (is_file($chemin) && @unlink($chemin)) {
                $nombreSupprimes++;
            }
        }

        return back()->with('succes', $nombreSupprimes > 0
            ? "Fichiers temporaires supprimés : {$nombreSupprimes}."
            : 'Aucun fichier temporaire à supprimer : le dossier est déjà vide.');
    }

    /** @return array<string, string> libellé => taille déjà formatée (voir App\Support\Formatage::octets()) */
    protected function tailleDossiersCache(): array
    {
        $tailles = [];

        foreach (self::DOSSIERS_CACHE as $libelle => $dossierRelatif) {
            $chemin = str_starts_with($dossierRelatif, 'base:')
                ? base_path(substr($dossierRelatif, 5))
                : storage_path($dossierRelatif);

            $tailles[$libelle] = Formatage::octets($this->tailleDossier($chemin));
        }

        return $tailles;
    }

    /** @return array{nombre: int, taille: string} */
    protected function resumeFichiersTemporaires(): array
    {
        $nombre = 0;
        $octets = 0;

        foreach ($this->fichiersTemporaires() as $chemin) {
            $nombre++;
            $octets += is_dir($chemin) ? $this->tailleDossier($chemin) : ((int) @filesize($chemin));
        }

        return ['nombre' => $nombre, 'taille' => Formatage::octets($octets)];
    }

    /**
     * Restes d'opérations interrompues (refonte des sauvegardes, 07/12/2026) :
     *  - storage/app/sauvegardes-tmp/* : ancien dossier de travail (encore
     *    utilisé par la sauvegarde du projet) ;
     *  - storage/app/sauvegardes/.travail-* et *.partiel : export de la base
     *    et archive inachevés ;
     *  - documents.restauration-* / documents.avant-restauration-* : dossiers
     *    laissés par une restauration des documents interrompue.
     *
     * @return array<int, string> chemins (fichiers ou dossiers)
     */
    protected function fichiersTemporaires(): array
    {
        $service = app(\App\Support\Sauvegardes\ServiceSauvegarde::class);
        $dossierSauvegardes = $service->dossier();
        $documents = $service->dossierDocuments();

        $chemins = array_merge(
            array_filter(glob(storage_path('app/sauvegardes-tmp').DIRECTORY_SEPARATOR.'*') ?: [], 'is_file'),
            glob($dossierSauvegardes.DIRECTORY_SEPARATOR.'.travail-*') ?: [],
            glob($dossierSauvegardes.DIRECTORY_SEPARATOR.'*.partiel') ?: [],
            array_filter(glob($documents.'.restauration-*') ?: [], 'is_dir'),
            array_filter(glob($documents.'.avant-restauration-*') ?: [], 'is_dir'),
        );

        return array_values(array_unique($chemins));
    }

    protected function tailleDossier(string $dossier): int
    {
        if (! is_dir($dossier)) {
            return 0;
        }

        $octets = 0;

        $iterateur = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterateur as $fichier) {
            if ($fichier->isFile()) {
                $octets += $fichier->getSize();
            }
        }

        return $octets;
    }
}
