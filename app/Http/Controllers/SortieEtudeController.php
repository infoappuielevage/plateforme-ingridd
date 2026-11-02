<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\SortieEtude;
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
 * Gestion des Sorties d'étude — demande explicite du client ("ajoute un menu
 * pour les sorties d'étude"), promu depuis l'ancien fonctionnement "épinglé
 * Secrétariat" vers un véritable écran dédié, PUIS restructuré une fois
 * testé (voir le docblock de la migration
 * 2026_11_07_000001_restructurer_sorties_etude.php pour le détail complet) :
 * chaque sortie a désormais un libellé propre, une année académique (plutôt
 * qu'une année civile), une date et un lieu, en plus du fichier et de
 * l'observation — plusieurs sorties peuvent donc partager la même année
 * académique, contrairement à l'ancienne structure "un par an".
 */
class SortieEtudeController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        $anneeAcademiqueFiltre = $request->integer('annee_academique_id') ?: null;
        $fichierFiltre = $request->string('fichier')->toString();
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'date_sortie', 'desc');

        $sorties = SortieEtude::query()
            ->with(['document', 'anneeAcademique'])
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeAcademiqueFiltre, fn ($q) => $q->where('annee_academique_id', $anneeAcademiqueFiltre))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', function ($q) use ($recherche) {
                $q->where(function ($q) use ($recherche) {
                    $q->where('libelle', 'like', "%{$recherche}%")
                        ->orWhere('lieu_sortie', 'like', "%{$recherche}%")
                        ->orWhere('observation', 'like', "%{$recherche}%");
                });
            });

        $this->appliquerTri($sorties, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $sorties = $sorties->paginate(10)->withQueryString();

        return view('gestion.sortie-etude.index', [
            'sorties' => $sorties,
            'corbeille' => $corbeille,
            'anneeAcademiqueFiltre' => $anneeAcademiqueFiltre,
            'fichierFiltre' => $fichierFiltre,
            'recherche' => $recherche,
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
            'corbeillePeutEtreVidee' => $corbeille && SortieEtude::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /**
     * @return array<string, string|\Closure>
     */
    protected function colonnesTriables(): array
    {
        return [
            'libelle' => 'libelle',
            // Sous-requête corrélée (sort sur le libellé de la relation, pas
            // sur l'id) — même principe qu'App\Http\Controllers\
            // AutreDocumentController::colonnesTriables() pour 'filiere'.
            'annee_academique' => function (Builder $query, string $direction) {
                $query->leftJoin('annees_academiques', 'annees_academiques.id', '=', 'sorties_etude.annee_academique_id')
                    ->orderBy('annees_academiques.libelle', $direction)
                    ->select('sorties_etude.*');
            },
            'date_sortie' => 'date_sortie',
            'lieu_sortie' => 'lieu_sortie',
            'fichier' => 'document_id',
            'observation' => 'observation',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'create'), 403);

        return view('gestion.sortie-etude.form', [
            'sortie' => null,
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    /**
     * Fichier joint FACULTATIF dès la création — EXACT MIROIR de
     * CourrierArriveeController::store() (demande explicite du client,
     * "lors de la creation du courrier on puisse ajouter le fichier
     * directement", étendue aux sorties d'étude). Validé AVANT
     * SortieEtude::create() ci-dessous (voir validerFichier()) : jamais de
     * fiche orpheline créée puis bloquée sur un fichier invalide.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $fichierValide = $request->hasFile('fichier') ? $this->validerFichier($request) : null;

        $sortie = SortieEtude::create($donnees);

        if ($fichierValide) {
            $document = $this->enregistrerDocument($fichierValide['fichier'], $sortie);
            $sortie->update(['document_id' => $document->id]);
        }

        return redirect()
            ->route('gestion.sortie-etude.show', $sortie)
            ->with('succes', "Sortie d'étude créée.");
    }

    public function show(SortieEtude $sortie): View
    {
        $sortie->load(['document', 'anneeAcademique', 'creePar']);

        $parametres = Parametre::actuel();

        return view('gestion.sortie-etude.show', [
            'sortie' => $sortie,
            'tailleMaxMo' => $parametres->taille_max_document_mo,
        ]);
    }

    public function edit(SortieEtude $sortie): View
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'edit'), 403);

        return view('gestion.sortie-etude.form', [
            'sortie' => $sortie,
            'anneesAcademiques' => AnneeAcademique::query()->orderByDesc('libelle')->get(),
        ]);
    }

    public function update(Request $request, SortieEtude $sortie): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'edit'), 403);

        $sortie->update($this->valider($request, $sortie));

        return redirect()
            ->route('gestion.sortie-etude.show', $sortie)
            ->with('succes', "Sortie d'étude modifiée.");
    }

    public function destroy(SortieEtude $sortie): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'delete'), 403);

        $sortie->delete();
        $this->mettreDocumentALaCorbeille($sortie);

        return redirect()->route('gestion.sortie-etude.index')->with('succes', "Sortie d'étude mise à la corbeille.");
    }

    public function restore(int $sortie): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'delete'), 403);

        $trouve = SortieEtude::onlyTrashed()->findOrFail($sortie);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', "Sortie d'étude restaurée.");
    }

    /** Cascade MISE À LA CORBEILLE — EXACT MIROIR de ClassementMesriController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(SortieEtude $sortie): void
    {
        if (! $sortie->document_id) {
            return;
        }

        $document = Document::query()->find($sortie->document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentALaCorbeille() ci-dessus. */
    protected function restaurerDocument(SortieEtude $sortie): void
    {
        if ($sortie->document_id) {
            Document::onlyTrashed()->find($sortie->document_id)?->restore();
        }
    }

    public function forceDestroy(int $sortie): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'delete_definitif'), 403);

        $trouve = SortieEtude::onlyTrashed()->findOrFail($sortie);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.sortie-etude.index', ['corbeille' => 1])->with('succes', "Sortie d'étude supprimée définitivement.");
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'delete_definitif'), 403);

        $sorties = SortieEtude::onlyTrashed()->get();

        foreach ($sorties as $sortie) {
            if ($sortie->document_id) {
                Document::query()->find($sortie->document_id)?->delete();
            }

            $sortie->forceDelete();
        }

        return redirect()
            ->route('gestion.sortie-etude.index', ['corbeille' => 1])
            ->with('succes', $sorties->count()." sortie(s) d'étude supprimée(s) définitivement.");
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles — EXACT MIROIR de ClassementMesriController::purgerAnciennes().
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $sorties = SortieEtude::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($sorties as $sortie) {
            if ($sortie->document_id) {
                Document::query()->find($sortie->document_id)?->delete();
            }

            $sortie->forceDelete();
        }

        return ['supprimes' => $sorties->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'delete'), 403);

        $donnees = $request->validate([
            'sorties' => ['required', 'array', 'min:1'],
            'sorties.*' => ['integer'],
        ]);

        $sorties = SortieEtude::query()->whereIn('id', $donnees['sorties'])->get();

        foreach ($sorties as $sortie) {
            $sortie->delete();
            $this->mettreDocumentALaCorbeille($sortie);
        }

        return back()->with('succes', $sorties->count()." sortie(s) d'étude mise(s) à la corbeille.");
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'delete'), 403);

        $donnees = $request->validate([
            'sorties' => ['required', 'array', 'min:1'],
            'sorties.*' => ['integer'],
        ]);

        $sorties = SortieEtude::onlyTrashed()->whereIn('id', $donnees['sorties'])->get();

        foreach ($sorties as $sortie) {
            $sortie->restore();
            $this->restaurerDocument($sortie);
        }

        return back()->with('succes', $sorties->count()." sortie(s) d'étude restaurée(s).");
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'sorties' => ['required', 'array', 'min:1'],
            'sorties.*' => ['integer'],
        ]);

        $sorties = SortieEtude::onlyTrashed()->whereIn('id', $donnees['sorties'])->get();

        foreach ($sorties as $sortie) {
            if ($sortie->document_id) {
                Document::query()->find($sortie->document_id)?->delete();
            }

            $sortie->forceDelete();
        }

        return back()->with('succes', $sorties->count()." sortie(s) d'étude supprimée(s) définitivement.");
    }

    /** Dépose (ou remplace) LE fichier de la sortie — case fixe unique, voir le docblock de la classe. */
    public function uploaderFichier(Request $request, SortieEtude $sortie): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($sortie->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $sortie);

        $ancienDocumentId = $sortie->document_id;
        $sortie->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(SortieEtude $sortie): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sorties_etude', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($sortie->document);
        if ($reponse) {
            return $reponse;
        }

        if ($sortie->document_id) {
            Document::query()->find($sortie->document_id)?->delete();
            $sortie->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?SortieEtude $sortie = null): array
    {
        return $request->validate([
            'libelle' => ['required', 'string', 'max:150'],
            'annee_academique_id' => ['required', 'integer', Rule::exists('annees_academiques', 'id')],
            'date_sortie' => ['required', 'date'],
            'lieu_sortie' => ['required', 'string', 'max:150'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /**
     * Valide le fichier envoyé — EXACT MIROIR de
     * CourrierArriveeController::validerFichier(), extrait de l'ancien
     * creerDocumentDepose() pour être appelable SANS avoir encore de
     * App\Models\SortieEtude en base (voir store() ci-dessus).
     *
     * @return array{fichier: \Illuminate\Http\UploadedFile}
     */
    protected function validerFichier(Request $request): array
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"SORTIE_ETUDE\" est introuvable — contactez l'administrateur.");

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
    protected function enregistrerDocument(\Illuminate\Http\UploadedFile $fichierUploade, SortieEtude $sortie): Document
    {
        $type = $this->typeDocument();
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => $sortie->libelle ?: "Sortie d'étude",
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Dépose (ou remplace) le fichier joint depuis la fiche — EXACT MIROIR de ClassementMesriController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, SortieEtude $sortie): Document
    {
        $donnees = $this->validerFichier($request);

        return $this->enregistrerDocument($donnees['fichier'], $sortie);
    }

    /** Type de document SORTIE_ETUDE déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'SORTIE_ETUDE')->first();
    }
}
