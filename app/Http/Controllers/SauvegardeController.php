<?php

namespace App\Http\Controllers;

use App\Models\Parametre;
use App\Models\User;
use App\Support\Formatage;
use App\Support\Sauvegardes\EtatOperation;
use App\Support\Sauvegardes\Planificateur;
use App\Support\Sauvegardes\ServiceSauvegarde;
use App\Support\Sauvegardes\SuiviCopiesExternes;
use App\Support\SauvegardesVerrouillees;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Administration > Sauvegardes — reconstruit le 07/12/2026 (demande
 * explicite du client : « integre toute et reconstruit les sauvegarde »,
 * après une déconnexion constatée en cliquant sur « Créer une sauvegarde »).
 *
 * Le travail lui-même est dans App\Support\Sauvegardes\ServiceSauvegarde.
 * Ce contrôleur ne fait plus jamais attendre le navigateur pendant une
 * opération longue : sauvegardes et restaurations s'exécutent APRÈS l'envoi
 * de la page (app()->terminating()), sous verrou (EtatOperation) ; l'écran
 * suit leur avancement en interrogeant etat() toutes les quelques secondes.
 * Avant, la sauvegarde complète tournait pendant la requête : sur
 * l'hébergement, elle dépassait le temps autorisé et la requête était
 * coupée (page d'erreur, voire session perdue).
 *
 * Réservé en dur au rôle admin : une sauvegarde contient toute la base et
 * tous les documents.
 */
class SauvegardeController extends Controller
{
    public function __construct(protected ServiceSauvegarde $service)
    {
    }

    public function index(Request $request): View
    {
        $this->autoriser();

        $etat = $this->etatAffichable();
        $parametres = Parametre::actuel();

        // Filtre par type (onglets au-dessus de la liste).
        $filtreType = (string) $request->query('type', '');
        $toutes = $this->service->lister();

        if ($filtreType !== '') {
            $toutes = array_values(array_filter($toutes, fn (array $s) => $s['type'] === $filtreType));
        }

        return view('gestion.sauvegardes.index', [
            'sauvegardes' => $this->paginer($request, $toutes),
            'filtreType' => $filtreType,
            'etat' => $etat,
            'planificateurActif' => Planificateur::estActif(),
            'dernierBattement' => Planificateur::dernierBattement(),
            'commandeCron' => Planificateur::commandeCron(),
            'derniereBase' => $this->service->derniere('base', 'complete'),
            'derniersDocuments' => $this->service->derniere('documents', 'complete'),
            'derniereCopieExterne' => SuiviCopiesExternes::derniere(),
            'rappelCopieExterne' => SuiviCopiesExternes::rappel(),
            'espaceUtilise' => Formatage::octets($this->service->espaceUtilise()),
            'espaceLibre' => ($libre = $this->service->espaceLibre()) !== null ? Formatage::octets($libre) : null,
            'limiteEnvoi' => self::limiteEnvoi(),
            'frequenceBase' => (string) $parametres->frequence_sauvegarde_auto,
            'frequenceDocuments' => $parametres->frequenceSauvegardeDocumentsEffective(),
            // Réglages des sauvegardes, affichés sur cet écran depuis le
            // 07/12/2026 (auparavant dans Paramètres).
            'parametres' => $parametres,
        ]);
    }

    /** Lance une sauvegarde (base, documents ou complète) en arrière-plan. */
    public function store(Request $request): RedirectResponse
    {
        $this->autoriser();

        $type = (string) $request->input('type', 'complete');
        abort_unless(array_key_exists($type, ServiceSauvegarde::TYPES), 422);

        $libelle = 'Sauvegarde '.mb_strtolower(ServiceSauvegarde::TYPES[$type]['libelle']);

        return $this->lancer('sauvegarde', $libelle, function (EtatOperation $etat) use ($type) {
            $resultat = $this->service->creer($type, $etat);
            $this->service->purger((int) (Parametre::actuel()->retention_sauvegardes_nombre ?: 10));

            $message = "Sauvegarde créée : {$resultat['fichier']} (".Formatage::octets($resultat['taille']).').';

            foreach ($resultat['avertissements'] as $avertissement) {
                $message .= ' '.$avertissement;
            }

            return [$message, $resultat['fichier']];
        });
    }

    /** Sauvegarde du PROJET (code source) — voir App\Console\Commands\CreerSauvegardeProjet. */
    public function storeProjet(): RedirectResponse
    {
        $this->autoriser();

        return $this->lancer('sauvegarde', 'Sauvegarde du projet (code)', function () {
            $code = Artisan::call('ingridd:sauvegarde-projet');
            $sortie = trim(Artisan::output());

            if ($code !== 0) {
                throw new \RuntimeException($sortie !== '' ? $sortie : 'Échec de la sauvegarde du projet.');
            }

            return [$sortie !== '' ? $sortie : 'Sauvegarde du projet créée.', null];
        });
    }

    /** État de l'opération en cours / dernière opération (interrogé par l'écran). */
    public function etat(): JsonResponse
    {
        $this->autoriser();

        return response()->json($this->etatAffichable() ?? ['statut' => 'aucune']);
    }

    /** Vérifie une sauvegarde sans rien modifier. */
    public function verifier(string $nom): RedirectResponse
    {
        $this->autoriser();
        abort_unless(ServiceSauvegarde::nomValide($nom), 403);

        @set_time_limit(0);

        try {
            $resultat = $this->service->verifier($nom);
        } catch (\Throwable $exception) {
            return back()->withErrors(['sauvegarde' => "« {$nom} » n'est PAS utilisable : ".$exception->getMessage()]);
        }

        $contenu = [];

        if ($resultat['base']) {
            $contenu[] = "base de données ({$resultat['tables']} tables, {$resultat['instructions']} instructions)";
        } elseif ($resultat['sqlite']) {
            $contenu[] = 'base de données SQLite (ancien format)';
        }

        if ($resultat['documents'] > 0 || isset($resultat['manifeste']['documents'])) {
            $contenu[] = "{$resultat['documents']} document(s)";
        }

        $creeLe = isset($resultat['manifeste']['cree_le'])
            ? ' — créée le '.\Illuminate\Support\Carbon::parse($resultat['manifeste']['cree_le'])->format('d/m/Y H:i')
            : '';

        return back()->with('succes', "« {$nom} » est intacte et restaurable : ".implode(', ', $contenu).$creeLe.'.');
    }

    /**
     * Restauration au choix (base et/ou documents), en arrière-plan, site
     * en maintenance pendant l'opération (sauf pour l'administrateur qui
     * l'a lancée, qui suit l'avancement).
     */
    public function restaurer(Request $request, string $nom): RedirectResponse
    {
        $this->autoriser();
        abort_unless(ServiceSauvegarde::nomValide($nom), 403);

        $donnees = $request->validate([
            'base' => ['nullable', 'boolean'],
            'documents' => ['nullable', 'boolean'],
            'confirmation' => ['required', 'string', 'in:RESTAURER,restaurer'],
        ], [
            'confirmation.required' => 'Tapez RESTAURER pour confirmer.',
            'confirmation.in' => 'Tapez RESTAURER pour confirmer.',
        ]);

        $base = (bool) ($donnees['base'] ?? false);
        $documents = (bool) ($donnees['documents'] ?? false);

        if (! $base && ! $documents) {
            return back()->withErrors(['sauvegarde' => 'Cochez au moins un élément à restaurer (base de données et/ou documents).']);
        }

        try {
            $this->service->cheminExistant($nom);
        } catch (\Throwable $exception) {
            return back()->withErrors(['sauvegarde' => $exception->getMessage()]);
        }

        $quoi = $base && $documents ? 'base + documents' : ($base ? 'base de données' : 'documents');
        $secret = Str::random(40);

        $reponse = $this->lancer('restauration', "Restauration ({$quoi}) depuis {$nom}", function (EtatOperation $etat) use ($nom, $base, $documents, $secret) {
            Artisan::call('down', ['--secret' => $secret, '--retry' => 60]);

            try {
                $compteRendu = $this->service->restaurer($nom, $base, $documents, $etat);
            } finally {
                Artisan::call('up');
            }

            return [implode(' ', $compteRendu), null];
        }, 'Restauration lancée : la plateforme est en maintenance pendant l\'opération (vous seul y avez accès). Suivez l\'avancement ci-dessous.');

        // Laisse l'administrateur passer la page de maintenance pour suivre
        // l'avancement (cookie de contournement officiel de Laravel).
        return $reponse->withCookie(MaintenanceModeBypassCookie::create($secret));
    }

    /** Ajoute une sauvegarde envoyée depuis l'ordinateur (.zip ou .sql). */
    public function importer(Request $request): RedirectResponse
    {
        $this->autoriser();

        $request->validate([
            'archive' => ['required', 'file'],
        ], [
            'archive.required' => 'Choisissez un fichier de sauvegarde (.zip) ou de base de données (.sql).',
            'archive.uploaded' => "Le fichier n'a pas pu être envoyé : il dépasse probablement la taille maximale autorisée par le serveur (".Formatage::octets(self::limiteEnvoi()).').',
        ]);

        $fichier = $request->file('archive');
        $extension = strtolower($fichier->getClientOriginalExtension());

        if (! in_array($extension, ['zip', 'sql'], true)) {
            return back()->withErrors(['sauvegarde' => 'Seuls les fichiers .zip (sauvegarde de la plateforme) ou .sql (base de données) sont acceptés.']);
        }

        @set_time_limit(0);

        try {
            $nom = $this->service->importer($fichier->getRealPath(), $fichier->getClientOriginalName());
        } catch (\Throwable $exception) {
            return back()->withErrors(['sauvegarde' => 'Fichier refusé : '.$exception->getMessage()]);
        }

        // Elle existe forcément ailleurs (sur l'ordinateur qui l'a envoyée).
        SuiviCopiesExternes::enregistrer($nom);

        return back()->with('succes', "Sauvegarde importée et vérifiée : {$nom}. Vous pouvez maintenant la restaurer.");
    }

    public function telecharger(string $nom): BinaryFileResponse
    {
        $this->autoriser();
        abort_unless(ServiceSauvegarde::nomValide($nom), 403);

        try {
            $chemin = $this->service->cheminExistant($nom);
        } catch (\Throwable) {
            abort(404);
        }

        if (ServiceSauvegarde::typeDuFichier($nom) !== 'projet') {
            SuiviCopiesExternes::enregistrer($nom);
        }

        return response()->download($chemin, $nom);
    }

    public function destroy(string $nom): RedirectResponse
    {
        $this->autoriser();
        abort_unless(ServiceSauvegarde::nomValide($nom), 403);

        if (SauvegardesVerrouillees::estVerrouillee($nom)) {
            return back()->withErrors([
                'sauvegarde' => 'Cette sauvegarde est verrouillée : déverrouillez-la d\'abord pour pouvoir la supprimer.',
            ]);
        }

        @unlink($this->service->dossier().DIRECTORY_SEPARATOR.$nom);

        return back()->with('succes', 'Sauvegarde supprimée.');
    }

    public function verrouiller(string $nom): RedirectResponse
    {
        $this->autoriser();
        abort_unless(ServiceSauvegarde::nomValide($nom), 403);
        abort_unless(is_file($this->service->dossier().DIRECTORY_SEPARATOR.$nom), 404);

        SauvegardesVerrouillees::verrouiller($nom);

        return back()->with('succes', 'Sauvegarde verrouillée : elle ne peut plus être supprimée (manuellement ou automatiquement) tant qu\'elle reste verrouillée.');
    }

    public function deverrouiller(string $nom): RedirectResponse
    {
        $this->autoriser();
        abort_unless(ServiceSauvegarde::nomValide($nom), 403);

        SauvegardesVerrouillees::deverrouiller($nom);

        return back()->with('succes', 'Sauvegarde déverrouillée.');
    }

    /**
     * Prend le verrou tout de suite (refus clair si une opération tourne
     * déjà), puis exécute $travail après l'envoi de la page.
     */
    protected function lancer(string $operation, string $libelle, \Closure $travail, ?string $message = null): RedirectResponse
    {
        try {
            $etat = $this->service->etat();
            $etat->demarrer($operation, $libelle, Auth::user()?->name);
        } catch (\Throwable $exception) {
            return redirect()->route('gestion.sauvegardes.index')->withErrors(['sauvegarde' => $exception->getMessage()]);
        }

        // Une seule exécution : la liste des rappels "terminating" n'est
        // jamais vidée au sein d'un même processus (tests automatisés).
        $dejaLance = false;

        app()->terminating(function () use ($etat, $travail, &$dejaLance) {
            if ($dejaLance) {
                return;
            }

            $dejaLance = true;
            $this->service->executerEnArrierePlan($etat, $travail);
        });

        return redirect()->route('gestion.sauvegardes.index')
            ->with('succes', $message ?? "{$libelle} lancée en arrière-plan. Vous pouvez continuer à utiliser la plateforme ; le résultat s'affichera sur cet écran.");
    }

    /** @return array<string, mixed>|null */
    protected function etatAffichable(): ?array
    {
        $etat = $this->service->etat()->etat();

        // Restauration interrompue (serveur arrêté en plein milieu) : ne
        // jamais laisser la plateforme bloquée en maintenance.
        if ($etat && ($etat['interrompue'] ?? false) && ($etat['operation'] ?? null) === 'restauration' && app()->isDownForMaintenance()) {
            Artisan::call('up');
        }

        return $etat;
    }

    protected function autoriser(): void
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);
    }

    /** Taille maximale d'un fichier envoyé, selon la configuration PHP du serveur. */
    public static function limiteEnvoi(): int
    {
        $enOctets = function (string $valeur): int {
            $valeur = trim($valeur);
            $nombre = (int) $valeur;

            return match (strtolower(substr($valeur, -1))) {
                'g' => $nombre * 1024 ** 3,
                'm' => $nombre * 1024 ** 2,
                'k' => $nombre * 1024,
                default => $nombre,
            };
        };

        $limites = array_filter([
            $enOctets((string) ini_get('upload_max_filesize')),
            $enOctets((string) ini_get('post_max_size')),
        ], fn (int $limite) => $limite > 0);

        return $limites === [] ? 0 : min($limites);
    }

    /** @param  array<int, array<string, mixed>>  $toutes */
    protected function paginer(Request $request, array $toutes): LengthAwarePaginator
    {
        $toutes = collect($toutes);
        $parPage = \App\Support\ParPage::valeur(8);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator(
            $toutes->forPage($page, $parPage)->values(),
            $toutes->count(),
            $parPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
    }
}
