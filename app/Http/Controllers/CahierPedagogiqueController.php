<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\AnneeAcademique;
use App\Models\CahierPedagogique;
use App\Models\Document;
use App\Models\Filiere;
use App\Models\Niveau;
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
 * "Document INGRIDD" (voir le docblock de App\Http\Controllers\
 * StatistiqueIngriddController pour le contexte général) — nouveau volet :
 * la gestion du Cahier pédagogique (demande explicite du client, "Gestion
 * Cahier Pédagogique (Par année académique, Filière, Niveau)"). EXACT
 * MIROIR de App\Http\Controllers\ProgrammeController — voir le docblock de
 * App\Models\CahierPedagogique/de la migration
 * 2026_10_31_000002_create_cahiers_pedagogiques_table.php pour le détail des
 * choix (création manuelle, confirmée par le client).
 *
 * `annee_academique_id`/`niveau_id`/`filiere_id` ne sont JAMAIS modifiables
 * après création (même principe que `niveau_id`/`filiere_id` sur
 * App\Http\Controllers\ProgrammeController) : seuls libellé/ordre/actif
 * restent modifiables, voir valider() ci-dessous.
 */
class CahierPedagogiqueController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');

        $colonnesTriables = $this->colonnesTriables();
        $triResolu = $this->resoudreTri($request, $colonnesTriables, 'ordre', 'asc');

        $requete = CahierPedagogique::query()
            ->with(['anneeAcademique', 'niveau', 'filiere', 'document'])
            ->when($corbeille, fn ($q) => $q->onlyTrashed());
        $this->appliquerTri($requete, $colonnesTriables, $triResolu);

        $cahiers = $requete->paginate(\App\Support\ParPage::valeur(10))->withQueryString();

        return view('gestion.cahiers-pedagogiques.index', [
            'cahiers' => $cahiers,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && CahierPedagogique::onlyTrashed()->exists(),
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
            'triActuel' => $triResolu[0],
            'directionActuelle' => $triResolu[1],
        ]);
    }

    /** @return array<string, string|\Closure> */
    protected function colonnesTriables(): array
    {
        return [
            'annee_academique' => fn ($query, string $direction) => $query->orderBy(
                AnneeAcademique::select('libelle')->whereColumn('annees_academiques.id', 'cahiers_pedagogiques.annee_academique_id'),
                $direction
            ),
            'niveau' => fn ($query, string $direction) => $query->orderBy(
                Niveau::select('libelle')->whereColumn('niveaux.id', 'cahiers_pedagogiques.niveau_id'),
                $direction
            ),
            'filiere' => fn ($query, string $direction) => $query->orderBy(
                Filiere::select('libelle')->whereColumn('filieres.id', 'cahiers_pedagogiques.filiere_id'),
                $direction
            ),
            'ordre' => 'ordre',
            'actif' => 'actif',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'create'), 403);

        return view('gestion.cahiers-pedagogiques.form', [
            'cahier' => null,
            'anneesAcademiques' => AnneeAcademique::query()->where('actif', true)->orderByDesc('libelle')->get(),
            'niveaux' => Niveau::query()->where('actif', true)->orderBy('ordre')->get(),
            'filieres' => Filiere::query()->where('actif', true)->orderBy('ordre')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'create'), 403);

        $donnees = $this->valider($request, null);
        $donnees['created_by'] = Auth::id();

        $cahier = CahierPedagogique::create($donnees);

        return redirect()
            ->route('gestion.cahiers-pedagogiques.index')
            ->with('succes', 'Cahier pédagogique ajouté : '.$cahier->libelleAffiche().'.');
    }

    public function edit(CahierPedagogique $cahierPedagogique): View
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'edit'), 403);

        return view('gestion.cahiers-pedagogiques.form', [
            'cahier' => $cahierPedagogique,
            'anneesAcademiques' => AnneeAcademique::query()->where('actif', true)->orderByDesc('libelle')->get(),
            'niveaux' => Niveau::query()->where('actif', true)->orderBy('ordre')->get(),
            'filieres' => Filiere::query()->where('actif', true)->orderBy('ordre')->get(),
        ]);
    }

    public function update(Request $request, CahierPedagogique $cahierPedagogique): RedirectResponse
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'edit'), 403);

        $cahierPedagogique->update($this->valider($request, $cahierPedagogique));

        return redirect()->route('gestion.cahiers-pedagogiques.index')->with('succes', 'Cahier pédagogique modifié.');
    }

    public function destroy(CahierPedagogique $cahierPedagogique): RedirectResponse
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'delete'), 403);

        $cahierPedagogique->delete();
        $this->mettreFichierALaCorbeille($cahierPedagogique);

        return back()->with('succes', 'Cahier pédagogique mis à la corbeille.');
    }

    public function restore(int $cahierPedagogique): RedirectResponse
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'delete'), 403);

        $trouve = CahierPedagogique::onlyTrashed()->findOrFail($cahierPedagogique);
        $trouve->restore();

        if ($trouve->document_id) {
            Document::onlyTrashed()->find($trouve->document_id)?->restore();
        }

        return back()->with('succes', 'Cahier pédagogique restauré.');
    }

    public function forceDestroy(int $cahierPedagogique): RedirectResponse
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'delete_definitif'), 403);

        $trouve = CahierPedagogique::onlyTrashed()->findOrFail($cahierPedagogique);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.cahiers-pedagogiques.index', ['corbeille' => 1])->with('succes', 'Cahier pédagogique supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'delete_definitif'), 403);

        $cahiers = CahierPedagogique::onlyTrashed()->get();

        foreach ($cahiers as $cahier) {
            if ($cahier->document_id) {
                Document::query()->find($cahier->document_id)?->delete();
            }
            $cahier->forceDelete();
        }

        return redirect()
            ->route('gestion.cahiers-pedagogiques.index', ['corbeille' => 1])
            ->with('succes', $cahiers->count().' cahier(s) pédagogique(s) supprimé(s) définitivement.');
    }

    /**
     * Mise à la corbeille groupée (sélection multiple sur la liste) —
     * demande explicite du client, même modèle que App\Http\Controllers\
     * ReferentielController::mettreCorbeilleGroupee(). AUCUNE garde "encore
     * utilisé" ici : même comportement que destroy() ci-dessus.
     */
    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $cahiers = CahierPedagogique::query()->whereIn('id', $donnees['ids'])->get();

        foreach ($cahiers as $cahier) {
            $cahier->delete();
            $this->mettreFichierALaCorbeille($cahier);
        }

        return redirect()->route('gestion.cahiers-pedagogiques.index')->with('succes', $this->messageGroupe($cahiers->count(), 'mis(e)(s) à la corbeille'));
    }

    /** Restauration groupée — pendant de mettreCorbeilleGroupee() ci-dessus pour la corbeille, même cascade que restore() ci-dessus. */
    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $cahiers = CahierPedagogique::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($cahiers as $cahier) {
            $cahier->restore();

            if ($cahier->document_id) {
                Document::onlyTrashed()->find($cahier->document_id)?->restore();
            }
        }

        return back()->with('succes', $this->messageGroupe($cahiers->count(), 'restauré(e)(s)'));
    }

    /** Suppression définitive groupée — même cascade que forceDestroy()/viderCorbeille() ci-dessus. */
    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $cahiers = CahierPedagogique::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($cahiers as $cahier) {
            if ($cahier->document_id) {
                Document::query()->find($cahier->document_id)?->delete();
            }

            $cahier->forceDelete();
        }

        return redirect()
            ->route('gestion.cahiers-pedagogiques.index', ['corbeille' => 1])
            ->with('succes', $this->messageGroupe($cahiers->count(), 'supprimé(e)(s) définitivement'));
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

    /** Pendant de viderCorbeille() pour App\Console\Commands\PurgerCorbeilles. */
    public function purgerAnciennes(int $jours): array
    {
        $cahiers = CahierPedagogique::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($cahiers as $cahier) {
            if ($cahier->document_id) {
                Document::query()->find($cahier->document_id)?->delete();
            }
            $cahier->forceDelete();
        }

        return ['supprimes' => $cahiers->count(), 'ignores' => 0];
    }

    /** Dépose (ou remplace) le fichier de ce cahier pédagogique — UN SEUL fichier, directement sur `document_id` (pas de table de "cases" séparée), même principe que App\Http\Controllers\ProgrammeController::uploaderCurriculum(). */
    public function uploaderFichier(Request $request, CahierPedagogique $cahierPedagogique): RedirectResponse
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($cahierPedagogique->document);
        if ($reponse) {
            return $reponse;
        }

        $type = TypeDocument::query()->where('code', 'CAHIER_PEDAGOGIQUE')->first();
        abort_if(! $type, 500, "Le type de document \"CAHIER_PEDAGOGIQUE\" est introuvable — contactez l'administrateur.");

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

        $cahierPedagogique->loadMissing(['niveau', 'filiere']);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        $document = Document::create([
            'description' => 'Cahier pédagogique — '.$cahierPedagogique->libelleAffiche(),
            'type_document_id' => $type->id,
            'filiere_id' => $cahierPedagogique->filiere_id,
            'niveau_id' => $cahierPedagogique->niveau_id,
            'annee_academique_id' => $cahierPedagogique->annee_academique_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $cahierPedagogique->document_id;
        $cahierPedagogique->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(CahierPedagogique $cahierPedagogique): RedirectResponse
    {
        abort_unless(ResourceAccess::can('cahiers_pedagogiques', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($cahierPedagogique->document);
        if ($reponse) {
            return $reponse;
        }

        if ($cahierPedagogique->document_id) {
            Document::query()->find($cahierPedagogique->document_id)?->delete();
            $cahierPedagogique->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    protected function mettreFichierALaCorbeille(CahierPedagogique $cahierPedagogique): void
    {
        if ($cahierPedagogique->document_id) {
            $document = Document::query()->find($cahierPedagogique->document_id);
            if ($document && ! $document->trashed()) {
                $document->delete();
            }
        }
    }

    /**
     * @return array<string, mixed>
     *
     * Unicité (annee_academique_id, niveau_id, filiere_id) revalidée ici via
     * Rule::unique() avec des clauses ->where() — même principe que
     * App\Http\Controllers\ProgrammeController::valider() pour la paire
     * niveau/filière.
     */
    protected function valider(Request $request, ?CahierPedagogique $cahier): array
    {
        $donnees = $request->validate([
            'annee_academique_id' => [
                $cahier ? 'nullable' : 'required',
                Rule::exists('annees_academiques', 'id'),
                Rule::unique('cahiers_pedagogiques', 'annee_academique_id')
                    ->where(fn ($q) => $q->where('niveau_id', $request->input('niveau_id'))->where('filiere_id', $request->input('filiere_id')))
                    ->ignore($cahier?->id),
            ],
            'niveau_id' => [
                $cahier ? 'nullable' : 'required',
                Rule::exists('niveaux', 'id'),
            ],
            'filiere_id' => [
                $cahier ? 'nullable' : 'required',
                Rule::exists('filieres', 'id'),
            ],
            'libelle' => ['nullable', 'string', 'max:150'],
            'ordre' => ['required', 'integer', 'min:0'],
        ], [
            'annee_academique_id.unique' => 'Un cahier pédagogique existe déjà pour cette combinaison année/niveau/filière.',
        ]);

        $donnees['actif'] = $request->boolean('actif');

        if ($cahier) {
            // annee_academique_id/niveau_id/filiere_id ne se modifient jamais après création — voir le docblock de la classe.
            unset($donnees['annee_academique_id'], $donnees['niveau_id'], $donnees['filiere_id']);
        } else {
            $donnees['annee_academique_id'] = (int) $donnees['annee_academique_id'];
            $donnees['niveau_id'] = (int) $donnees['niveau_id'];
            $donnees['filiere_id'] = (int) $donnees['filiere_id'];
        }

        return $donnees;
    }
}
