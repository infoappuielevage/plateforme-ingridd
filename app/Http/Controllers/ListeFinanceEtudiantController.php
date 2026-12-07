<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\ListeFinanceEtudiant;
use App\Models\ListeFinanceEtudiantFichier;
use App\Models\Parametre;
use App\Models\TypeDocument;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * "Liste des étudiants (finances)" — demande explicite du client ("intègre
 * également la GESTION de la listes des etudiant afin qu'on puissent avoir
 * la listes des etudiants avec leurs etat de finances par année académique
 * en fichier exel, pdf, etc... dans la partie Finance"). Écran séparé de
 * Gestion des recettes (confirmé via question de clarification), mais
 * STRUCTURE ET CONTRÔLEUR calqués à l'identique sur
 * App\Http\Controllers\RecetteDossierController (un seul type ici, donc pas
 * de segment `{type}`/resoudreType() : voir le docblock de la migration
 * 2026_10_20_000003_create_listes_finances_etudiants_table.php).
 *
 * AUCUNE relation avec App\Models\Etudiant/App\Models\EtudiantFichier (le
 * "vrai" dossier étudiant) — simple dépôt de fichiers (Excel, PDF...) par
 * année académique, donnant une vue d'ensemble.
 */
class ListeFinanceEtudiantController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');

        $listes = ListeFinanceEtudiant::query()
            ->with(['anneeAcademique', 'fichiers'])
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->get();

        // Tri cliquable (demande explicite du client, "intègre le tri sur
        // tous les autres tableaux nouvellement créés") — voir le docblock
        // de App\Http\Controllers\Concerns\ListeTriable::trierCollection(),
        // même principe que DepenseController::index(). "desc" par défaut :
        // garde le même ordre qu'avant cette fonctionnalité.
        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'annee_academique', 'desc');
        $listes = $this->trierCollection($listes, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        return view('gestion.listes-finances-etudiants.index', [
            'listes' => $listes,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && ListeFinanceEtudiant::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, \Closure(ListeFinanceEtudiant): mixed> */
    protected function colonnesTriables(): array
    {
        return [
            'annee_academique' => fn (ListeFinanceEtudiant $l) => $l->anneeAcademique?->libelle,
            'fichiers_deposes' => fn (ListeFinanceEtudiant $l) => $l->fichiers->count(),
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'create'), 403);

        $anneesDejaUtilisees = ListeFinanceEtudiant::query()->pluck('annee_academique_id');

        return view('gestion.listes-finances-etudiants.form', [
            'anneesAcademiques' => AnneeAcademique::query()
                ->whereNotIn('id', $anneesDejaUtilisees)
                ->orderByDesc('libelle')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'create'), 403);

        $donnees = $request->validate([
            'annee_academique_id' => [
                'required',
                Rule::exists('annees_academiques', 'id'),
                Rule::unique('listes_finances_etudiants', 'annee_academique_id'),
            ],
        ], [
            'annee_academique_id.unique' => 'Une liste existe déjà pour cette année académique.',
        ]);
        $donnees['created_by'] = Auth::id();

        $liste = ListeFinanceEtudiant::create($donnees);

        return redirect()
            ->route('gestion.listes-finances-etudiants.show', $liste)
            ->with('succes', 'Liste créée. Vous pouvez maintenant y déposer des fichiers.');
    }

    public function show(ListeFinanceEtudiant $listeFinanceEtudiant): View
    {
        $listeFinanceEtudiant->load(['anneeAcademique', 'fichiers.document']);

        $parametres = Parametre::actuel();

        return view('gestion.listes-finances-etudiants.show', [
            'liste' => $listeFinanceEtudiant,
            'fichiers' => $listeFinanceEtudiant->fichiers->sortBy('numero'),
            'tailleMaxMo' => $parametres->taille_max_document_mo,
        ]);
    }

    public function destroy(ListeFinanceEtudiant $listeFinanceEtudiant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'delete'), 403);

        $listeFinanceEtudiant->delete(); // $listeFinanceEtudiant lié par liaison de modèle implicite (non corbeillé à ce stade)
        $this->mettreFichiersALaCorbeille($listeFinanceEtudiant);

        return redirect()->route('gestion.listes-finances-etudiants.index')->with('succes', 'Liste mise à la corbeille.');
    }

    public function restore(int $listeFinanceEtudiant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'delete'), 403);

        $listeTrouvee = ListeFinanceEtudiant::onlyTrashed()->findOrFail($listeFinanceEtudiant);
        $listeTrouvee->restore();
        $this->restaurerFichiers($listeTrouvee);

        return back()->with('succes', 'Liste restaurée.');
    }

    /**
     * Cascade MISE À LA CORBEILLE — demande explicite du client ("cascade
     * incohérente" : voir le docblock équivalent de ReunionController pour
     * le détail du problème signalé). Même garde-fou (document déjà à la
     * corbeille ignoré).
     */
    protected function mettreFichiersALaCorbeille(ListeFinanceEtudiant $listeFinanceEtudiant): void
    {
        $listeFinanceEtudiant->loadMissing('fichiers');

        foreach ($listeFinanceEtudiant->fichiers as $fichier) {
            if (! $fichier->document_id) {
                continue;
            }

            $document = Document::query()->find($fichier->document_id);
            if ($document && ! $document->trashed()) {
                $document->delete();
            }
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreFichiersALaCorbeille() ci-dessus. */
    protected function restaurerFichiers(ListeFinanceEtudiant $listeFinanceEtudiant): void
    {
        $listeFinanceEtudiant->loadMissing('fichiers');

        foreach ($listeFinanceEtudiant->fichiers as $fichier) {
            if ($fichier->document_id) {
                Document::onlyTrashed()->find($fichier->document_id)?->restore();
            }
        }
    }

    /** Suppression définitive : met aussi à la corbeille chaque document encore attaché, même raisonnement que les autres écrans dédiés. */
    public function forceDestroy(int $listeFinanceEtudiant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'delete_definitif'), 403);

        $trouve = ListeFinanceEtudiant::onlyTrashed()->with('fichiers')->findOrFail($listeFinanceEtudiant);

        foreach ($trouve->fichiers as $fichier) {
            if ($fichier->document_id) {
                Document::query()->find($fichier->document_id)?->delete();
            }
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.listes-finances-etudiants.index', ['corbeille' => 1])->with('succes', 'Liste supprimée définitivement.');
    }

    /**
     * "Vider la corbeille" : supprime définitivement TOUTES les listes
     * corbeillées en un clic — même principe que DocumentController::
     * viderCorbeille().
     */
    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'delete_definitif'), 403);

        $listes = ListeFinanceEtudiant::onlyTrashed()->with('fichiers')->get();

        foreach ($listes as $liste) {
            foreach ($liste->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $liste->forceDelete();
        }

        return redirect()
            ->route('gestion.listes-finances-etudiants.index', ['corbeille' => 1])
            ->with('succes', $listes->count().' liste(s) supprimée(s) définitivement.');
    }

    /**
     * Mise à la corbeille groupée (sélection multiple sur la liste) —
     * demande explicite du client, même modèle que App\Http\Controllers\
     * ReferentielController::mettreCorbeilleGroupee(). AUCUNE garde "encore
     * utilisé" ici : même comportement que destroy() ci-dessus.
     */
    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $listes = ListeFinanceEtudiant::query()->whereIn('id', $donnees['ids'])->get();

        foreach ($listes as $liste) {
            $liste->delete();
            $this->mettreFichiersALaCorbeille($liste);
        }

        return redirect()->route('gestion.listes-finances-etudiants.index')->with('succes', $this->messageGroupe($listes->count(), 'mise(s) à la corbeille'));
    }

    /** Restauration groupée — pendant de mettreCorbeilleGroupee() ci-dessus pour la corbeille. */
    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $listes = ListeFinanceEtudiant::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($listes as $liste) {
            $liste->restore();
            $this->restaurerFichiers($liste);
        }

        return back()->with('succes', $this->messageGroupe($listes->count(), 'restaurée(s)'));
    }

    /** Suppression définitive groupée — même cascade que forceDestroy()/viderCorbeille() ci-dessus. */
    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $listes = ListeFinanceEtudiant::onlyTrashed()->with('fichiers')->whereIn('id', $donnees['ids'])->get();

        foreach ($listes as $liste) {
            foreach ($liste->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $liste->forceDelete();
        }

        return redirect()
            ->route('gestion.listes-finances-etudiants.index', ['corbeille' => 1])
            ->with('succes', $this->messageGroupe($listes->count(), 'supprimée(s) définitivement'));
    }

    /** Message de retour générique des trois actions groupées ci-dessus — même principe que TypeContratController::messageGroupe(). */
    protected function messageGroupe(int $traites, string $action, int $ignores = 0): string
    {
        $message = "{$traites} élément(s) {$action}.";

        if ($ignores > 0) {
            $message .= " {$ignores} ignoré(s).";
        }

        return $message;
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles (purge automatique) : MÊME cascade, limitée aux
     * listes mises à la corbeille depuis plus de $jours jours. Appelée
     * depuis la console (aucun utilisateur authentifié) — sans
     * abort_unless ni redirection.
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $listes = ListeFinanceEtudiant::onlyTrashed()->with('fichiers')->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($listes as $liste) {
            foreach ($liste->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $liste->forceDelete();
        }

        return ['supprimes' => $listes->count(), 'ignores' => 0];
    }

    /** Ajoute UN NOUVEAU fichier à la liste (en nombre libre, voir le docblock de la classe). */
    public function ajouterFichier(Request $request, ListeFinanceEtudiant $listeFinanceEtudiant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'edit'), 403);

        $libelle = $request->input('libelle');
        $request->validate(['libelle' => ['nullable', 'string', 'max:150']]);

        $document = $this->creerDocumentDepose($request, $listeFinanceEtudiant, $libelle ?: 'Situation financière des étudiants');

        $numeroSuivant = (int) $listeFinanceEtudiant->fichiers()->max('numero') + 1;

        ListeFinanceEtudiantFichier::create([
            'liste_finance_etudiant_id' => $listeFinanceEtudiant->id,
            'numero' => $numeroSuivant,
            'libelle' => $libelle,
            'document_id' => $document->id,
        ]);

        return back()->with('succes', 'Fichier ajouté.');
    }

    /** Retire ENTIÈREMENT un fichier de la liste (document + ligne). */
    public function supprimerFichier(ListeFinanceEtudiant $listeFinanceEtudiant, ListeFinanceEtudiantFichier $fichier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_finances_etudiants', 'delete'), 403);
        abort_if($fichier->liste_finance_etudiant_id !== $listeFinanceEtudiant->id, 404);

        $reponse = $this->refuserSiVerrouille($fichier->document);
        if ($reponse) {
            return $reponse;
        }

        if ($fichier->document_id) {
            Document::query()->find($fichier->document_id)?->delete();
        }

        $fichier->delete();

        return back()->with('succes', 'Fichier retiré.');
    }

    /** Dépose le fichier envoyé et crée le App\Models\Document derrière — même principe que RecetteDossierController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, ListeFinanceEtudiant $liste, string $libelleDescription): Document
    {
        $typeDocument = $this->typeDocumentListeFinance();
        abort_if(! $typeDocument, 500, "Le type de document \"LISTE_ETUDIANTS_FINANCES\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;

        $donnees = $request->validate([
            'fichier' => [
                'required',
                'file',
                'max:'.$tailleMaxKo,
                \App\Support\TypesFichiers::regle($parametres->types_fichiers_autorises),
            ],
        ]);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => 'Situation financière des étudiants '.$liste->anneeAcademique?->libelle.' — '.$libelleDescription,
            'type_document_id' => $typeDocument->id,
            'annee_academique_id' => $liste->annee_academique_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Type de document LISTE_ETUDIANTS_FINANCES déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocumentListeFinance(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'LISTE_ETUDIANTS_FINANCES')->first();
    }
}
