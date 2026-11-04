<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Assurance;
use App\Models\Document;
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
 * Gestion des Assurances — demande explicite du client ("comme pour la
 * gestion des états financiers, j'ai besoin d'un menu pour... la Gestion des
 * Assurances qui est par année"), EXACT MIROIR
 * d'App\Http\Controllers\EtatFinancierController (voir son docblock pour le
 * détail complet des choix de structure) : un enregistrement = une année
 * civile + un fichier déposé (un vrai App\Models\Document) + une observation,
 * UN SEUL fichier par enregistrement (`document_id` directement sur
 * App\Models\Assurance, pas de table de "cases" séparée).
 */
class AssuranceController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('assurances', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        // Filtres — EXACT MIROIR de ClassementMesriController::index() (demande
        // explicite du client, "ajoute d'autre filtres... pour faciliter les
        // recherches").
        $anneeFiltre = $request->integer('annee') ?: null;
        $fichierFiltre = $request->string('fichier')->toString();
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'annee', 'desc');

        $assurances = Assurance::query()
            ->with('document')
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeFiltre, fn ($q) => $q->where('annee', $anneeFiltre))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', fn ($q) => $q->where('observation', 'like', "%{$recherche}%"));

        $this->appliquerTri($assurances, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $assurances = $assurances->paginate(10)->withQueryString();

        return view('gestion.assurances.index', [
            'assurances' => $assurances,
            'corbeille' => $corbeille,
            'anneeFiltre' => $anneeFiltre,
            'fichierFiltre' => $fichierFiltre,
            'recherche' => $recherche,
            'anneesDisponibles' => Assurance::query()->distinct()->orderByDesc('annee')->pluck('annee'),
            'corbeillePeutEtreVidee' => $corbeille && Assurance::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, string> */
    protected function colonnesTriables(): array
    {
        return [
            'annee' => 'annee',
            'fichier' => 'document_id',
            'observation' => 'observation',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('assurances', 'create'), 403);

        return view('gestion.assurances.form', ['assurance' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('assurances', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $assurance = Assurance::create($donnees);

        return redirect()
            ->route('gestion.assurances.show', $assurance)
            ->with('succes', 'Assurance créée. Vous pouvez maintenant y déposer le fichier.');
    }

    public function show(Assurance $assurance): View
    {
        $assurance->load(['document', 'creePar']);

        $parametres = Parametre::actuel();

        return view('gestion.assurances.show', [
            'assurance' => $assurance,
            'tailleMaxMo' => $parametres->taille_max_document_mo,
        ]);
    }

    public function edit(Assurance $assurance): View
    {
        abort_unless(ResourceAccess::can('assurances', 'edit'), 403);

        return view('gestion.assurances.form', ['assurance' => $assurance]);
    }

    public function update(Request $request, Assurance $assurance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('assurances', 'edit'), 403);

        $assurance->update($this->valider($request, $assurance));

        return redirect()
            ->route('gestion.assurances.show', $assurance)
            ->with('succes', 'Assurance modifiée.');
    }

    public function destroy(Assurance $assurance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('assurances', 'delete'), 403);

        $assurance->delete();
        $this->mettreDocumentALaCorbeille($assurance);

        return redirect()->route('gestion.assurances.index')->with('succes', 'Assurance mise à la corbeille.');
    }

    public function restore(int $assurance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('assurances', 'delete'), 403);

        $trouve = Assurance::onlyTrashed()->findOrFail($assurance);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Assurance restaurée.');
    }

    /** Cascade MISE À LA CORBEILLE — EXACT MIROIR d'EtatFinancierController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(Assurance $assurance): void
    {
        if (! $assurance->document_id) {
            return;
        }

        $document = Document::query()->find($assurance->document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentALaCorbeille() ci-dessus. */
    protected function restaurerDocument(Assurance $assurance): void
    {
        if ($assurance->document_id) {
            Document::onlyTrashed()->find($assurance->document_id)?->restore();
        }
    }

    public function forceDestroy(int $assurance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('assurances', 'delete_definitif'), 403);

        $trouve = Assurance::onlyTrashed()->findOrFail($assurance);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.assurances.index', ['corbeille' => 1])->with('succes', 'Assurance supprimée définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('assurances', 'delete_definitif'), 403);

        $assurances = Assurance::onlyTrashed()->get();

        foreach ($assurances as $assurance) {
            if ($assurance->document_id) {
                Document::query()->find($assurance->document_id)?->delete();
            }

            $assurance->forceDelete();
        }

        return redirect()
            ->route('gestion.assurances.index', ['corbeille' => 1])
            ->with('succes', $assurances->count().' assurance(s) supprimée(s) définitivement.');
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles — EXACT MIROIR d'EtatFinancierController::purgerAnciennes().
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $assurances = Assurance::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($assurances as $assurance) {
            if ($assurance->document_id) {
                Document::query()->find($assurance->document_id)?->delete();
            }

            $assurance->forceDelete();
        }

        return ['supprimes' => $assurances->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('assurances', 'delete'), 403);

        $donnees = $request->validate([
            'assurances' => ['required', 'array', 'min:1'],
            'assurances.*' => ['integer'],
        ]);

        $assurances = Assurance::query()->whereIn('id', $donnees['assurances'])->get();

        foreach ($assurances as $assurance) {
            $assurance->delete();
            $this->mettreDocumentALaCorbeille($assurance);
        }

        return back()->with('succes', $assurances->count().' assurance(s) mise(s) à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('assurances', 'delete'), 403);

        $donnees = $request->validate([
            'assurances' => ['required', 'array', 'min:1'],
            'assurances.*' => ['integer'],
        ]);

        $assurances = Assurance::onlyTrashed()->whereIn('id', $donnees['assurances'])->get();

        foreach ($assurances as $assurance) {
            $assurance->restore();
            $this->restaurerDocument($assurance);
        }

        return back()->with('succes', $assurances->count().' assurance(s) restaurée(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('assurances', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'assurances' => ['required', 'array', 'min:1'],
            'assurances.*' => ['integer'],
        ]);

        $assurances = Assurance::onlyTrashed()->whereIn('id', $donnees['assurances'])->get();

        foreach ($assurances as $assurance) {
            if ($assurance->document_id) {
                Document::query()->find($assurance->document_id)?->delete();
            }

            $assurance->forceDelete();
        }

        return back()->with('succes', $assurances->count().' assurance(s) supprimée(s) définitivement.');
    }

    /** Dépose (ou remplace) LE fichier de l'assurance — case fixe unique, voir le docblock de la classe. */
    public function uploaderFichier(Request $request, Assurance $assurance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('assurances', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($assurance->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $assurance);

        $ancienDocumentId = $assurance->document_id;
        $assurance->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(Assurance $assurance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('assurances', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($assurance->document);
        if ($reponse) {
            return $reponse;
        }

        if ($assurance->document_id) {
            Document::query()->find($assurance->document_id)?->delete();
            $assurance->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?Assurance $assurance = null): array
    {
        return $request->validate([
            // max dynamique = année civile en cours — EXACT MIROIR du garde-fou
            // ajouté à EtatFinancierController::valider() (demande explicite
            // du client, incohérence signalée sur les champs date/année).
            // BUG CORRIGÉ ICI : l'unicité ignorait les lignes à la corbeille,
            // alors que la table n'a plus de contrainte unique brute en base
            // (voir le docblock de la migration create_assurances_table) —
            // sans ce ->whereNull('deleted_at'), impossible de recréer un
            // enregistrement pour une année dont l'ancien est seulement à la
            // corbeille.
            'annee' => [
                'required', 'integer', 'min:2000', 'max:'.now()->year,
                Rule::unique('assurances', 'annee')
                    ->where(fn ($q) => $q->whereNull('deleted_at'))
                    ->ignore($assurance?->id),
            ],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** Dépose le fichier envoyé et crée le App\Models\Document derrière — EXACT MIROIR d'EtatFinancierController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, Assurance $assurance): Document
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"ASSURANCE\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;
        $mimesAutorises = TypesFichiers::mimesPour($parametres->types_fichiers_autorises);

        $donnees = $request->validate([
            'fichier' => [
                'required',
                'file',
                'max:'.$tailleMaxKo,
                Rule::when(! empty($mimesAutorises), ['mimetypes:'.implode(',', $mimesAutorises)]),
            ],
        ]);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => 'Assurance '.$assurance->annee,
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Type de document ASSURANCE déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'ASSURANCE')->first();
    }
}
