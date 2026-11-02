<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\AnneeAcademique;
use App\Models\BilanCoursSoir;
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
 * Gestion des Bilans des cours du soir — anciennement "Bilan des cours en
 * ligne" (voir le docblock de la migration
 * 2026_11_07_000002_renommer_et_restructurer_bilans_cours_soir.php pour le
 * contexte complet, demande explicite du client). Remplace
 * App\Http\Controllers\BilanCoursLigneController (devenu orphelin, plus
 * aucune route ne le référence, voir routes/web.php) — EXACT MIROIR
 * d'App\Http\Controllers\SortieEtudeController (sans lieu).
 */
class BilanCoursSoirController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        $anneeAcademiqueFiltre = $request->integer('annee_academique_id') ?: null;
        $fichierFiltre = $request->string('fichier')->toString();
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'date_bilan', 'desc');

        $bilans = BilanCoursSoir::query()
            ->with(['document', 'anneeAcademique'])
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeAcademiqueFiltre, fn ($q) => $q->where('annee_academique_id', $anneeAcademiqueFiltre))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', function ($q) use ($recherche) {
                $q->where(function ($q) use ($recherche) {
                    $q->where('libelle', 'like', "%{$recherche}%")
                        ->orWhere('observation', 'like', "%{$recherche}%");
                });
            });

        $this->appliquerTri($bilans, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $bilans = $bilans->paginate(10)->withQueryString();

        return view('gestion.bilan-cours-soir.index', [
            'bilans' => $bilans,
            'corbeille' => $corbeille,
            'anneeAcademiqueFiltre' => $anneeAcademiqueFiltre,
            'fichierFiltre' => $fichierFiltre,
            'recherche' => $recherche,
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
            'corbeillePeutEtreVidee' => $corbeille && BilanCoursSoir::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, string|\Closure> */
    protected function colonnesTriables(): array
    {
        return [
            'libelle' => 'libelle',
            'annee_academique' => function (Builder $query, string $direction) {
                $query->leftJoin('annees_academiques', 'annees_academiques.id', '=', 'bilans_cours_soir.annee_academique_id')
                    ->orderBy('annees_academiques.libelle', $direction)
                    ->select('bilans_cours_soir.*');
            },
            'date_bilan' => 'date_bilan',
            'fichier' => 'document_id',
            'observation' => 'observation',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'create'), 403);

        return view('gestion.bilan-cours-soir.form', [
            'bilan' => null,
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    /**
     * Fichier joint FACULTATIF dès la création — EXACT MIROIR de
     * CourrierArriveeController::store() (demande explicite du client,
     * "lors de la creation du courrier on puisse ajouter le fichier
     * directement", étendue au bilan des cours du soir). Validé AVANT
     * BilanCoursSoir::create() ci-dessous (voir validerFichier()) : jamais
     * de fiche orpheline créée puis bloquée sur un fichier invalide.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $fichierValide = $request->hasFile('fichier') ? $this->validerFichier($request) : null;

        $bilan = BilanCoursSoir::create($donnees);

        if ($fichierValide) {
            $document = $this->enregistrerDocument($fichierValide['fichier'], $bilan);
            $bilan->update(['document_id' => $document->id]);
        }

        return redirect()
            ->route('gestion.bilan-cours-soir.show', $bilan)
            ->with('succes', 'Bilan créé.');
    }

    public function show(BilanCoursSoir $bilan): View
    {
        $bilan->load(['document', 'anneeAcademique', 'creePar']);

        $parametres = Parametre::actuel();

        return view('gestion.bilan-cours-soir.show', [
            'bilan' => $bilan,
            'tailleMaxMo' => $parametres->taille_max_document_mo,
        ]);
    }

    public function edit(BilanCoursSoir $bilan): View
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'edit'), 403);

        return view('gestion.bilan-cours-soir.form', [
            'bilan' => $bilan,
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
        ]);
    }

    public function update(Request $request, BilanCoursSoir $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'edit'), 403);

        $bilan->update($this->valider($request, $bilan));

        return redirect()
            ->route('gestion.bilan-cours-soir.show', $bilan)
            ->with('succes', 'Bilan modifié.');
    }

    public function destroy(BilanCoursSoir $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'delete'), 403);

        $bilan->delete();
        $this->mettreDocumentALaCorbeille($bilan);

        return redirect()->route('gestion.bilan-cours-soir.index')->with('succes', 'Bilan mis à la corbeille.');
    }

    public function restore(int $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'delete'), 403);

        $trouve = BilanCoursSoir::onlyTrashed()->findOrFail($bilan);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Bilan restauré.');
    }

    /** Cascade MISE À LA CORBEILLE — EXACT MIROIR de SortieEtudeController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(BilanCoursSoir $bilan): void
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
    protected function restaurerDocument(BilanCoursSoir $bilan): void
    {
        if ($bilan->document_id) {
            Document::onlyTrashed()->find($bilan->document_id)?->restore();
        }
    }

    public function forceDestroy(int $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'delete_definitif'), 403);

        $trouve = BilanCoursSoir::onlyTrashed()->findOrFail($bilan);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.bilan-cours-soir.index', ['corbeille' => 1])->with('succes', 'Bilan supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'delete_definitif'), 403);

        $bilans = BilanCoursSoir::onlyTrashed()->get();

        foreach ($bilans as $bilan) {
            if ($bilan->document_id) {
                Document::query()->find($bilan->document_id)?->delete();
            }

            $bilan->forceDelete();
        }

        return redirect()
            ->route('gestion.bilan-cours-soir.index', ['corbeille' => 1])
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
        $bilans = BilanCoursSoir::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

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
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'delete'), 403);

        $donnees = $request->validate([
            'bilans' => ['required', 'array', 'min:1'],
            'bilans.*' => ['integer'],
        ]);

        $bilans = BilanCoursSoir::query()->whereIn('id', $donnees['bilans'])->get();

        foreach ($bilans as $bilan) {
            $bilan->delete();
            $this->mettreDocumentALaCorbeille($bilan);
        }

        return back()->with('succes', $bilans->count().' bilan(s) mis à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'delete'), 403);

        $donnees = $request->validate([
            'bilans' => ['required', 'array', 'min:1'],
            'bilans.*' => ['integer'],
        ]);

        $bilans = BilanCoursSoir::onlyTrashed()->whereIn('id', $donnees['bilans'])->get();

        foreach ($bilans as $bilan) {
            $bilan->restore();
            $this->restaurerDocument($bilan);
        }

        return back()->with('succes', $bilans->count().' bilan(s) restauré(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'bilans' => ['required', 'array', 'min:1'],
            'bilans.*' => ['integer'],
        ]);

        $bilans = BilanCoursSoir::onlyTrashed()->whereIn('id', $donnees['bilans'])->get();

        foreach ($bilans as $bilan) {
            if ($bilan->document_id) {
                Document::query()->find($bilan->document_id)?->delete();
            }

            $bilan->forceDelete();
        }

        return back()->with('succes', $bilans->count().' bilan(s) supprimé(s) définitivement.');
    }

    /** Dépose (ou remplace) LE fichier du bilan — case fixe unique, voir le docblock de la classe. */
    public function uploaderFichier(Request $request, BilanCoursSoir $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'edit'), 403);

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

    public function supprimerFichier(BilanCoursSoir $bilan): RedirectResponse
    {
        abort_unless(ResourceAccess::can('bilans_cours_soir', 'delete'), 403);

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
    protected function valider(Request $request, ?BilanCoursSoir $bilan = null): array
    {
        return $request->validate([
            'libelle' => ['required', 'string', 'max:150'],
            'annee_academique_id' => ['required', 'integer', Rule::exists('annees_academiques', 'id')],
            'date_bilan' => ['required', 'date'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /**
     * Valide le fichier envoyé — EXACT MIROIR de
     * CourrierArriveeController::validerFichier(), extrait de l'ancien
     * creerDocumentDepose() pour être appelable SANS avoir encore de
     * App\Models\BilanCoursSoir en base (voir store() ci-dessus).
     *
     * @return array{fichier: \Illuminate\Http\UploadedFile}
     */
    protected function validerFichier(Request $request): array
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"BILAN_COURS_SOIR\" est introuvable — contactez l'administrateur.");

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
    protected function enregistrerDocument(\Illuminate\Http\UploadedFile $fichierUploade, BilanCoursSoir $bilan): Document
    {
        $type = $this->typeDocument();
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => $bilan->libelle ?: 'Bilan des cours du soir',
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Dépose (ou remplace) le fichier joint depuis la fiche — EXACT MIROIR de SortieEtudeController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, BilanCoursSoir $bilan): Document
    {
        $donnees = $this->validerFichier($request);

        return $this->enregistrerDocument($donnees['fichier'], $bilan);
    }

    /** Type de document BILAN_COURS_SOIR déjà existant (voir TypeDocumentSeeder). */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'BILAN_COURS_SOIR')->first();
    }
}
