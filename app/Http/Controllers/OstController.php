<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Document;
use App\Models\Ost;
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
 * Gestion OST ("Office de santé des travailleurs") — demande explicite du
 * client ("comme pour la gestion des états financiers, j'ai besoin d'un menu
 * pour... la Gestion OST, composé de la Visite médicale et la visite des
 * locaux ; également annuel"). MÊME PRINCIPE qu'App\Http\Controllers\
 * EtatFinancierController (un enregistrement = une année civile, voir son
 * docblock) — SEULE différence : DEUX fichiers par enregistrement au lieu
 * d'un seul, un pour chaque volet ("Visite médicale"/"Visite des locaux"),
 * chacun un vrai App\Models\Document — demande explicite du client, pas
 * deux enregistrements séparés par année (un seul module "OST" composé de
 * deux volets, voir App\Models\Ost::$fillable).
 */
class OstController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('ost', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        // Filtres — EXACT MIROIR de ClassementMesriController::index() (demande
        // explicite du client, "ajoute d'autre filtres... pour faciliter les
        // recherches"), avec DEUX filtres "fichier" au lieu d'un seul (visite
        // médicale/visite des locaux — voir le docblock de la classe).
        $anneeFiltre = $request->integer('annee') ?: null;
        $visiteMedicaleFiltre = $request->string('visite_medicale')->toString();
        $visiteLocauxFiltre = $request->string('visite_locaux')->toString();
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'annee', 'desc');

        $lignes = Ost::query()
            ->with(['documentVisiteMedicale', 'documentVisiteLocaux'])
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeFiltre, fn ($q) => $q->where('annee', $anneeFiltre))
            ->when($visiteMedicaleFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id_visite_medicale'))
            ->when($visiteMedicaleFiltre === 'vide', fn ($q) => $q->whereNull('document_id_visite_medicale'))
            ->when($visiteLocauxFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id_visite_locaux'))
            ->when($visiteLocauxFiltre === 'vide', fn ($q) => $q->whereNull('document_id_visite_locaux'))
            ->when($recherche !== '', fn ($q) => $q->where('observation', 'like', "%{$recherche}%"));

        $this->appliquerTri($lignes, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $lignes = $lignes->paginate(10)->withQueryString();

        return view('gestion.ost.index', [
            'lignes' => $lignes,
            'corbeille' => $corbeille,
            'anneeFiltre' => $anneeFiltre,
            'visiteMedicaleFiltre' => $visiteMedicaleFiltre,
            'visiteLocauxFiltre' => $visiteLocauxFiltre,
            'recherche' => $recherche,
            'anneesDisponibles' => Ost::query()->distinct()->orderByDesc('annee')->pluck('annee'),
            'corbeillePeutEtreVidee' => $corbeille && Ost::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, string> */
    protected function colonnesTriables(): array
    {
        return [
            'annee' => 'annee',
            'visite_medicale' => 'document_id_visite_medicale',
            'visite_locaux' => 'document_id_visite_locaux',
            'observation' => 'observation',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('ost', 'create'), 403);

        return view('gestion.ost.form', ['ligne' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $ligne = Ost::create($donnees);

        return redirect()
            ->route('gestion.ost.show', $ligne)
            ->with('succes', 'OST créé. Vous pouvez maintenant y déposer les deux fichiers.');
    }

    public function show(Ost $ligne): View
    {
        $ligne->load(['documentVisiteMedicale', 'documentVisiteLocaux', 'creePar']);

        $parametres = Parametre::actuel();

        return view('gestion.ost.show', [
            'ligne' => $ligne,
            'tailleMaxMo' => $parametres->taille_max_document_mo,
        ]);
    }

    public function edit(Ost $ligne): View
    {
        abort_unless(ResourceAccess::can('ost', 'edit'), 403);

        return view('gestion.ost.form', ['ligne' => $ligne]);
    }

    public function update(Request $request, Ost $ligne): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'edit'), 403);

        $ligne->update($this->valider($request, $ligne));

        return redirect()
            ->route('gestion.ost.show', $ligne)
            ->with('succes', 'OST modifié.');
    }

    public function destroy(Ost $ligne): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'delete'), 403);

        $ligne->delete();
        $this->mettreDocumentsALaCorbeille($ligne);

        return redirect()->route('gestion.ost.index')->with('succes', 'OST mis à la corbeille.');
    }

    public function restore(int $ligne): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'delete'), 403);

        $trouve = Ost::onlyTrashed()->findOrFail($ligne);
        $trouve->restore();
        $this->restaurerDocuments($trouve);

        return back()->with('succes', 'OST restauré.');
    }

    /**
     * Cascade MISE À LA CORBEILLE — MÊME PRINCIPE qu'EtatFinancierController::
     * mettreDocumentALaCorbeille(), étendu aux DEUX fichiers de ce module
     * (voir le docblock de la classe).
     */
    protected function mettreDocumentsALaCorbeille(Ost $ligne): void
    {
        foreach ($this->documentsIds($ligne) as $documentId) {
            $document = Document::query()->find($documentId);
            if ($document && ! $document->trashed()) {
                $document->delete();
            }
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentsALaCorbeille() ci-dessus. */
    protected function restaurerDocuments(Ost $ligne): void
    {
        foreach ($this->documentsIds($ligne) as $documentId) {
            Document::onlyTrashed()->find($documentId)?->restore();
        }
    }

    /**
     * Les deux documents éventuellement déposés — voir le docblock de la
     * classe.
     *
     * @return array<int, int>
     */
    protected function documentsIds(Ost $ligne): array
    {
        return array_values(array_filter([
            $ligne->document_id_visite_medicale,
            $ligne->document_id_visite_locaux,
        ]));
    }

    public function forceDestroy(int $ligne): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'delete_definitif'), 403);

        $trouve = Ost::onlyTrashed()->findOrFail($ligne);

        foreach ($this->documentsIds($trouve) as $documentId) {
            Document::query()->find($documentId)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.ost.index', ['corbeille' => 1])->with('succes', 'OST supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'delete_definitif'), 403);

        $lignes = Ost::onlyTrashed()->get();

        foreach ($lignes as $ligne) {
            foreach ($this->documentsIds($ligne) as $documentId) {
                Document::query()->find($documentId)?->delete();
            }

            $ligne->forceDelete();
        }

        return redirect()
            ->route('gestion.ost.index', ['corbeille' => 1])
            ->with('succes', $lignes->count().' ligne(s) OST supprimée(s) définitivement.');
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles.
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $lignes = Ost::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($lignes as $ligne) {
            foreach ($this->documentsIds($ligne) as $documentId) {
                Document::query()->find($documentId)?->delete();
            }

            $ligne->forceDelete();
        }

        return ['supprimes' => $lignes->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'delete'), 403);

        $donnees = $request->validate([
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*' => ['integer'],
        ]);

        $lignes = Ost::query()->whereIn('id', $donnees['lignes'])->get();

        foreach ($lignes as $ligne) {
            $ligne->delete();
            $this->mettreDocumentsALaCorbeille($ligne);
        }

        return back()->with('succes', $lignes->count().' ligne(s) OST mise(s) à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'delete'), 403);

        $donnees = $request->validate([
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*' => ['integer'],
        ]);

        $lignes = Ost::onlyTrashed()->whereIn('id', $donnees['lignes'])->get();

        foreach ($lignes as $ligne) {
            $ligne->restore();
            $this->restaurerDocuments($ligne);
        }

        return back()->with('succes', $lignes->count().' ligne(s) OST restaurée(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*' => ['integer'],
        ]);

        $lignes = Ost::onlyTrashed()->whereIn('id', $donnees['lignes'])->get();

        foreach ($lignes as $ligne) {
            foreach ($this->documentsIds($ligne) as $documentId) {
                Document::query()->find($documentId)?->delete();
            }

            $ligne->forceDelete();
        }

        return back()->with('succes', $lignes->count().' ligne(s) OST supprimée(s) définitivement.');
    }

    /** Dépose (ou remplace) le fichier "Visite médicale" — voir le docblock de la classe. */
    public function uploaderFichierVisiteMedicale(Request $request, Ost $ligne): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($ligne->documentVisiteMedicale);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $ligne, 'Visite médicale');

        $ancienDocumentId = $ligne->document_id_visite_medicale;
        $ligne->update(['document_id_visite_medicale' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier "Visite médicale" déposé.');
    }

    public function supprimerFichierVisiteMedicale(Ost $ligne): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($ligne->documentVisiteMedicale);
        if ($reponse) {
            return $reponse;
        }

        if ($ligne->document_id_visite_medicale) {
            Document::query()->find($ligne->document_id_visite_medicale)?->delete();
            $ligne->update(['document_id_visite_medicale' => null]);
        }

        return back()->with('succes', 'Fichier "Visite médicale" retiré.');
    }

    /** Dépose (ou remplace) le fichier "Visite des locaux" — EXACT MIROIR d'uploaderFichierVisiteMedicale() ci-dessus. */
    public function uploaderFichierVisiteLocaux(Request $request, Ost $ligne): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($ligne->documentVisiteLocaux);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $ligne, 'Visite des locaux');

        $ancienDocumentId = $ligne->document_id_visite_locaux;
        $ligne->update(['document_id_visite_locaux' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier "Visite des locaux" déposé.');
    }

    public function supprimerFichierVisiteLocaux(Ost $ligne): RedirectResponse
    {
        abort_unless(ResourceAccess::can('ost', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($ligne->documentVisiteLocaux);
        if ($reponse) {
            return $reponse;
        }

        if ($ligne->document_id_visite_locaux) {
            Document::query()->find($ligne->document_id_visite_locaux)?->delete();
            $ligne->update(['document_id_visite_locaux' => null]);
        }

        return back()->with('succes', 'Fichier "Visite des locaux" retiré.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?Ost $ligne = null): array
    {
        return $request->validate([
            // max dynamique = année civile en cours — EXACT MIROIR du garde-fou
            // ajouté à EtatFinancierController::valider() (demande explicite
            // du client, incohérence signalée sur les champs date/année).
            // BUG CORRIGÉ ICI : l'unicité ignorait les lignes à la corbeille,
            // alors que la table n'a plus de contrainte unique brute en base
            // (voir le docblock de la migration create_ost_table) — sans ce
            // ->whereNull('deleted_at'), impossible de recréer un
            // enregistrement pour une année dont l'ancien est seulement à la
            // corbeille.
            'annee' => [
                'required', 'integer', 'min:2000', 'max:'.now()->year,
                Rule::unique('ost', 'annee')
                    ->where(fn ($q) => $q->whereNull('deleted_at'))
                    ->ignore($ligne?->id),
            ],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** Dépose le fichier envoyé (l'un des deux volets) et crée le App\Models\Document derrière. */
    protected function creerDocumentDepose(Request $request, Ost $ligne, string $libelleVolet): Document
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"OST\" est introuvable — contactez l'administrateur.");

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
            'description' => 'OST '.$ligne->annee.' — '.$libelleVolet,
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Type de document OST déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'OST')->first();
    }
}
