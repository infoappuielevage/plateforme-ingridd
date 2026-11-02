<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\BilanCoursLigne;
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
 * Gestion des Bilans des cours en ligne — type trouvé sans écran dédié lors
 * de l'audit du menu "Tous les documents" (demande explicite du client,
 * "creons en comme comme pour les autres"), confirmé par le client comme un
 * type vraiment nouveau — EXACT MIROIR d'App\Http\Controllers\
 * SortieEtudeController (voir son docblock pour le détail complet des choix
 * de structure), sur le même principe "registre annuel simple" : un
 * enregistrement = une année civile + un fichier déposé (un vrai
 * App\Models\Document) + une observation, UN SEUL fichier par
 * enregistrement (`document_id` directement sur App\Models\BilanCoursLigne,
 * pas de table de "cases" séparée).
 */
class BilanCoursLigneController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        // Filtres — même principe que resources/views/gestion/sortie-etude/index.blade.php.
        $anneeFiltre = $request->integer('annee') ?: null;
        $fichierFiltre = $request->string('fichier')->toString();
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'annee', 'desc');

        $bilans = BilanCoursLigne::query()
            ->with('document')
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeFiltre, fn ($q) => $q->where('annee', $anneeFiltre))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', fn ($q) => $q->where('observation', 'like', "%{$recherche}%"));

        $this->appliquerTri($bilans, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $bilans = $bilans->paginate(10)->withQueryString();

        return view('gestion.bilan-cours-ligne.index', [
            'bilans' => $bilans,
            'corbeille' => $corbeille,
            'anneeFiltre' => $anneeFiltre,
            'fichierFiltre' => $fichierFiltre,
            'recherche' => $recherche,
            'anneesDisponibles' => BilanCoursLigne::query()->distinct()->orderByDesc('annee')->pluck('annee'),
            'corbeillePeutEtreVidee' => $corbeille && BilanCoursLigne::onlyTrashed()->exists(),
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
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'create'), 403);

        return view('gestion.bilan-cours-ligne.form', ['bilan' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $bilan = BilanCoursLigne::create($donnees);

        return redirect()
            ->route('gestion.bilan-cours-ligne.show', $bilan)
            ->with('succes', 'Bilan créé. Vous pouvez maintenant y déposer le fichier.');
    }

    public function show(BilanCoursLigne $bilan): View
    {
        $bilan->load(['document', 'creePar']);

        $parametres = Parametre::actuel();

        return view('gestion.bilan-cours-ligne.show', [
            'bilan' => $bilan,
            'tailleMaxMo' => $parametres->taille_max_document_mo,
        ]);
    }

    public function edit(BilanCoursLigne $bilan): View
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'edit'), 403);

        return view('gestion.bilan-cours-ligne.form', ['bilan' => $bilan]);
    }

    public function update(Request $request, BilanCoursLigne $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'edit'), 403);

        $bilan->update($this->valider($request, $bilan));

        return redirect()
            ->route('gestion.bilan-cours-ligne.show', $bilan)
            ->with('succes', 'Bilan modifié.');
    }

    public function destroy(BilanCoursLigne $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'delete'), 403);

        $bilan->delete();
        $this->mettreDocumentALaCorbeille($bilan);

        return redirect()->route('gestion.bilan-cours-ligne.index')->with('succes', 'Bilan mis à la corbeille.');
    }

    public function restore(int $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'delete'), 403);

        $trouve = BilanCoursLigne::onlyTrashed()->findOrFail($bilan);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Bilan restauré.');
    }

    /** Cascade MISE À LA CORBEILLE — EXACT MIROIR de SortieEtudeController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(BilanCoursLigne $bilan): void
    {
        if (! $bilan->document_id) {
            return;
        }

        $document = Document::query()->find($bilan->document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentALaCorbeille() ci-dessus. */
    protected function restaurerDocument(BilanCoursLigne $bilan): void
    {
        if ($bilan->document_id) {
            Document::onlyTrashed()->find($bilan->document_id)?->restore();
        }
    }

    public function forceDestroy(int $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'delete_definitif'), 403);

        $trouve = BilanCoursLigne::onlyTrashed()->findOrFail($bilan);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.bilan-cours-ligne.index', ['corbeille' => 1])->with('succes', 'Bilan supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'delete_definitif'), 403);

        $bilans = BilanCoursLigne::onlyTrashed()->get();

        foreach ($bilans as $bilan) {
            if ($bilan->document_id) {
                Document::query()->find($bilan->document_id)?->delete();
            }

            $bilan->forceDelete();
        }

        return redirect()
            ->route('gestion.bilan-cours-ligne.index', ['corbeille' => 1])
            ->with('succes', $bilans->count().' bilan(s) supprimé(s) définitivement.');
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles — EXACT MIROIR de SortieEtudeController::purgerAnciennes().
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $bilans = BilanCoursLigne::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($bilans as $bilan) {
            if ($bilan->document_id) {
                Document::query()->find($bilan->document_id)?->delete();
            }

            $bilan->forceDelete();
        }

        return ['supprimes' => $bilans->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'delete'), 403);

        $donnees = $request->validate([
            'bilans' => ['required', 'array', 'min:1'],
            'bilans.*' => ['integer'],
        ]);

        $bilans = BilanCoursLigne::query()->whereIn('id', $donnees['bilans'])->get();

        foreach ($bilans as $bilan) {
            $bilan->delete();
            $this->mettreDocumentALaCorbeille($bilan);
        }

        return back()->with('succes', $bilans->count().' bilan(s) mis à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'delete'), 403);

        $donnees = $request->validate([
            'bilans' => ['required', 'array', 'min:1'],
            'bilans.*' => ['integer'],
        ]);

        $bilans = BilanCoursLigne::onlyTrashed()->whereIn('id', $donnees['bilans'])->get();

        foreach ($bilans as $bilan) {
            $bilan->restore();
            $this->restaurerDocument($bilan);
        }

        return back()->with('succes', $bilans->count().' bilan(s) restauré(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'bilans' => ['required', 'array', 'min:1'],
            'bilans.*' => ['integer'],
        ]);

        $bilans = BilanCoursLigne::onlyTrashed()->whereIn('id', $donnees['bilans'])->get();

        foreach ($bilans as $bilan) {
            if ($bilan->document_id) {
                Document::query()->find($bilan->document_id)?->delete();
            }

            $bilan->forceDelete();
        }

        return back()->with('succes', $bilans->count().' bilan(s) supprimé(s) définitivement.');
    }

    /** Dépose (ou remplace) LE fichier du bilan — case fixe unique, voir le docblock de la classe. */
    public function uploaderFichier(Request $request, BilanCoursLigne $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($bilan->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $bilan);

        $ancienDocumentId = $bilan->document_id;
        $bilan->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(BilanCoursLigne $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_ligne', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($bilan->document);
        if ($reponse) {
            return $reponse;
        }

        if ($bilan->document_id) {
            Document::query()->find($bilan->document_id)?->delete();
            $bilan->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?BilanCoursLigne $bilan = null): array
    {
        return $request->validate([
            // max dynamique = année civile en cours — EXACT MIROIR du garde-fou
            // d'App\Http\Controllers\SortieEtudeController::valider().
            'annee' => ['required', 'integer', 'min:2000', 'max:'.now()->year, Rule::unique('bilans_cours_ligne', 'annee')->ignore($bilan?->id)],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** Dépose le fichier envoyé et crée le App\Models\Document derrière — EXACT MIROIR de SortieEtudeController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, BilanCoursLigne $bilan): Document
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"BILAN_COURS_LIGNE\" est introuvable — contactez l'administrateur.");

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
            'description' => 'Bilan des cours en ligne '.$bilan->annee,
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Type de document BILAN_COURS_LIGNE déjà existant (voir TypeDocumentSeeder). */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'BILAN_COURS_LIGNE')->first();
    }
}
