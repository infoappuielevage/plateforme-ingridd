<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\ReleveBancaire;
use App\Models\TypeDocument;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Finances > Relevés bancaires — demande explicite du client (07/12/2026) :
 * "GESTION DES RELEVES BANCAIRE (par année, on peut avoir plusieurs releve
 * bancaire)". Année CIVILE (choix du client), chaque relevé = période
 * (mois) + fichier + observation. Voir le docblock de la migration
 * 2026_12_07_000001_create_releves_bancaires_et_impots_documents_tables.php.
 *
 * Structure reprise d'App\Http\Controllers\SortieEtudeController (fichier
 * déposé dès la création, corbeille, actions groupées, verrouillage), à
 * ceci près que le fichier est OBLIGATOIRE à la création : un relevé
 * bancaire sans fichier n'a pas de sens.
 */
class ReleveBancaireController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    protected const RESSOURCE = 'releves_bancaires';

    public function __construct()
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        $anneeFiltre = $request->integer('annee') ?: null;
        $moisFiltre = $request->integer('mois') ?: null;
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'periode', 'desc');

        $releves = ReleveBancaire::query()
            ->with('document')
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeFiltre, fn ($q) => $q->where('annee', $anneeFiltre))
            ->when($moisFiltre, fn ($q) => $q->where('mois', $moisFiltre))
            ->when($recherche !== '', function ($q) use ($recherche) {
                $q->where(function ($q) use ($recherche) {
                    $q->where('observation', 'like', "%{$recherche}%")
                        ->orWhereHas('document', fn ($q) => $q->where('nom_original', 'like', "%{$recherche}%"));
                });
            });

        $this->appliquerTri($releves, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        return view('gestion.releves-bancaires.index', [
            'releves' => $releves->paginate(\App\Support\ParPage::valeur(15))->withQueryString(),
            'corbeille' => $corbeille,
            'anneeFiltre' => $anneeFiltre,
            'moisFiltre' => $moisFiltre,
            'recherche' => $recherche,
            'annees' => $this->anneesDisponibles(),
            'corbeillePeutEtreVidee' => $corbeille && ReleveBancaire::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    protected function colonnesTriables(): array
    {
        return [
            'periode' => function ($query, string $direction) {
                $query->orderBy('annee', $direction)->orderBy('mois', $direction)->orderBy('id', $direction);
            },
            'fichier' => 'document_id',
            'observation' => 'observation',
        ];
    }

    /** @return array<int, int> années présentes en base + l'année en cours, de la plus récente à la plus ancienne */
    protected function anneesDisponibles(): array
    {
        return ReleveBancaire::withTrashed()->distinct()->pluck('annee')
            ->push((int) now()->year)
            ->unique()->sortDesc()->values()->all();
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'create'), 403);

        return view('gestion.releves-bancaires.form', [
            'releve' => null,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'create'), 403);

        // Champs ET fichier validés ensemble : toutes les erreurs du
        // formulaire s'affichent en une fois.
        $donnees = $this->valider($request, $this->reglesFichier());
        $fichier = $donnees['fichier'];
        unset($donnees['fichier']);
        $donnees['created_by'] = Auth::id();

        $releve = ReleveBancaire::create($donnees);
        $releve->update(['document_id' => $this->enregistrerDocument($fichier, $releve)->id]);

        return redirect()
            ->route('gestion.releves-bancaires.index', ['annee' => $releve->annee])
            ->with('succes', 'Relevé bancaire ajouté ('.$releve->periodeLibelle().').');
    }

    public function show(ReleveBancaire $releve): View
    {
        $releve->load(['document', 'creePar']);

        return view('gestion.releves-bancaires.show', [
            'releve' => $releve,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function edit(ReleveBancaire $releve): View
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'edit'), 403);

        return view('gestion.releves-bancaires.form', [
            'releve' => $releve,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function update(Request $request, ReleveBancaire $releve): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'edit'), 403);

        $releve->update($this->valider($request));

        return redirect()
            ->route('gestion.releves-bancaires.show', $releve)
            ->with('succes', 'Relevé bancaire modifié.');
    }

    public function destroy(ReleveBancaire $releve): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete'), 403);

        $releve->delete();
        $this->mettreDocumentALaCorbeille($releve);

        return redirect()->route('gestion.releves-bancaires.index')->with('succes', 'Relevé bancaire mis à la corbeille.');
    }

    public function restore(int $releve): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete'), 403);

        $trouve = ReleveBancaire::onlyTrashed()->findOrFail($releve);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Relevé bancaire restauré.');
    }

    public function forceDestroy(int $releve): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete_definitif'), 403);

        $this->supprimerDefinitivement(ReleveBancaire::onlyTrashed()->findOrFail($releve));

        return redirect()->route('gestion.releves-bancaires.index', ['corbeille' => 1])->with('succes', 'Relevé bancaire supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete_definitif'), 403);

        $releves = ReleveBancaire::onlyTrashed()->get();
        $releves->each(fn (ReleveBancaire $releve) => $this->supprimerDefinitivement($releve));

        return redirect()
            ->route('gestion.releves-bancaires.index', ['corbeille' => 1])
            ->with('succes', $releves->count().' relevé(s) bancaire(s) supprimé(s) définitivement.');
    }

    /** Purge automatique (voir App\Console\Commands\PurgerCorbeilles). */
    public function purgerAnciennes(int $jours): array
    {
        $releves = ReleveBancaire::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();
        $releves->each(fn (ReleveBancaire $releve) => $this->supprimerDefinitivement($releve));

        return ['supprimes' => $releves->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete'), 403);

        $releves = ReleveBancaire::query()->whereIn('id', $this->idsSelection($request))->get();

        foreach ($releves as $releve) {
            $releve->delete();
            $this->mettreDocumentALaCorbeille($releve);
        }

        return back()->with('succes', $releves->count().' relevé(s) bancaire(s) mis à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete'), 403);

        $releves = ReleveBancaire::onlyTrashed()->whereIn('id', $this->idsSelection($request))->get();

        foreach ($releves as $releve) {
            $releve->restore();
            $this->restaurerDocument($releve);
        }

        return back()->with('succes', $releves->count().' relevé(s) bancaire(s) restauré(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete_definitif'), 403);

        $releves = ReleveBancaire::onlyTrashed()->whereIn('id', $this->idsSelection($request))->get();
        $releves->each(fn (ReleveBancaire $releve) => $this->supprimerDefinitivement($releve));

        return back()->with('succes', $releves->count().' relevé(s) bancaire(s) supprimé(s) définitivement.');
    }

    public function uploaderFichier(Request $request, ReleveBancaire $releve): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($releve->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->enregistrerDocument($this->validerFichier($request)['fichier'], $releve);
        $ancienDocumentId = $releve->document_id;
        $releve->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(ReleveBancaire $releve): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($releve->document);
        if ($reponse) {
            return $reponse;
        }

        if ($releve->document_id) {
            Document::query()->find($releve->document_id)?->delete();
            $releve->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    protected function valider(Request $request, array $reglesEnPlus = []): array
    {
        return $request->validate($reglesEnPlus + [
            'annee' => ['required', 'integer', 'min:2000', 'max:'.(now()->year + 1)],
            'mois' => ['nullable', 'integer', Rule::in(array_keys(ReleveBancaire::MOIS))],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    protected function validerFichier(Request $request): array
    {
        return $request->validate($this->reglesFichier());
    }

    /** @return array<string, array<int, mixed>> */
    protected function reglesFichier(): array
    {
        abort_if(! $this->typeDocument(), 500, 'Le type de document "RELEVE_BANCAIRE" est introuvable — lancez les migrations (Administration > Mises à jour).');

        $parametres = Parametre::actuel();

        return [
            'fichier' => [
                'required',
                'file',
                'max:'.($parametres->taille_max_document_mo * 1024),
                TypesFichiers::regle($parametres->types_fichiers_autorises),
            ],
        ];
    }

    protected function enregistrerDocument(UploadedFile $fichier, ReleveBancaire $releve): Document
    {
        return Document::create([
            'description' => 'Relevé bancaire — '.$releve->periodeLibelle(),
            'type_document_id' => $this->typeDocument()->id,
            'chemin' => $fichier->store('uploads', 'documents'),
            'nom_original' => $fichier->getClientOriginalName(),
            'extension' => pathinfo($fichier->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichier->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    protected function mettreDocumentALaCorbeille(ReleveBancaire $releve): void
    {
        $document = $releve->document_id ? Document::query()->find($releve->document_id) : null;

        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    protected function restaurerDocument(ReleveBancaire $releve): void
    {
        if ($releve->document_id) {
            Document::onlyTrashed()->find($releve->document_id)?->restore();
        }
    }

    protected function supprimerDefinitivement(ReleveBancaire $releve): void
    {
        if ($releve->document_id) {
            Document::query()->find($releve->document_id)?->delete();
        }

        $releve->forceDelete();
    }

    /** @return array<int, int> */
    protected function idsSelection(Request $request): array
    {
        return $request->validate([
            'releves' => ['required', 'array', 'min:1'],
            'releves.*' => ['integer'],
        ])['releves'];
    }

    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'RELEVE_BANCAIRE')->first();
    }
}
