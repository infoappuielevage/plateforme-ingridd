<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\Personnel;
use App\Models\PersonnelFichier;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\TypePiecePersonnel;
use App\Models\User;
use App\Notifications\CompteCreeNotification;
use App\Notifications\DossierPersonnelDisponibleNotification;
use App\Notifications\DossierRhValideNotification;
use App\Notifications\MotDePasseReinitialiseParAdminNotification;
use App\Support\AlerteDossierRh;
use App\Support\ResourceAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as BrokerMotDePasse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Module "Ressources humaines" > Personnel — demande explicite du client :
 * "créer une gestion des ressources humaines, pour gérer la liste des
 * personnel de INGRIDD... on pourra ainsi avoir leur information
 * personnelle, photos, leur document (cnib, diplôme, acte de naissance,
 * numéro cnss, CV, son contrat, etc...), chaque personnel aura son compte
 * sur la plateforme auquel on va affecter un rôle et les permissions en
 * fonction de ses autorisations à INGRIDD".
 *
 * Module séparé de App\Http\Controllers\EnseignantController (choix
 * explicite du client, deux modules distincts) — voir le docblock de la
 * migration 2026_10_15_000002_create_personnels_table.php.
 *
 * Les pièces du dossier (uploaderFichier()/supprimerFichier()/
 * creerCasesIdentite()) suivent le MÊME PRINCIPE que
 * App\Http\Controllers\EtudiantController : une liste FIXE de cases,
 * pilotée par le référentiel App\Models\TypePiecePersonnel (voir
 * Référentiels > Types de pièces (personnel),
 * App\Http\Controllers\TypePiecePersonnelController), pré-créées vides à la
 * création de la fiche.
 *
 * Le compte de connexion (voir App\Models\User) est créé AUTOMATIQUEMENT en
 * même temps que la fiche (store()), avec le rôle choisi dans le
 * formulaire — contrairement à App\Http\Controllers\EnseignantController,
 * où le rôle est TOUJOURS App\Models\User::ROLE_ENSEIGNANT (pas de choix).
 * Comme UserController::store(), le mot de passe n'est jamais choisi par
 * l'administrateur : un lien de réinitialisation standard (même broker
 * Password que "mot de passe oublié") part par email, la personne choisit
 * elle-même son mot de passe en le suivant.
 */
class PersonnelController extends Controller
{
    use ListeTriable;

    /** Jamais SVG — même liste et même raisonnement que PvSoutenanceController::TYPES_PHOTO_ACCEPTES. */
    protected const TYPES_PHOTO_ACCEPTES = ['image/png', 'image/jpeg', 'image/webp'];

    public function __construct()
    {
        abort_unless(ResourceAccess::can('personnel', 'view'), 403);
    }

    /**
     * Colonnes triables de la liste — demande explicite du client ("ajoute
     * la fonctionnalité de trier sur les tableaux"), voir
     * App\Http\Controllers\Concerns\ListeTriable. "nom" trie sur nom PUIS
     * prenoms (Closure) : les deux colonnes forment ensemble le nom complet
     * affiché (nomComplet()), un tri sur la seule colonne `nom` laisserait
     * les prénoms dans un ordre arbitraire à nom égal. "valide" trie sur
     * `valide_le` : NULL (non validé) en premier en tri ascendant côté SQL,
     * ce qui correspond à l'ordre naturel attendu (dossiers à traiter avant
     * les dossiers déjà validés).
     *
     * @return array<string, string|\Closure>
     */
    protected function colonnesTriables(): array
    {
        return [
            'nom' => function (Builder $query, string $direction) {
                $query->orderBy('nom', $direction)->orderBy('prenoms', $direction);
            },
            'fonction' => 'fonction',
            'date_embauche' => 'date_embauche',
            'valide' => 'valide_le',
        ];
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');

        // Filtre "validation" — demande explicite du client ("ajoute
        // d'autre filtres... pour faciliter les recherches") : permet de
        // retrouver rapidement les dossiers encore incomplets/non validés
        // (voir valider()/invalider() ci-dessous) parmi tout le personnel.
        $valideFiltre = $request->string('valide')->toString();

        $triResolu = $this->resoudreTri($request, $this->colonnesTriables(), 'nom');

        $requete = Personnel::query()
            ->with('utilisateur')
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($valideFiltre === '1', fn ($q) => $q->whereNotNull('valide_le'))
            ->when($valideFiltre === '0', fn ($q) => $q->whereNull('valide_le'))
            ->when($request->filled('recherche'), function ($q) use ($request) {
                $terme = $request->string('recherche');
                $q->where(function ($q2) use ($terme) {
                    $q2->where('nom', 'like', "%{$terme}%")
                        ->orWhere('prenoms', 'like', "%{$terme}%")
                        ->orWhere('email', 'like', "%{$terme}%")
                        ->orWhere('fonction', 'like', "%{$terme}%");
                });
            });

        $this->appliquerTri($requete, $this->colonnesTriables(), $triResolu);

        $personnels = $requete->paginate(\App\Support\ParPage::valeur(8))->withQueryString();

        return view('gestion.personnel.index', [
            'personnels' => $personnels,
            'corbeille' => $corbeille,
            'valideFiltre' => $valideFiltre,
            'triActuel' => $triResolu[0],
            'directionActuelle' => $triResolu[1],
            'corbeillePeutEtreVidee' => $corbeille && Personnel::onlyTrashed()->exists(),
        ]);
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('personnel', 'create'), 403);

        return view('gestion.personnel.form', [
            'personnel' => null,
            'roles' => $this->rolesPourPersonnel(),
            'comptesDisponibles' => $this->comptesDisponiblesPourLiaison(),
        ]);
    }

    /**
     * Rôles proposables pour un compte Personnel — TOUS sauf "enseignant"
     * (BUG CORRIGÉ ICI : le rôle "enseignant" était proposable ici alors
     * qu'il n'a, par construction, aucune permission accordée dans
     * App\Support\ResourceAccess et qu'il est uniquement destiné aux fiches
     * du module Enseignant, lui-même sans compte de connexion possible —
     * voir comptesDisponiblesPourLiaison() ci-dessous. Choisir ce rôle ici
     * créait un compte Personnel totalement verrouillé, sans qu'aucun
     * message n'explique pourquoi).
     *
     * @return \Illuminate\Support\Collection<string, string>
     */
    protected function rolesPourPersonnel(): \Illuminate\Support\Collection
    {
        return Role::query()
            ->where('slug', '!=', User::ROLE_ENSEIGNANT)
            ->orderBy('name')
            ->pluck('name', 'slug');
    }

    /**
     * Comptes NI déjà liés à une fiche Personnel (évite qu'un même compte se
     * retrouve rattaché à deux fiches Personnel à la fois — l'unicité de
     * `personnels.user_id` empêcherait de toute façon ce doublon en base,
     * mais on exclut quand même ces comptes de la liste pour ne pas
     * proposer un compte déjà pris), NI de rôle "enseignant" (ce rôle est
     * réservé au module Enseignant, toujours restreint à /mon-espace — voir
     * App\Http\Middleware\RedirigerEnseignantVersPortail — jamais un rôle
     * qu'on choisirait ici "en plus" d'un autre usage de la plateforme).
     * Alimente le sélecteur "Lier un compte déjà existant" du formulaire
     * (voir validerModeCompte() ci-dessous).
     *
     * PAS d'exclusion des comptes Enseignant ici : depuis la migration
     * 2026_10_31_000011_retirer_comptes_enseignants.php, une fiche
     * Enseignant n'a plus JAMAIS de compte de connexion (colonne
     * `enseignants.user_id` supprimée) — ce croisement n'a donc plus de
     * sens. BUG CORRIGÉ ICI : cette méthode interrogeait encore
     * `Enseignant::query()->whereNotNull('user_id')`, une colonne qui
     * n'existe plus en base depuis cette migration — ce qui plantait tout
     * l'écran "Ajouter un membre du personnel" (SQLSTATE[42S22] Column not
     * found) dès son premier chargement.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    protected function comptesDisponiblesPourLiaison(): \Illuminate\Support\Collection
    {
        return User::query()
            ->where('role', '!=', User::ROLE_ENSEIGNANT)
            ->whereNotIn('id', Personnel::query()->whereNotNull('user_id')->pluck('user_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);
    }

    /**
     * Crée la fiche, puis traite le compte de connexion selon le choix fait
     * dans le formulaire — demande explicite du client : "il y a des
     * personnel qui ont d'autres rôles dans le système (secrétaire, chargée
     * de cours...), il faudrait permettre à un utilisateur d'avoir un autre
     * rôle pour les personnel". Trois cas (voir validerModeCompte()) :
     *
     * - "aucun" (demande explicite du client, DÉSORMAIS LE CAS PAR DÉFAUT —
     *   "ne pas permettre par défaut qu'aucun compte ne soit créé" :
     *   auparavant "nouveau") : aucun compte créé, la fiche reste sans accès
     *   à la plateforme tant qu'un administrateur n'en crée pas un (voir
     *   update() ci-dessous, case à cocher "Créer un compte maintenant").
     * - "nouveau" : un compte est créé EN MÊME TEMPS que la fiche, avec le
     *   rôle choisi, et un lien de définition de mot de passe part par
     *   email — JAMAIS de mot de passe choisi par l'administrateur. Réservé
     *   à l'administrateur (demande explicite du client : "seul
     *   l'administrateur devra avoir le droit d'assigner un rôle") — voir
     *   le garde-fou dans validerModeCompte().
     * - "existant" : la fiche est simplement LIÉE à un compte qui a déjà un
     *   usage ailleurs sur la plateforme (secrétariat, chargée de cours...)
     *   — aucun second compte créé, aucun lien de mot de passe envoyé (la
     *   personne en a déjà un), juste une notification dans sa cloche.
     *
     * Le type de document DOSSIER_PERSONNEL doit déjà exister (voir
     * TypeDocumentSeeder) ; les cases de pièces sont pré-créées vides juste
     * après (voir creerCasesIdentite()), dans les trois cas.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'create'), 403);

        $donnees = $this->validerIdentite($request, null);
        $modeCompte = $this->validerModeCompte($request);

        $fichierPhoto = $request->file('photo');
        unset($donnees['photo']);

        $personnel = DB::transaction(function () use ($donnees, $modeCompte, $fichierPhoto) {
            if ($modeCompte['mode'] === 'existant') {
                $donnees['user_id'] = $modeCompte['compteExistant']->id;
                $donnees['compte_cree_automatiquement'] = false;
            } elseif ($modeCompte['mode'] === 'nouveau') {
                $utilisateur = User::create([
                    'name' => trim("{$donnees['prenoms']} {$donnees['nom']}"),
                    'email' => $donnees['email'],
                    'password' => Hash::make(Str::random(40)),
                    'role' => $modeCompte['role'],
                ]);

                $donnees['user_id'] = $utilisateur->id;
                $donnees['compte_cree_automatiquement'] = true;
            } else {
                // "aucun" — rien à créer/lier, voir le docblock ci-dessus.
                $donnees['user_id'] = null;
                $donnees['compte_cree_automatiquement'] = false;
            }

            $donnees['created_by'] = Auth::id();

            $personnel = Personnel::create($donnees);

            if ($fichierPhoto) {
                $personnel->forceFill(['photo' => $fichierPhoto->store('personnel-photos', 'public')])->save();
            }

            $this->creerCasesIdentite($personnel);

            return $personnel;
        });

        if ($modeCompte['mode'] === 'existant') {
            $personnel->utilisateur?->notify(new DossierPersonnelDisponibleNotification);

            AuditLog::create([
                'user_id' => Auth::id(),
                'user_name' => Auth::user()?->name,
                'action' => 'dossier_personnel_associe_compte_existant',
                'model_type' => Personnel::class,
                'model_id' => $personnel->id,
                'resume' => 'Fiche personnel créée pour '.$personnel->nomComplet()." ({$personnel->email}), liée au compte existant de ".$personnel->utilisateur?->name." par ".(Auth::user()?->name ?? 'le système'),
            ]);

            return redirect()
                ->route('gestion.personnel.show', $personnel)
                ->with('succes', 'Fiche personnel créée et liée au compte existant de '.$personnel->utilisateur?->name.'.');
        }

        if ($modeCompte['mode'] === 'aucun') {
            return redirect()
                ->route('gestion.personnel.show', $personnel)
                ->with('succes', "Fiche personnel créée. Aucun compte de connexion n'a été créé — un administrateur peut en créer un à tout moment depuis cette fiche.");
        }

        $this->envoyerInvitation($personnel);

        return redirect()
            ->route('gestion.personnel.show', $personnel)
            ->with('succes', 'Fiche personnel créée. Un lien de définition de mot de passe a été envoyé à '.$personnel->email.'.');
    }

    public function show(Personnel $personnel): View
    {
        $personnel->load(['utilisateur', 'fichiers.document', 'fichiers.typePiecePersonnel']);

        $fichiers = $personnel->fichiers->sortBy(fn (PersonnelFichier $f) => $f->typePiecePersonnel?->ordre ?? PHP_INT_MAX);

        return view('gestion.personnel.show', [
            'personnel' => $personnel,
            'fichiers' => $fichiers,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function edit(Personnel $personnel): View
    {
        abort_unless(ResourceAccess::can('personnel', 'edit'), 403);

        return view('gestion.personnel.form', [
            'personnel' => $personnel,
            'roles' => $this->rolesPourPersonnel(),
        ]);
    }

    /**
     * Demande explicite du client ("ne pas permettre... d'assigner un rôle
     * à la personne par un RH, seul l'administrateur devra avoir le droit
     * d'assigner un rôle") : le rôle d'un compte déjà lié n'est synchronisé
     * ici que si validerCompte() l'a effectivement validé (uniquement pour
     * un administrateur — voir son docblock), jamais envoyé tel quel.
     *
     * Une fiche sans compte (devenu un cas COURANT depuis que "aucun
     * compte" est le choix par défaut à la création — avant cela, un cas
     * seulement théorique, celui d'un compte supprimé depuis Administration
     * > Utilisateurs, user_id alors remis à NULL par nullOnDelete()) peut
     * désormais se voir attribuer un compte ICI MÊME, à tout moment, par un
     * administrateur (case à cocher "Créer un compte maintenant" — voir
     * gestion/personnel/form.blade.php) : même mécanique que la branche
     * "nouveau" de store(), juste différée dans le temps.
     */
    public function update(Request $request, Personnel $personnel): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'edit'), 403);

        $donnees = $this->validerIdentite($request, $personnel);
        $donneesCompte = $this->validerCompte($request, $personnel);

        $fichierPhoto = $request->file('photo');
        unset($donnees['photo']);

        $personnel->update($donnees);

        if ($fichierPhoto) {
            $ancienne = $personnel->photo;
            $personnel->forceFill(['photo' => $fichierPhoto->store('personnel-photos', 'public')])->save();

            if ($ancienne) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($ancienne);
            }
        }

        if ($personnel->utilisateur) {
            $misAJourCompte = [
                'name' => $personnel->nomComplet(),
                'email' => $personnel->email,
            ];

            if (array_key_exists('role', $donneesCompte)) {
                $misAJourCompte['role'] = $donneesCompte['role'];
            }

            $personnel->utilisateur->update($misAJourCompte);
        } elseif (! empty($donneesCompte['creer_compte'])) {
            $utilisateur = User::create([
                'name' => $personnel->nomComplet(),
                'email' => $personnel->email,
                'password' => Hash::make(Str::random(40)),
                'role' => $donneesCompte['role'],
            ]);

            $personnel->forceFill(['user_id' => $utilisateur->id, 'compte_cree_automatiquement' => true])->save();

            $this->envoyerInvitation($personnel);

            return redirect()->route('gestion.personnel.show', $personnel)
                ->with('succes', 'Fiche personnel modifiée. Un compte de connexion a été créé, un lien de définition de mot de passe a été envoyé à '.$personnel->email.'.');
        }

        return redirect()->route('gestion.personnel.show', $personnel)->with('succes', 'Fiche personnel modifiée.');
    }

    public function destroy(Personnel $personnel): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'delete'), 403);

        $personnel->delete();
        $this->mettreFichiersALaCorbeille($personnel);

        return redirect()->route('gestion.personnel.index')->with('succes', 'Fiche personnel mise à la corbeille.');
    }

    public function restore(int $personnel): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'delete'), 403);

        $personnelTrouve = Personnel::onlyTrashed()->findOrFail($personnel);
        $personnelTrouve->restore();
        $this->restaurerFichiers($personnelTrouve);

        return back()->with('succes', 'Fiche personnel restaurée.');
    }

    /**
     * Suppression définitive : supprime aussi (mise à la corbeille) chaque
     * document encore attaché, ET le compte de connexion lié — MAIS
     * UNIQUEMENT s'il a été créé automatiquement pour cette fiche
     * (`compte_cree_automatiquement`, voir son docblock de migration) :
     * un compte lié à une fiche déjà existante (secrétariat, chargée de
     * cours...) a un usage sur la plateforme qui dépasse cette seule fiche
     * — le supprimer couperait aussi cet autre accès, jamais voulu ici.
     *
     * BUG CORRIGÉ ICI : contrairement à App\Http\Controllers\UserController
     * (destroy()/basculerBlocage()), rien n'empêchait un administrateur de
     * supprimer définitivement son PROPRE compte de connexion via cette
     * route, si sa fiche Personnel est celle à compte auto-créé — même
     * garde-fou "pas soi-même" ajouté ici.
     */
    public function forceDestroy(int $personnel): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'delete_definitif'), 403);

        $personnelTrouve = Personnel::onlyTrashed()->with('fichiers')->findOrFail($personnel);

        abort_if($personnelTrouve->user_id === Auth::id(), 403);

        foreach ($personnelTrouve->fichiers as $fichier) {
            if ($fichier->document_id) {
                Document::query()->find($fichier->document_id)?->delete();
            }
        }

        $utilisateurId = $personnelTrouve->user_id;
        $compteCreeAutomatiquement = $personnelTrouve->compte_cree_automatiquement;
        $personnelTrouve->forceDelete();

        if ($utilisateurId && $compteCreeAutomatiquement) {
            User::query()->find($utilisateurId)?->delete();
        }

        return redirect()->route('gestion.personnel.index', ['corbeille' => 1])->with('succes', 'Fiche personnel supprimée définitivement.');
    }

    /**
     * Purge automatique de la corbeille (07/12/2026, voir App\Console\
     * Commands\PurgerCorbeilles). Choix validé par le client : la fiche et
     * ses pièces sont supprimées, mais le compte de connexion n'est JAMAIS
     * effacé automatiquement — il est seulement BLOQUÉ (mot de passe
     * aléatoire) : l'historique garde son auteur, et aucun compte ne
     * disparaît sans action humaine. Pour effacer aussi le compte, passer
     * par la suppression définitive manuelle.
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $personnels = Personnel::onlyTrashed()->with('fichiers')->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($personnels as $personnel) {
            foreach ($personnel->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $compte = $personnel->user_id ? User::query()->find($personnel->user_id) : null;
            $personnel->forceDelete();

            if ($compte && $compte->role !== User::ROLE_ADMIN) {
                $compte->forceFill([
                    'password' => Hash::make(Str::random(40)),
                    'bloque_at' => $compte->bloque_at ?? now(),
                ])->save();
            }
        }

        return ['supprimes' => $personnels->count(), 'ignores' => 0];
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'delete_definitif'), 403);

        $personnels = Personnel::onlyTrashed()->with('fichiers')->get();

        foreach ($personnels as $personnel) {
            // BUG CORRIGÉ ICI : même garde-fou "pas soi-même" que forceDestroy()
            // ci-dessus — on ignore la fiche concernée plutôt que de bloquer le
            // vidage de toute la corbeille pour les autres.
            if ($personnel->user_id === Auth::id()) {
                continue;
            }

            foreach ($personnel->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $utilisateurId = $personnel->user_id;
            $compteCreeAutomatiquement = $personnel->compte_cree_automatiquement;
            $personnel->forceDelete();

            if ($utilisateurId && $compteCreeAutomatiquement) {
                User::query()->find($utilisateurId)?->delete();
            }
        }

        return redirect()
            ->route('gestion.personnel.index', ['corbeille' => 1])
            ->with('succes', $personnels->count().' fiche(s) personnel supprimée(s) définitivement.');
    }

    /**
     * Mise à la corbeille groupée (sélection multiple sur la liste) —
     * demande explicite du client, même modèle que App\Http\Controllers\
     * ReferentielController::mettreCorbeilleGroupee(). AUCUNE garde "encore
     * utilisé" ici : même comportement que destroy() ci-dessus, une fiche
     * personnel peut toujours être mise à la corbeille.
     */
    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $personnels = Personnel::query()->whereIn('id', $donnees['ids'])->get();

        foreach ($personnels as $personnel) {
            $personnel->delete();
            $this->mettreFichiersALaCorbeille($personnel);
        }

        return redirect()->route('gestion.personnel.index')->with('succes', $this->messageGroupe($personnels->count(), 'mis(e)(s) à la corbeille'));
    }

    /** Restauration groupée — pendant de mettreCorbeilleGroupee() ci-dessus pour la corbeille. */
    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $personnels = Personnel::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($personnels as $personnel) {
            $personnel->restore();
            $this->restaurerFichiers($personnel);
        }

        return back()->with('succes', $this->messageGroupe($personnels->count(), 'restauré(e)(s)'));
    }

    /**
     * Suppression définitive groupée — même garde-fou "pas soi-même" que
     * forceDestroy()/viderCorbeille() ci-dessus : on ignore silencieusement
     * la fiche concernée plutôt que de faire échouer toute la sélection
     * (jamais d'abort_if() dans une boucle).
     */
    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $personnels = Personnel::onlyTrashed()->with('fichiers')->whereIn('id', $donnees['ids'])->get();

        $supprimes = 0;
        $ignores = 0;
        foreach ($personnels as $personnel) {
            // Même garde-fou "pas soi-même" que forceDestroy()/viderCorbeille()
            // ci-dessus.
            if ($personnel->user_id === Auth::id()) {
                $ignores++;

                continue;
            }

            foreach ($personnel->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $utilisateurId = $personnel->user_id;
            $compteCreeAutomatiquement = $personnel->compte_cree_automatiquement;
            $personnel->forceDelete();

            if ($utilisateurId && $compteCreeAutomatiquement) {
                User::query()->find($utilisateurId)?->delete();
            }

            $supprimes++;
        }

        return redirect()
            ->route('gestion.personnel.index', ['corbeille' => 1])
            ->with('succes', $this->messageGroupe($supprimes, 'supprimé(e)(s) définitivement', $ignores));
    }

    /** Message de retour générique des trois actions groupées ci-dessus — même principe que TypeContratController::messageGroupe(). */
    protected function messageGroupe(int $traites, string $action, int $ignores = 0): string
    {
        $message = "{$traites} élément(s) {$action}.";

        if ($ignores > 0) {
            $message .= " {$ignores} ignoré(s) car il s'agit de votre propre fiche personnel.";
        }

        return $message;
    }

    /**
     * Renvoie le lien de définition de mot de passe — utile si l'email de
     * bienvenue n'est jamais arrivé, ou si la personne a perdu son lien.
     * MÊME PRINCIPE que UserController::reinitialiserMotDePasse().
     */
    public function renvoyerInvitation(Personnel $personnel): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'edit'), 403);
        abort_unless($personnel->user_id, 404, 'Cette fiche n\'a pas de compte de connexion.');

        $this->envoyerInvitation($personnel, reenvoi: true);

        return back()->with('succes', "Lien envoyé à {$personnel->email}.");
    }

    /**
     * Envoie le lien via le broker "mot de passe oublié" standard — AU
     * COMPTE lié (`$personnel->utilisateur->email`), jamais à `$personnel
     * ->email` directement : ce sont normalement la même valeur (store()/
     * update() les gardent synchronisées), mais seul l'email RÉELLEMENT
     * enregistré sur la ligne `users` peut être reconnu par le broker, qui
     * cherche l'utilisateur par email dans cette table. Utiliser celui du
     * compte évite tout envoi silencieusement perdu si jamais les deux
     * valeurs venaient à diverger.
     */
    protected function envoyerInvitation(Personnel $personnel, bool $reenvoi = false): void
    {
        $compte = $personnel->utilisateur;

        // Ne bloque jamais la création de la fiche si la messagerie est mal
        // configurée (08/12/2026) : l'erreur est signalée, le lien pourra être renvoyé.
        if (($erreur = \App\Support\LienMotDePasse::envoyer($compte?->email ?? $personnel->email)) !== null) {
            session()->flash('avertissement', 'Fiche enregistrée, mais '.$erreur);
        }

        if ($compte) {
            $compte->notify($reenvoi ? new MotDePasseReinitialiseParAdminNotification : new CompteCreeNotification);
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'user_name' => Auth::user()?->name,
            'action' => $reenvoi ? 'invitation_personnel_renvoyee' : 'invitation_personnel_envoyee',
            'model_type' => Personnel::class,
            'model_id' => $personnel->id,
            'resume' => ($reenvoi ? 'Lien de définition de mot de passe renvoyé à ' : 'Compte créé, lien de définition de mot de passe envoyé à ')
                .$personnel->nomComplet()." ({$personnel->email}) par ".(Auth::user()?->name ?? 'le système'),
        ]);
    }

    /** Pré-crée, VIDES, les cases de tous les types actifs — voir App\Models\TypePiecePersonnel::synchroniserCasesRetroactives() pour le pendant "type ajouté après coup". */
    protected function creerCasesIdentite(Personnel $personnel): void
    {
        $numero = 0;

        TypePiecePersonnel::query()
            ->where('actif', true)
            ->orderBy('ordre')
            ->get()
            ->each(function (TypePiecePersonnel $type) use ($personnel, &$numero) {
                PersonnelFichier::create([
                    'personnel_id' => $personnel->id,
                    'numero' => ++$numero,
                    'type_piece_personnel_id' => $type->id,
                    'document_id' => null,
                ]);
            });
    }

    /** Dépose (ou remplace) le fichier d'une case déjà existante — MÊME PRINCIPE que EtudiantController::uploaderFichier(). */
    public function uploaderFichier(Request $request, Personnel $personnel, PersonnelFichier $fichier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'edit'), 403);
        abort_if($fichier->personnel_id !== $personnel->id, 404);

        $document = $this->creerDocumentDepose($request, $personnel, $fichier);

        $ancienDocumentId = $fichier->document_id;
        $fichier->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        AlerteDossierRh::apresModificationDossier($personnel);

        return back()->with('succes', 'Fichier déposé.');
    }

    /**
     * Ajoute une pièce LIBRE au dossier (07/12/2026, demande du client) —
     * MIROIR de EnseignantController::ajouterPiece().
     */
    public function ajouterPiece(Request $request, Personnel $personnel): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'edit'), 403);

        $donnees = $request->validate([
            'libelle' => ['required', 'string', 'max:150'],
        ], [
            'libelle.required' => 'Indiquez le libellé du document (ex. Contrat de travail).',
        ]);

        $piece = new PersonnelFichier([
            'personnel_id' => $personnel->id,
            'type_piece_personnel_id' => null,
            'libelle' => trim($donnees['libelle']),
        ]);

        $document = $this->creerDocumentDepose($request, $personnel, $piece);

        $piece->fill([
            'numero' => (int) PersonnelFichier::query()->where('personnel_id', $personnel->id)->max('numero') + 1,
            'document_id' => $document->id,
        ])->save();

        AlerteDossierRh::apresModificationDossier($personnel);

        return back()->with('succes', "Document « {$piece->libelle} » ajouté au dossier.");
    }

    /** Vide une case — la case elle-même reste disponible pour un nouveau dépôt. */
    public function supprimerFichier(Personnel $personnel, PersonnelFichier $fichier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'delete'), 403);
        abort_if($fichier->personnel_id !== $personnel->id, 404);

        // Pièce libre : retirée entièrement (pas de case vide laissée derrière).
        if ($fichier->estPieceLibre()) {
            if ($fichier->document_id) {
                Document::query()->find($fichier->document_id)?->delete();
            }

            $libelle = $fichier->libelle;
            $fichier->delete();
            AlerteDossierRh::apresModificationDossier($personnel);

            return back()->with('succes', "Document « {$libelle} » retiré du dossier.");
        }

        if ($fichier->document_id) {
            Document::query()->find($fichier->document_id)?->delete();
            $fichier->update(['document_id' => null]);
        }

        AlerteDossierRh::apresModificationDossier($personnel);

        return back()->with('succes', 'Fichier retiré. La case reste disponible pour un nouveau dépôt.');
    }

    /**
     * Valide le dossier (demande explicite du client : "permettre à
     * l'administrateur de valider le dossier d'un agent... si le dossier
     * est complet") — refusé si une pièce manque encore. Réutilise le droit
     * "edit" déjà existant sur la ressource "personnel" (pas de droit dédié :
     * voir le docblock de la migration 2026_10_28_000001_add_validation_to_personnels_table.php).
     */
    public function valider(Personnel $personnel): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'edit'), 403);

        if (! $personnel->estComplet()) {
            return back()->withErrors(['dossier' => 'Ce dossier est encore incomplet — impossible de le valider.']);
        }

        $personnel->forceFill([
            'valide_le' => now(),
            'valide_par_id' => Auth::id(),
        ])->save();

        AuditLog::create([
            'user_id' => Auth::id(),
            'user_name' => Auth::user()?->name,
            'action' => 'dossier_personnel_valide',
            'model_type' => Personnel::class,
            'model_id' => $personnel->id,
            'resume' => "Dossier personnel de {$personnel->nomComplet()} validé",
        ]);

        $personnel->utilisateur?->notify(new DossierRhValideNotification($personnel));

        return back()->with('succes', 'Dossier validé.');
    }

    /** Annule la validation — par exemple si une erreur a été remarquée après coup. */
    public function invalider(Personnel $personnel): RedirectResponse
    {
        abort_unless(ResourceAccess::can('personnel', 'edit'), 403);

        $personnel->forceFill([
            'valide_le' => null,
            'valide_par_id' => null,
        ])->save();

        AuditLog::create([
            'user_id' => Auth::id(),
            'user_name' => Auth::user()?->name,
            'action' => 'dossier_personnel_invalide',
            'model_type' => Personnel::class,
            'model_id' => $personnel->id,
            'resume' => "Validation du dossier personnel de {$personnel->nomComplet()} annulée",
        ]);

        return back()->with('succes', 'Validation annulée.');
    }

    protected function creerDocumentDepose(Request $request, Personnel $personnel, PersonnelFichier $fichier): Document
    {
        $type = TypeDocument::query()->where('code', 'DOSSIER_PERSONNEL')->first();
        abort_if(! $type, 500, "Le type de document \"DOSSIER_PERSONNEL\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;

        $donnees = $request->validate([
            'fichier' => [
                'required', 'file', 'max:'.$tailleMaxKo,
                \App\Support\TypesFichiers::regle($parametres->types_fichiers_autorises),
            ],
        ]);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => $personnel->nomComplet().' — '.$fichier->libelle(),
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    protected function mettreFichiersALaCorbeille(Personnel $personnel): void
    {
        $personnel->loadMissing('fichiers');

        foreach ($personnel->fichiers as $fichier) {
            if (! $fichier->document_id) {
                continue;
            }

            $document = Document::query()->find($fichier->document_id);
            if ($document && ! $document->trashed()) {
                $document->delete();
            }
        }
    }

    protected function restaurerFichiers(Personnel $personnel): void
    {
        $personnel->loadMissing('fichiers');

        foreach ($personnel->fichiers as $fichier) {
            if ($fichier->document_id) {
                Document::onlyTrashed()->find($fichier->document_id)?->restore();
            }
        }
    }

    /** @return array<string, mixed> */
    protected function validerIdentite(Request $request, ?Personnel $personnel): array
    {
        $parametres = Parametre::actuel();
        $tailleMaxPhotoKo = $parametres->taille_max_avatar_mo * 1024;

        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prenoms' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('personnels', 'email')->ignore($personnel?->id)],
            'telephone' => ['nullable', 'string', 'max:50'],
            'date_naissance' => ['nullable', 'date'],
            'lieu_naissance' => ['nullable', 'string', 'max:150'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'fonction' => ['nullable', 'string', 'max:150'],
            'date_embauche' => ['nullable', 'date'],
            'photo' => ['nullable', 'image', 'mimetypes:'.implode(',', self::TYPES_PHOTO_ACCEPTES), 'max:'.$tailleMaxPhotoKo],
        ]);

        return $donnees;
    }

    /**
     * Règles pour un NOUVEAU compte de connexion — qu'il soit créé en même
     * temps que la fiche (store(), mode "nouveau") ou plus tard sur une
     * fiche qui n'en avait pas encore (update(), case "Créer un compte
     * maintenant") : dans les deux cas un rôle doit être choisi. L'appelant
     * est seul responsable de vérifier au préalable que seul un
     * administrateur emprunte ce chemin (demande explicite du client, voir
     * validerModeCompte() et validerCompte() ci-dessous) — cette méthode ne
     * fait que valider les DONNÉES, pas qui a le droit de les envoyer.
     *
     * @return array{role: string}
     */
    protected function validerNouveauCompte(Request $request, ?Personnel $personnel): array
    {
        return $request->validate([
            // BUG CORRIGÉ ICI : Rule::exists('roles','slug') seul acceptait
            // aussi le rôle "enseignant" (contournable même sans le
            // sélecteur, qui l'exclut déjà — voir rolesPourPersonnel() —
            // via une requête forgée). Même exclusion ici, côté serveur.
            'role' => ['required', 'string', Rule::notIn([User::ROLE_ENSEIGNANT]), Rule::exists('roles', 'slug')],
            // L'email du compte de connexion est TOUJOURS celui de la
            // fiche (voir update()/store() ci-dessus) : un compte ne doit
            // jamais avoir un email différent de celui par lequel on
            // contacte la personne. On vérifie donc ici qu'aucun AUTRE
            // compte n'utilise déjà cet email (le compte lié à CETTE fiche,
            // lui, est ignoré) — en plus de la vérification "personnels" déjà
            // faite dans validerIdentite().
            'email' => [Rule::unique('users', 'email')->ignore($personnel?->user_id)],
        ]);
    }

    /**
     * UNIQUEMENT pour update() — store() passe par validerModeCompte() ci-
     * dessous. Demande explicite du client ("seul l'administrateur devra
     * avoir le droit d'assigner un rôle à la personne dans le système") :
     *
     * - Fiche AVEC compte déjà lié : le rôle n'est validé/retourné (donc
     *   synchronisé par update()) QUE pour un administrateur — un non-admin
     *   peut toujours modifier Nom/Email/Téléphone de la fiche (voir
     *   validerIdentite()), jamais le rôle du compte lié. gestion/personnel/
     *   form.blade.php n'affiche d'ailleurs le sélecteur de rôle qu'à un
     *   administrateur (texte en lecture seule sinon) — ce garde-fou est une
     *   seconde barrière côté serveur.
     * - Fiche SANS compte (cas courant désormais, voir le docblock de
     *   store()) : un administrateur peut en créer un maintenant via la case
     *   à cocher "creer_compte" (jamais proposée à un non-admin dans la
     *   vue) — délègue alors à validerNouveauCompte() ci-dessus.
     *
     * @return array{}|array{role: string}|array{role: string, creer_compte: true}
     */
    protected function validerCompte(Request $request, Personnel $personnel): array
    {
        $estAdmin = Auth::user()?->role === User::ROLE_ADMIN;

        if ($personnel->utilisateur) {
            return $estAdmin ? $this->validerNouveauCompte($request, $personnel) : [];
        }

        if ($estAdmin && $request->boolean('creer_compte')) {
            return array_merge(['creer_compte' => true], $this->validerNouveauCompte($request, $personnel));
        }

        return [];
    }

    /**
     * Branche "aucun compte" / "nouveau compte" / "compte déjà existant" —
     * UNIQUEMENT pour store() : update() garde validerCompte() ci-dessus,
     * pas de changement de mode après coup (une fiche déjà créée garde le
     * même compte lié, qu'il ait été créé pour elle ou non — seuls son nom/
     * email/rôle restent synchronisables, voir update()).
     *
     * "aucun" (demande explicite du client, DÉSORMAIS LE CAS PAR DÉFAUT) :
     * aucun compte créé. "nouveau" (qui impose de choisir un rôle) réservé à
     * l'administrateur — demande explicite du client ("seul l'administrateur
     * devra avoir le droit d'assigner un rôle") : gestion/personnel/
     * form.blade.php ne propose même pas cette option à un non-admin,
     * l'abort_if() ci-dessous est une seconde barrière contre une requête
     * forgée qui l'enverrait quand même. `mode_compte` absent du formulaire
     * (anciens tests, clients API...) retombe désormais sur "aucun" — PLUS
     * JAMAIS de compte créé sans un choix explicite (contrairement au
     * comportement historique, qui retombait sur "nouveau").
     *
     * @return array{mode: 'aucun'}|array{mode: 'nouveau', role: string}|array{mode: 'existant', compteExistant: User}
     */
    protected function validerModeCompte(Request $request): array
    {
        $mode = $request->validate([
            'mode_compte' => ['nullable', 'string', Rule::in(['aucun', 'nouveau', 'existant'])],
        ])['mode_compte'] ?? 'aucun';

        abort_if($mode === 'nouveau' && Auth::user()?->role !== User::ROLE_ADMIN, 403);

        if ($mode === 'aucun') {
            return ['mode' => 'aucun'];
        }

        if ($mode === 'existant') {
            // Même correctif que comptesDisponiblesPourLiaison() ci-dessus :
            // plus de `.merge(Enseignant::query()->whereNotNull('user_id')...)`
            // ici non plus — colonne supprimée (voir la migration
            // 2026_10_31_000011_retirer_comptes_enseignants.php), cette
            // seconde occurrence plantait exactement pareil dès qu'on
            // choisissait "Lier un compte déjà existant" et qu'on soumettait
            // le formulaire.
            $comptesDejaLies = Personnel::query()->whereNotNull('user_id')->pluck('user_id');

            $donnees = $request->validate([
                'compte_existant_id' => [
                    'required',
                    Rule::exists('users', 'id'),
                    Rule::notIn($comptesDejaLies->all()),
                ],
            ], [
                'compte_existant_id.required' => 'Choisissez le compte à lier.',
                'compte_existant_id.not_in' => 'Ce compte est déjà lié à une autre fiche.',
            ]);

            return [
                'mode' => 'existant',
                'compteExistant' => User::query()->findOrFail($donnees['compte_existant_id']),
            ];
        }

        $donnees = $this->validerNouveauCompte($request, null);

        return [
            'mode' => 'nouveau',
            'role' => $donnees['role'],
        ];
    }
}
