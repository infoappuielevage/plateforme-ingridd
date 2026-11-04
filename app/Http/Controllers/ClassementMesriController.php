<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\ClassementMesri;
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
 * Gestion du Classement du MESRI — demande explicite du client ("comme pour
 * la gestion des états financiers, j'ai besoin d'un menu pour la Gestion
 * Classement du MESRI qui est par année"), EXACT MIROIR
 * d'App\Http\Controllers\EtatFinancierController (voir son docblock pour le
 * détail complet des choix de structure) : un enregistrement = une année
 * civile + un fichier déposé (un vrai App\Models\Document) + une observation,
 * UN SEUL fichier par enregistrement (`document_id` directement sur
 * App\Models\ClassementMesri, pas de table de "cases" séparée).
 */
class ClassementMesriController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        // Filtres — demande explicite du client ("ajoute d'autre filtres...
        // pour faciliter les recherches") : une année précise, l'état du
        // fichier (déposé/vide) et une recherche libre sur l'observation —
        // même principe que les filtres déjà ajoutés sur Courrier Arrivée/
        // Départ (voir App\Http\Controllers\CourrierArriveeController::index()).
        $anneeFiltre = $request->integer('annee') ?: null;
        $fichierFiltre = $request->string('fichier')->toString();
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'annee', 'desc');

        $classements = ClassementMesri::query()
            ->with('document')
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeFiltre, fn ($q) => $q->where('annee', $anneeFiltre))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', fn ($q) => $q->where('observation', 'like', "%{$recherche}%"));

        $this->appliquerTri($classements, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $classements = $classements->paginate(10)->withQueryString();

        return view('gestion.classement-mesri.index', [
            'classements' => $classements,
            'corbeille' => $corbeille,
            'anneeFiltre' => $anneeFiltre,
            'fichierFiltre' => $fichierFiltre,
            'recherche' => $recherche,
            'anneesDisponibles' => ClassementMesri::query()->distinct()->orderByDesc('annee')->pluck('annee'),
            'corbeillePeutEtreVidee' => $corbeille && ClassementMesri::onlyTrashed()->exists(),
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
        abort_unless(ResourceAccess::can('classement_mesri', 'create'), 403);

        return view('gestion.classement-mesri.form', ['classement' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $classement = ClassementMesri::create($donnees);

        return redirect()
            ->route('gestion.classement-mesri.show', $classement)
            ->with('succes', 'Classement MESRI créé. Vous pouvez maintenant y déposer le fichier.');
    }

    public function show(ClassementMesri $classement): View
    {
        $classement->load(['document', 'creePar']);

        $parametres = Parametre::actuel();

        return view('gestion.classement-mesri.show', [
            'classement' => $classement,
            'tailleMaxMo' => $parametres->taille_max_document_mo,
        ]);
    }

    public function edit(ClassementMesri $classement): View
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'edit'), 403);

        return view('gestion.classement-mesri.form', ['classement' => $classement]);
    }

    public function update(Request $request, ClassementMesri $classement): RedirectResponse
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'edit'), 403);

        $classement->update($this->valider($request, $classement));

        return redirect()
            ->route('gestion.classement-mesri.show', $classement)
            ->with('succes', 'Classement MESRI modifié.');
    }

    public function destroy(ClassementMesri $classement): RedirectResponse
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'delete'), 403);

        $classement->delete();
        $this->mettreDocumentALaCorbeille($classement);

        return redirect()->route('gestion.classement-mesri.index')->with('succes', 'Classement MESRI mis à la corbeille.');
    }

    public function restore(int $classement): RedirectResponse
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'delete'), 403);

        $trouve = ClassementMesri::onlyTrashed()->findOrFail($classement);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Classement MESRI restauré.');
    }

    /** Cascade MISE À LA CORBEILLE — EXACT MIROIR d'EtatFinancierController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(ClassementMesri $classement): void
    {
        if (! $classement->document_id) {
            return;
        }

        $document = Document::query()->find($classement->document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentALaCorbeille() ci-dessus. */
    protected function restaurerDocument(ClassementMesri $classement): void
    {
        if ($classement->document_id) {
            Document::onlyTrashed()->find($classement->document_id)?->restore();
        }
    }

    public function forceDestroy(int $classement): RedirectResponse
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'delete_definitif'), 403);

        $trouve = ClassementMesri::onlyTrashed()->findOrFail($classement);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.classement-mesri.index', ['corbeille' => 1])->with('succes', 'Classement MESRI supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'delete_definitif'), 403);

        $classements = ClassementMesri::onlyTrashed()->get();

        foreach ($classements as $classement) {
            if ($classement->document_id) {
                Document::query()->find($classement->document_id)?->delete();
            }

            $classement->forceDelete();
        }

        return redirect()
            ->route('gestion.classement-mesri.index', ['corbeille' => 1])
            ->with('succes', $classements->count().' classement(s) MESRI supprimé(s) définitivement.');
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles — EXACT MIROIR d'EtatFinancierController::purgerAnciennes().
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $classements = ClassementMesri::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($classements as $classement) {
            if ($classement->document_id) {
                Document::query()->find($classement->document_id)?->delete();
            }

            $classement->forceDelete();
        }

        return ['supprimes' => $classements->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'delete'), 403);

        $donnees = $request->validate([
            'classements' => ['required', 'array', 'min:1'],
            'classements.*' => ['integer'],
        ]);

        $classements = ClassementMesri::query()->whereIn('id', $donnees['classements'])->get();

        foreach ($classements as $classement) {
            $classement->delete();
            $this->mettreDocumentALaCorbeille($classement);
        }

        return back()->with('succes', $classements->count().' classement(s) MESRI mis à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'delete'), 403);

        $donnees = $request->validate([
            'classements' => ['required', 'array', 'min:1'],
            'classements.*' => ['integer'],
        ]);

        $classements = ClassementMesri::onlyTrashed()->whereIn('id', $donnees['classements'])->get();

        foreach ($classements as $classement) {
            $classement->restore();
            $this->restaurerDocument($classement);
        }

        return back()->with('succes', $classements->count().' classement(s) MESRI restauré(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'classements' => ['required', 'array', 'min:1'],
            'classements.*' => ['integer'],
        ]);

        $classements = ClassementMesri::onlyTrashed()->whereIn('id', $donnees['classements'])->get();

        foreach ($classements as $classement) {
            if ($classement->document_id) {
                Document::query()->find($classement->document_id)?->delete();
            }

            $classement->forceDelete();
        }

        return back()->with('succes', $classements->count().' classement(s) MESRI supprimé(s) définitivement.');
    }

    /** Dépose (ou remplace) LE fichier du classement — case fixe unique, voir le docblock de la classe. */
    public function uploaderFichier(Request $request, ClassementMesri $classement): RedirectResponse
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($classement->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $classement);

        $ancienDocumentId = $classement->document_id;
        $classement->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(ClassementMesri $classement): RedirectResponse
    {
        abort_unless(ResourceAccess::can('classement_mesri', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($classement->document);
        if ($reponse) {
            return $reponse;
        }

        if ($classement->document_id) {
            Document::query()->find($classement->document_id)?->delete();
            $classement->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?ClassementMesri $classement = null): array
    {
        return $request->validate([
            // max dynamique = année civile en cours — EXACT MIROIR du garde-fou
            // ajouté à EtatFinancierController::valider() (demande explicite
            // du client, incohérence signalée sur les champs date/année).
            // BUG CORRIGÉ ICI : l'unicité ignorait les lignes à la corbeille,
            // alors que la table n'a plus de contrainte unique brute en base
            // (voir le docblock de la migration create_classements_mesri_table) —
            // sans ce ->whereNull('deleted_at'), impossible de recréer un
            // enregistrement pour une année dont l'ancien est seulement à la
            // corbeille.
            'annee' => [
                'required', 'integer', 'min:2000', 'max:'.now()->year,
                Rule::unique('classements_mesri', 'annee')
                    ->where(fn ($q) => $q->whereNull('deleted_at'))
                    ->ignore($classement?->id),
            ],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** Dépose le fichier envoyé et crée le App\Models\Document derrière — EXACT MIROIR d'EtatFinancierController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, ClassementMesri $classement): Document
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"CLASSEMENT_MESRI\" est introuvable — contactez l'administrateur.");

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
            'description' => 'Classement MESRI '.$classement->annee,
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Type de document CLASSEMENT_MESRI déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'CLASSEMENT_MESRI')->first();
    }
}
