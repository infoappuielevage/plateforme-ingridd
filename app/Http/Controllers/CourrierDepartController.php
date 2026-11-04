<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\CourrierDepart;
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
 * Gestion des courriers — volet "Départ", EXACT MIROIR
 * d'App\Http\Controllers\CourrierArriveeController (voir son docblock,
 * notamment pour le fichier joint optionnel `document_id`), demande
 * explicite du client ("la gestion des courrier de depart (par anné, Numero
 * d'ordre, date de depart, destinataire, Objet, observation)").
 */
class CourrierDepartController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        $anneeFiltre = $request->integer('annee') ?: null;
        // Filtres supplémentaires — demande explicite du client ("ajoute
        // d'autre filtres... pour faciliter les recherches"), EXACT MIROIR
        // de CourrierArriveeController::index() : recherche libre (n°
        // d'ordre, destinataire, objet, observation), plage de dates sur la
        // date de départ, et état du fichier joint (déposé/vide).
        $recherche = trim((string) $request->string('recherche'));
        $dateDepartDebut = $request->date('date_depart_debut');
        $dateDepartFin = $request->date('date_depart_fin');
        $fichierFiltre = $request->string('fichier')->toString();

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'date_depart', 'desc');

        $courriers = CourrierDepart::query()
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeFiltre, fn ($q) => $q->where('annee', $anneeFiltre))
            ->when($dateDepartDebut, fn ($q) => $q->whereDate('date_depart', '>=', $dateDepartDebut))
            ->when($dateDepartFin, fn ($q) => $q->whereDate('date_depart', '<=', $dateDepartFin))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', function ($q) use ($recherche) {
                $q->where(function ($sousRequete) use ($recherche) {
                    $sousRequete->where('numero_ordre', 'like', "%{$recherche}%")
                        ->orWhere('destinataire', 'like', "%{$recherche}%")
                        ->orWhere('objet', 'like', "%{$recherche}%")
                        ->orWhere('observation', 'like', "%{$recherche}%");
                });
            });

        $this->appliquerTri($courriers, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $courriers = $courriers->paginate(15)->withQueryString();

        return view('gestion.courriers-depart.index', [
            'courriers' => $courriers,
            'corbeille' => $corbeille,
            'anneeFiltre' => $anneeFiltre,
            'recherche' => $recherche,
            'dateDepartDebut' => $dateDepartDebut?->toDateString(),
            'dateDepartFin' => $dateDepartFin?->toDateString(),
            'fichierFiltre' => $fichierFiltre,
            'anneesDisponibles' => CourrierDepart::query()->distinct()->orderByDesc('annee')->pluck('annee'),
            'corbeillePeutEtreVidee' => $corbeille && CourrierDepart::onlyTrashed()->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, string> */
    protected function colonnesTriables(): array
    {
        return [
            'annee' => 'annee',
            'numero_ordre' => 'numero_ordre',
            'date_depart' => 'date_depart',
            'destinataire' => 'destinataire',
            'fichier' => 'document_id',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'create'), 403);

        return view('gestion.courriers-depart.form', [
            'courrier' => null,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    /**
     * Fichier joint FACULTATIF dès la création — EXACT MIROIR de
     * CourrierArriveeController::store() (demande explicite du client,
     * "lors de la creation du courrier on puisse ajouter le fichier
     * directement", étendue à ce volet "Départ"). Validé AVANT
     * CourrierDepart::create() ci-dessous (voir validerFichier()) : jamais
     * de fiche orpheline créée puis bloquée sur un fichier invalide.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $fichierValide = $request->hasFile('fichier') ? $this->validerFichier($request) : null;

        $courrier = CourrierDepart::create($donnees);

        if ($fichierValide) {
            $document = $this->enregistrerDocument($fichierValide['fichier'], $courrier);
            $courrier->update(['document_id' => $document->id]);
        }

        return redirect()->route('gestion.courriers-depart.show', $courrier)->with('succes', 'Courrier départ enregistré.');
    }

    public function show(CourrierDepart $courrier): View
    {
        $courrier->load(['creePar', 'document']);

        return view('gestion.courriers-depart.show', [
            'courrier' => $courrier,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function edit(CourrierDepart $courrier): View
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'edit'), 403);

        return view('gestion.courriers-depart.form', ['courrier' => $courrier]);
    }

    public function update(Request $request, CourrierDepart $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'edit'), 403);

        $courrier->update($this->valider($request, $courrier));

        return redirect()->route('gestion.courriers-depart.show', $courrier)->with('succes', 'Courrier départ modifié.');
    }

    public function destroy(CourrierDepart $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'delete'), 403);

        $courrier->delete();
        $this->mettreDocumentALaCorbeille($courrier);

        return redirect()->route('gestion.courriers-depart.index')->with('succes', 'Courrier départ mis à la corbeille.');
    }

    public function restore(int $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'delete'), 403);

        $trouve = CourrierDepart::onlyTrashed()->findOrFail($courrier);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Courrier départ restauré.');
    }

    public function forceDestroy(int $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'delete_definitif'), 403);

        $trouve = CourrierDepart::onlyTrashed()->findOrFail($courrier);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.courriers-depart.index', ['corbeille' => 1])->with('succes', 'Courrier départ supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'delete_definitif'), 403);

        $courriers = CourrierDepart::onlyTrashed()->get();

        foreach ($courriers as $courrier) {
            if ($courrier->document_id) {
                Document::query()->find($courrier->document_id)?->delete();
            }

            $courrier->forceDelete();
        }

        return redirect()
            ->route('gestion.courriers-depart.index', ['corbeille' => 1])
            ->with('succes', $courriers->count().' courrier(s) départ supprimé(s) définitivement.');
    }

    /** @return array{supprimes: int, ignores: int} */
    public function purgerAnciennes(int $jours): array
    {
        $courriers = CourrierDepart::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($courriers as $courrier) {
            if ($courrier->document_id) {
                Document::query()->find($courrier->document_id)?->delete();
            }

            $courrier->forceDelete();
        }

        return ['supprimes' => $courriers->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'delete'), 403);

        $donnees = $request->validate([
            'courriers_depart' => ['required', 'array', 'min:1'],
            'courriers_depart.*' => ['integer'],
        ]);

        $courriers = CourrierDepart::query()->whereIn('id', $donnees['courriers_depart'])->get();

        foreach ($courriers as $courrier) {
            $courrier->delete();
            $this->mettreDocumentALaCorbeille($courrier);
        }

        return back()->with('succes', $courriers->count().' courrier(s) départ mis à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'delete'), 403);

        $donnees = $request->validate([
            'courriers_depart' => ['required', 'array', 'min:1'],
            'courriers_depart.*' => ['integer'],
        ]);

        $courriers = CourrierDepart::onlyTrashed()->whereIn('id', $donnees['courriers_depart'])->get();

        foreach ($courriers as $courrier) {
            $courrier->restore();
            $this->restaurerDocument($courrier);
        }

        return back()->with('succes', $courriers->count().' courrier(s) départ restauré(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'courriers_depart' => ['required', 'array', 'min:1'],
            'courriers_depart.*' => ['integer'],
        ]);

        $courriers = CourrierDepart::onlyTrashed()->whereIn('id', $donnees['courriers_depart'])->get();

        foreach ($courriers as $courrier) {
            if ($courrier->document_id) {
                Document::query()->find($courrier->document_id)?->delete();
            }

            $courrier->forceDelete();
        }

        return back()->with('succes', $courriers->count().' courrier(s) départ supprimé(s) définitivement.');
    }

    /** Dépose (ou remplace) le fichier joint — EXACT MIROIR de CourrierArriveeController::uploaderFichier(). */
    public function uploaderFichier(Request $request, CourrierDepart $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($courrier->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $courrier);

        $ancienDocumentId = $courrier->document_id;
        $courrier->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(CourrierDepart $courrier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('courriers_depart', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($courrier->document);
        if ($reponse) {
            return $reponse;
        }

        if ($courrier->document_id) {
            Document::query()->find($courrier->document_id)?->delete();
            $courrier->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?CourrierDepart $courrier = null): array
    {
        return $request->validate([
            'annee' => ['required', 'integer', 'min:2000', 'max:'.now()->year],
            // Unique PAR ANNÉE (voir le docblock de la migration
            // 2026_11_03_000003_create_courriers_depart_table.php) — EXACT
            // MIROIR de PvSoutenanceController::valider() (numero_ordre_registre
            // unique par niveau).
            // BUG CORRIGÉ ICI : l'unicité ignorait les lignes à la corbeille,
            // alors que la table n'a plus de contrainte unique brute en base
            // — sans ce ->whereNull('deleted_at'), impossible de recréer un
            // courrier pour une année/numéro dont l'ancien est seulement à
            // la corbeille.
            'numero_ordre' => [
                'required', 'string', 'max:50',
                Rule::unique('courriers_depart', 'numero_ordre')
                    ->where(fn ($q) => $q->where('annee', $request->input('annee'))->whereNull('deleted_at'))
                    ->ignore($courrier?->id),
            ],
            'date_depart' => ['required', 'date', 'before_or_equal:today'],
            'destinataire' => ['required', 'string', 'max:200'],
            'objet' => ['required', 'string', 'max:2000'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** Cascade MISE À LA CORBEILLE — EXACT MIROIR de CourrierArriveeController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(CourrierDepart $courrier): void
    {
        if (! $courrier->document_id) {
            return;
        }

        $document = Document::query()->find($courrier->document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentALaCorbeille() ci-dessus. */
    protected function restaurerDocument(CourrierDepart $courrier): void
    {
        if ($courrier->document_id) {
            Document::onlyTrashed()->find($courrier->document_id)?->restore();
        }
    }

    /**
     * Valide le fichier envoyé — EXACT MIROIR de
     * CourrierArriveeController::validerFichier(), extrait de l'ancien
     * creerDocumentDepose() pour être appelable SANS avoir encore de
     * App\Models\CourrierDepart en base (voir store() ci-dessus).
     *
     * @return array{fichier: \Illuminate\Http\UploadedFile}
     */
    protected function validerFichier(Request $request): array
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"COURRIER_DEPART\" est introuvable — contactez l'administrateur.");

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
    protected function enregistrerDocument(\Illuminate\Http\UploadedFile $fichierUploade, CourrierDepart $courrier): Document
    {
        $type = $this->typeDocument();
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => 'Courrier départ '.$courrier->annee.' — '.$courrier->numero_ordre,
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Dépose (ou remplace) le fichier joint depuis la fiche — EXACT MIROIR de CourrierArriveeController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, CourrierDepart $courrier): Document
    {
        $donnees = $this->validerFichier($request);

        return $this->enregistrerDocument($donnees['fichier'], $courrier);
    }

    /** Type de document COURRIER_DEPART — voir le docblock de database/seeders/TypeDocumentSeeder.php. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'COURRIER_DEPART')->first();
    }
}
