<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Mises à jour de l'application (Administration > Mises à jour) — demande
 * explicite du client ("y'a t'il une possibilité de mettre une option de
 * mise à jour dans l'administration" -> "Mise à jour de l'application
 * elle-même"). Réservé en dur au rôle admin, comme Sauvegardes/Corbeilles/
 * Mode maintenance (voir leurs contrôleurs).
 *
 * Choix d'architecture, compte tenu du contexte réel de déploiement (une
 * seule installation, sur l'ordinateur du client, sans serveur de mise à
 * jour en ligne ni accès shell à distance pour cette session) : PAS de
 * vérification automatique "en ligne" d'une nouvelle version (il n'existe
 * aucun serveur de ce type pour cette plateforme) — l'administrateur
 * dépose ici un paquet .zip préparé par le développeur (reçu par un autre
 * moyen, ex. par message), et cet écran se charge de l'appliquer
 * correctement et en sécurité :
 *
 *  1. Sauvegarde du projet (code source) AVANT toute modification — réutilise
 *     la même commande que SauvegardeController::storeProjet() ("ingridd:
 *     sauvegarde-projet"), pour pouvoir revenir en arrière manuellement en
 *     cas de problème (restaurer cette archive) même si cet écran lui-même
 *     ne propose pas de rollback automatique.
 *  2. Mode maintenance activé (voir App\Http\Controllers\
 *     MaintenanceController) pendant l'opération.
 *  3. Extraction du paquet PAR-DESSUS l'application (voir extraire() : exclut
 *     systématiquement .env/storage/.git/node_modules/public/storage, quel
 *     que soit le contenu du paquet — protège les données/secrets réels même
 *     en cas d'erreur de préparation du paquet).
 *  4. Migrations (`migrate --force`) puis vidage des caches (`optimize:clear`
 *     + réinitialisation d'OPcache si disponible, pour que le nouveau code
 *     soit bien celui exécuté dès la requête suivante).
 *  5. Mode maintenance désactivé automatiquement SI tout s'est bien passé —
 *     reste actif en cas d'échec (voir le bloc catch ci-dessous), le temps
 *     de comprendre ce qui s'est passé plutôt que de rouvrir une application
 *     potentiellement dans un état incohérent.
 *
 * Chaque tentative est journalisée dans storage/app/mises-a-jour-journal.json
 * (voir journaliser()) : un simple fichier, pas une table — aucune requête
 * en base n'est garantie possible si la mise à jour a justement cassé la
 * connexion à la base de données.
 */
class MiseAJourController extends Controller
{
    public function index(): View
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        $cheminVersion = storage_path('app/version.txt');
        $version = is_file($cheminVersion) ? trim((string) file_get_contents($cheminVersion)) : null;

        $cheminJournal = storage_path('app/mises-a-jour-journal.json');
        $journal = is_file($cheminJournal)
            ? (json_decode((string) file_get_contents($cheminJournal), true) ?? [])
            : [];

        return view('gestion.mises-a-jour.index', [
            'version' => $version,
            'journal' => $journal,
        ]);
    }

    public function appliquer(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        $donnees = $request->validate([
            'paquet' => ['required', 'file', 'mimes:zip'],
            // Libre texte (ex. "1.4.0", "Mise à jour du 20/11/2026") plutôt
            // qu'un numéro de version strict : affiché tel quel sur cet
            // écran, aucune logique de comparaison de versions derrière.
            'version' => ['nullable', 'string', 'max:60'],
        ]);

        $secret = Str::random(40);
        $maintenanceActivee = false;
        $etapes = [];

        try {
            $etapes[] = 'Sauvegarde de sécurité du projet en cours...';

            $code = Artisan::call('ingridd:sauvegarde-projet');

            if ($code !== 0) {
                throw new \RuntimeException(
                    'La sauvegarde de sécurité a échoué — mise à jour annulée SANS toucher aux fichiers de l\'application. '
                    .trim(Artisan::output())
                );
            }

            $etapes[] = 'Sauvegarde de sécurité créée (voir Administration > Sauvegardes).';

            // Refonte des sauvegardes (07/12/2026) : la sauvegarde du projet
            // ne contient que le CODE. Une mise à jour applique aussi des
            // migrations qui modifient la BASE : on la sauvegarde donc
            // également, sinon impossible de revenir en arrière si une
            // migration se passe mal. Échec = mise à jour annulée.
            $etapes[] = 'Sauvegarde de sécurité de la base de données en cours...';
            $service = app(\App\Support\Sauvegardes\ServiceSauvegarde::class);
            $etatSauvegarde = $service->etat();
            $etatSauvegarde->demarrer('sauvegarde', 'Sauvegarde de la base avant mise à jour', Auth::user()?->name);
            $sauvegardeBase = null;

            $reussie = $service->executerEnArrierePlan($etatSauvegarde, function ($suivi) use ($service, &$sauvegardeBase) {
                $sauvegardeBase = $service->creer('base', $suivi, 'avant-maj');

                return ["Sauvegarde de la base avant mise à jour : {$sauvegardeBase['fichier']}.", $sauvegardeBase['fichier']];
            });

            if (! $reussie) {
                throw new \RuntimeException(
                    'La sauvegarde de sécurité de la base a échoué — mise à jour annulée SANS toucher aux fichiers de l\'application. '
                    .($etatSauvegarde->etat()['message'] ?? '')
                );
            }

            $etapes[] = "Sauvegarde de la base créée : {$sauvegardeBase['fichier']}.";

            Artisan::call('down', ['--secret' => $secret, '--retry' => 60]);
            $maintenanceActivee = true;
            $etapes[] = 'Mode maintenance activé.';

            $this->extraire($request->file('paquet')->getRealPath(), base_path());
            $etapes[] = "Fichiers de l'application mis à jour.";

            // Sans ceci, PHP peut continuer à exécuter le code mis en cache
            // AVANT l'extraction (bytecode OPcache) au lieu du nouveau code
            // qu'on vient d'écrire sur le disque — disponible seulement si
            // l'extension OPcache est active côté serveur.
            if (function_exists('opcache_reset')) {
                opcache_reset();
            }

            Artisan::call('migrate', ['--force' => true]);
            $etapes[] = 'Migrations appliquées : '.(trim(Artisan::output()) ?: 'rien à migrer.');

            Artisan::call('optimize:clear');
            $etapes[] = 'Caches vidés.';

            if (! empty($donnees['version'])) {
                file_put_contents(storage_path('app/version.txt'), $donnees['version']);
                $etapes[] = "Version affichée mise à jour : « {$donnees['version']} ».";
            }

            Artisan::call('up');
            $etapes[] = 'Mode maintenance désactivé — mise à jour terminée.';

            $this->journaliser(true, $etapes);

            return redirect()->route('gestion.mises-a-jour.index')
                ->with('succes', 'Mise à jour appliquée avec succès.');
        } catch (\Throwable $exception) {
            report($exception);
            $etapes[] = 'ÉCHEC : '.$exception->getMessage();
            $this->journaliser(false, $etapes);

            // Si la maintenance a bien été activée avant l'échec, elle reste
            // VOLONTAIREMENT active (on ne sait pas dans quel état sont les
            // fichiers après une extraction interrompue) — voir le journal
            // sur cet écran pour le détail de ce qui a été fait avant
            // l'échec, et Administration > Mode maintenance pour la
            // désactiver une fois le problème résolu. Redirection via le
            // secret (même mécanique que MaintenanceController::activer())
            // pour que CET administrateur ne reste pas lui-même bloqué
            // dehors. Si l'échec est survenu AVANT l'activation de la
            // maintenance (ex. sauvegarde de sécurité ratée), rien n'a
            // changé sur le serveur : une simple redirection normale suffit.
            if ($maintenanceActivee) {
                return redirect($secret);
            }

            return back()->withErrors([
                'miseAJour' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Extrait `$cheminZip` par-dessus `$destination`, en ignorant
     * systématiquement les chemins sensibles ci-dessous — quel que soit le
     * contenu réel du paquet (même en cas d'erreur de préparation côté
     * développeur, ces chemins ne sont JAMAIS écrasés depuis cet écran).
     * Protection supplémentaire contre un chemin contenant ".." (évite
     * d'écrire en dehors de `$destination` avec une archive corrompue ou
     * malveillante).
     */
    protected function extraire(string $cheminZip, string $destination): void
    {
        $exclusions = ['.env', 'storage/', '.git/', 'node_modules/', 'public/storage'];

        $zip = new \ZipArchive();

        if ($zip->open($cheminZip) !== true) {
            throw new \RuntimeException("Impossible d'ouvrir le paquet de mise à jour : fichier .zip invalide ou corrompu.");
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nom = $zip->getNameIndex($i);

                if ($nom === false || str_contains($nom, '..')) {
                    continue;
                }

                $ignore = false;

                foreach ($exclusions as $prefixe) {
                    if ($nom === $prefixe || str_starts_with($nom, $prefixe)) {
                        $ignore = true;

                        break;
                    }
                }

                if ($ignore) {
                    continue;
                }

                $cible = $destination.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, rtrim($nom, '/'));

                // Une entrée de dossier dans un zip se termine toujours par
                // "/" — rien d'autre à faire que s'assurer qu'il existe.
                if (str_ends_with($nom, '/')) {
                    if (! is_dir($cible)) {
                        mkdir($cible, 0755, true);
                    }

                    continue;
                }

                $dossierParent = dirname($cible);

                if (! is_dir($dossierParent)) {
                    mkdir($dossierParent, 0755, true);
                }

                $contenu = $zip->getFromIndex($i);

                if ($contenu === false) {
                    throw new \RuntimeException("Échec de lecture de « {$nom} » dans le paquet de mise à jour.");
                }

                file_put_contents($cible, $contenu);
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Journal des tentatives de mise à jour — simple fichier JSON (les 30
     * plus récentes conservées), jamais une table en base : si une mise à
     * jour casse justement la connexion à la base de données, le journal de
     * CETTE tentative doit quand même pouvoir être écrit et relu.
     *
     * @param  array<int, string>  $etapes
     */
    protected function journaliser(bool $succes, array $etapes): void
    {
        $chemin = storage_path('app/mises-a-jour-journal.json');

        $historique = is_file($chemin)
            ? (json_decode((string) file_get_contents($chemin), true) ?? [])
            : [];

        array_unshift($historique, [
            'date' => now()->toIso8601String(),
            'succes' => $succes,
            'etapes' => $etapes,
            'par' => Auth::user()?->name,
        ]);

        $historique = array_slice($historique, 0, 30);

        file_put_contents(
            $chemin,
            json_encode($historique, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }
}
