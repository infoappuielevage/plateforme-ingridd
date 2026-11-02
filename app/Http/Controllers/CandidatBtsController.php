<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\AnneeAcademique;
use App\Models\CandidatBts;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\TypeDocument;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Gestion des Candidats BTS — type trouvé sans écran dédié lors de l'audit
 * du menu "Tous les documents" (demande explicite du client, "creons en
 * comme comme pour les autres"), puis restructuré une fois confirmé par le
 * client ("les candidat du BTS sont par anné academique et un fichier a
 * importer") : `annee_academique_id` (relation vers App\Models\AnneeAcademique)
 * remplace l'ancienne année civile — voir le docblock de la migration
 * 2026_11_07_000004_restructurer_candidats_bts.php. Structure sinon
 * inchangée : un enregistrement par année académique (contrainte UNIQUE
 * conservée), un fichier déposé (un vrai App\Models\Document) + une
 * observation, UN SEUL fichier par enregistrement (`document_id`
 * directement sur App\Models\CandidatBts, pas de table de "cases" séparée).
 */
class CandidatBtsController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        $anneeAcademiqueFiltre = $request->integer('annee_academique_id') ?: null;
        $fichierFiltre = $request->string('fichier')->toString();
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'annee_academique', 'desc');

        $candidats = CandidatBts::query()
            ->with(['document', 'anneeAcademique'])
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeAcademiqueFiltre, fn ($q) => $q->where('annee_academique_id', $anneeAcademiqueFiltre))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', fn ($q) => $q->where('observation', 'like', "%{$recherche}%"));

        $this->appliquerTri($candidats, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $candidats = $candidats->paginate(10)->withQueryString();

        return view('gestion.candidats-bts.index', [
            'candidats' => $candidats,
            'corbeille' => $corbeille,
            'anneeAcademiqueFiltre' => $anneeAcademiqueFiltre,
            'fichierFiltre' => $fichierFiltre,
            'recherche' => $recherche,
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
            'corbeillePeutEtreVidee' => $corbeille && CandidatBts::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, string|\Closure> */
    protected function colonnesTriables(): array
    {
        return [
            'annee_academique' => function (Builder $query, string $direction) {
                $query->leftJoin('annees_academiques', 'annees_academiques.id', '=', 'candidats_bts.annee_academique_id')
                    ->orderBy('annees_academiques.libelle', $direction)
                    ->select('candidats_bts.*');
            },
            'fichier' => 'document_id',
            'observation' => 'observation',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'create'), 403);

        return view('gestion.candidats-bts.form', [
            'candidat' => null,
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    /**
     * Fichier joint FACULTATIF dès la création — EXACT MIROIR de
     * CourrierArriveeController::store() (demande explicite du client,
     * "lors de la creation du courrier on puisse ajouter le fichier
     * directement", étendue à la liste des candidats BTS). Validé AVANT
     * CandidatBts::create() ci-dessous (voir validerFichier()) : jamais de
     * fiche orpheline créée puis bloquée sur un fichier invalide.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $fichierValide = $request->hasFile('fichier') ? $this->validerFichier($request) : null;

        $candidat = CandidatBts::create($donnees);

        if ($fichierValide) {
            $document = $this->enregistrerDocument($fichierValide['fichier'], $candidat);
            $candidat->update(['document_id' => $document->id]);
        }

        return redirect()
            ->route('gestion.candidats-bts.show', $candidat)
            ->with('succes', 'Liste créée.');
    }

    public function show(CandidatBts $candidat): View
    {
        $candidat->load(['document', 'anneeAcademique', 'creePar']);

        $parametres = Parametre::actuel();

        return view('gestion.candidats-bts.show', [
            'candidat' => $candidat,
            'tailleMaxMo' => $parametres->taille_max_document_mo,
        ]);
    }

    public function edit(CandidatBts $candidat): View
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'edit'), 403);

        return view('gestion.candidats-bts.form', [
            'candidat' => $candidat,
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
        ]);
    }

    public function update(Request $request, CandidatBts $candidat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'edit'), 403);

        $candidat->update($this->valider($request, $candidat));

        return redirect()
            ->route('gestion.candidats-bts.show', $candidat)
            ->with('succes', 'Liste modifiée.');
    }

    public function destroy(CandidatBts $candidat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'delete'), 403);

        $candidat->delete();
        $this->mettreDocumentALaCorbeille($candidat);

        return redirect()->route('gestion.candidats-bts.index')->with('succes', 'Liste mise à la corbeille.');
    }

    public function restore(int $candidat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'delete'), 403);

        $trouve = CandidatBts::onlyTrashed()->findOrFail($candidat);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Liste restaurée.');
    }

    /** Cascade MISE À LA CORBEILLE — EXACT MIROIR de SortieEtudeController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(CandidatBts $candidat): void
    {
        if (! $candidat->document_id) {
            return;
        }

        $document = Document::query()->find($candidat->document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentALaCorbeille() ci-dessus. */
    protected function restaurerDocument(CandidatBts $candidat): void
    {
        if ($candidat->document_id) {
            Document::onlyTrashed()->find($candidat->document_id)?->restore();
        }
    }

    public function forceDestroy(int $candidat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'delete_definitif'), 403);

        $trouve = CandidatBts::onlyTrashed()->findOrFail($candidat);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.candidats-bts.index', ['corbeille' => 1])->with('succes', 'Liste supprimée définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'delete_definitif'), 403);

        $candidats = CandidatBts::onlyTrashed()->get();

        foreach ($candidats as $candidat) {
            if ($candidat->document_id) {
                Document::query()->find($candidat->document_id)?->delete();
            }

            $candidat->forceDelete();
        }

        return redirect()
            ->route('gestion.candidats-bts.index', ['corbeille' => 1])
            ->with('succes', $candidats->count().' liste(s) supprimée(s) définitivement.');
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles — EXACT MIROIR de SortieEtudeController::purgerAnciennes().
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $candidats = CandidatBts::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($candidats as $candidat) {
            if ($candidat->document_id) {
                Document::query()->find($candidat->document_id)?->delete();
            }

            $candidat->forceDelete();
        }

        return ['supprimes' => $candidats->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'delete'), 403);

        $donnees = $request->validate([
            'candidats' => ['required', 'array', 'min:1'],
            'candidats.*' => ['integer'],
        ]);

        $candidats = CandidatBts::query()->whereIn('id', $donnees['candidats'])->get();

        foreach ($candidats as $candidat) {
            $candidat->delete();
            $this->mettreDocumentALaCorbeille($candidat);
        }

        return back()->with('succes', $candidats->count().' liste(s) mise(s) à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'delete'), 403);

        $donnees = $request->validate([
            'candidats' => ['required', 'array', 'min:1'],
            'candidats.*' => ['integer'],
        ]);

        $candidats = CandidatBts::onlyTrashed()->whereIn('id', $donnees['candidats'])->get();

        foreach ($candidats as $candidat) {
            $candidat->restore();
            $this->restaurerDocument($candidat);
        }

        return back()->with('succes', $candidats->count().' liste(s) restaurée(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'candidats' => ['required', 'array', 'min:1'],
            'candidats.*' => ['integer'],
        ]);

        $candidats = CandidatBts::onlyTrashed()->whereIn('id', $donnees['candidats'])->get();

        foreach ($candidats as $candidat) {
            if ($candidat->document_id) {
                Document::query()->find($candidat->document_id)?->delete();
            }

            $candidat->forceDelete();
        }

        return back()->with('succes', $candidats->count().' liste(s) supprimée(s) définitivement.');
    }

    /** Dépose (ou remplace) LE fichier de la liste — case fixe unique, voir le docblock de la classe. */
    public function uploaderFichier(Request $request, CandidatBts $candidat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($candidat->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $candidat);

        $ancienDocumentId = $candidat->document_id;
        $candidat->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(CandidatBts $candidat): RedirectResponse
    {
        abort_unless(ResourceAccess::can('candidats_bts', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($candidat->document);
        if ($reponse) {
            return $reponse;
        }

        if ($candidat->document_id) {
            Document::query()->find($candidat->document_id)?->delete();
            $candidat->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?CandidatBts $candidat = null): array
    {
        return $request->validate([
            'annee_academique_id' => [
                'required', 'integer', Rule::exists('annees_academiques', 'id'),
                Rule::unique('candidats_bts', 'annee_academique_id')->ignore($candidat?->id),
            ],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /**
     * Valide le fichier envoyé — EXACT MIROIR de
     * CourrierArriveeController::validerFichier(), extrait de l'ancien
     * creerDocumentDepose() pour être appelable SANS avoir encore de
     * App\Models\CandidatBts en base (voir store() ci-dessus).
     *
     * @return array{fichier: \Illuminate\Http\UploadedFile}
     */
    protected function validerFichier(Request $request): array
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"CANDIDAT_BTS\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;
        $mimesAutorises = TypesFichiers::mimesPour($parametres->types_fichiers_autorises);

        return $request->validate([
            'fichier' => [
                'required',
                'file',
                'max:'.$tailleMaxKo,
                Rule::when(! empty($mimesAutorises), ['mimetypes:'.implode(',', $mimesAutorises)]),
            ],
        ]);
    }

    /** Crée le App\Models\Document à partir d'un fichier déjà validé — EXACT MIROIR de CourrierArriveeController::enregistrerDocument(). */
    protected function enregistrerDocument(\Illuminate\Http\UploadedFile $fichierUploade, CandidatBts $candidat): Document
    {
        $type = $this->typeDocument();
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => 'Candidats BTS '.($candidat->anneeAcademique?->libelle ?? ''),
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Dépose (ou remplace) le fichier joint depuis la fiche — EXACT MIROIR de SortieEtudeController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, CandidatBts $candidat): Document
    {
        $donnees = $this->validerFichier($request);

        return $this->enregistrerDocument($donnees['fichier'], $candidat);
    }

    /** Type de document CANDIDAT_BTS déjà existant (voir TypeDocumentSeeder). */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'CANDIDAT_BTS')->first();
    }
}
