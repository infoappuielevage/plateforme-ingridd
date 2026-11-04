<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\TypeDocument;
use App\Models\VisaPublicite;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Gestion du Visa de publicité — demande explicite du client ("comme pour la
 * gestion des états financiers, j'ai besoin d'un menu pour... la Gestion
 * Visa de Publicité qui est par année"), EXACT MIROIR
 * d'App\Http\Controllers\EtatFinancierController (voir son docblock pour le
 * détail complet des choix de structure) : un enregistrement = une année
 * civile + un fichier déposé (un vrai App\Models\Document) + une observation,
 * UN SEUL fichier par enregistrement (`document_id` directement sur
 * App\Models\VisaPublicite, pas de table de "cases" séparée).
 */
class VisaPubliciteController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'view'), 403);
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

        $visas = VisaPublicite::query()
            ->with('document')
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeFiltre, fn ($q) => $q->where('annee', $anneeFiltre))
            ->when($fichierFiltre === 'depose', fn ($q) => $q->whereNotNull('document_id'))
            ->when($fichierFiltre === 'vide', fn ($q) => $q->whereNull('document_id'))
            ->when($recherche !== '', fn ($q) => $q->where('observation', 'like', "%{$recherche}%"));

        $this->appliquerTri($visas, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $visas = $visas->paginate(10)->withQueryString();

        return view('gestion.visas-publicite.index', [
            'visas' => $visas,
            'corbeille' => $corbeille,
            'anneeFiltre' => $anneeFiltre,
            'fichierFiltre' => $fichierFiltre,
            'recherche' => $recherche,
            'anneesDisponibles' => VisaPublicite::query()->distinct()->orderByDesc('annee')->pluck('annee'),
            'corbeillePeutEtreVidee' => $corbeille && VisaPublicite::onlyTrashed()->exists(),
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
        abort_unless(ResourceAccess::can('visas_publicite', 'create'), 403);

        return view('gestion.visas-publicite.form', ['visa' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $visa = VisaPublicite::create($donnees);

        return redirect()
            ->route('gestion.visas-publicite.show', $visa)
            ->with('succes', 'Visa de publicité créé. Vous pouvez maintenant y déposer le fichier.');
    }

    public function show(VisaPublicite $visa): View
    {
        $visa->load(['document', 'creePar']);

        $parametres = Parametre::actuel();

        return view('gestion.visas-publicite.show', [
            'visa' => $visa,
            'tailleMaxMo' => $parametres->taille_max_document_mo,
        ]);
    }

    public function edit(VisaPublicite $visa): View
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'edit'), 403);

        return view('gestion.visas-publicite.form', ['visa' => $visa]);
    }

    public function update(Request $request, VisaPublicite $visa): RedirectResponse
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'edit'), 403);

        $visa->update($this->valider($request, $visa));

        return redirect()
            ->route('gestion.visas-publicite.show', $visa)
            ->with('succes', 'Visa de publicité modifié.');
    }

    public function destroy(VisaPublicite $visa): RedirectResponse
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'delete'), 403);

        $visa->delete();
        $this->mettreDocumentALaCorbeille($visa);

        return redirect()->route('gestion.visas-publicite.index')->with('succes', 'Visa de publicité mis à la corbeille.');
    }

    public function restore(int $visa): RedirectResponse
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'delete'), 403);

        $trouve = VisaPublicite::onlyTrashed()->findOrFail($visa);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Visa de publicité restauré.');
    }

    /** Cascade MISE À LA CORBEILLE — EXACT MIROIR d'EtatFinancierController::mettreDocumentALaCorbeille(). */
    protected function mettreDocumentALaCorbeille(VisaPublicite $visa): void
    {
        if (! $visa->document_id) {
            return;
        }

        $document = Document::query()->find($visa->document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreDocumentALaCorbeille() ci-dessus. */
    protected function restaurerDocument(VisaPublicite $visa): void
    {
        if ($visa->document_id) {
            Document::onlyTrashed()->find($visa->document_id)?->restore();
        }
    }

    public function forceDestroy(int $visa): RedirectResponse
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'delete_definitif'), 403);

        $trouve = VisaPublicite::onlyTrashed()->findOrFail($visa);

        if ($trouve->document_id) {
            Document::query()->find($trouve->document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.visas-publicite.index', ['corbeille' => 1])->with('succes', 'Visa de publicité supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'delete_definitif'), 403);

        $visas = VisaPublicite::onlyTrashed()->get();

        foreach ($visas as $visa) {
            if ($visa->document_id) {
                Document::query()->find($visa->document_id)?->delete();
            }

            $visa->forceDelete();
        }

        return redirect()
            ->route('gestion.visas-publicite.index', ['corbeille' => 1])
            ->with('succes', $visas->count().' visa(s) de publicité supprimé(s) définitivement.');
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles — EXACT MIROIR d'EtatFinancierController::purgerAnciennes().
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $visas = VisaPublicite::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($visas as $visa) {
            if ($visa->document_id) {
                Document::query()->find($visa->document_id)?->delete();
            }

            $visa->forceDelete();
        }

        return ['supprimes' => $visas->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'delete'), 403);

        $donnees = $request->validate([
            'visas' => ['required', 'array', 'min:1'],
            'visas.*' => ['integer'],
        ]);

        $visas = VisaPublicite::query()->whereIn('id', $donnees['visas'])->get();

        foreach ($visas as $visa) {
            $visa->delete();
            $this->mettreDocumentALaCorbeille($visa);
        }

        return back()->with('succes', $visas->count().' visa(s) de publicité mis à la corbeille.');
    }

    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'delete'), 403);

        $donnees = $request->validate([
            'visas' => ['required', 'array', 'min:1'],
            'visas.*' => ['integer'],
        ]);

        $visas = VisaPublicite::onlyTrashed()->whereIn('id', $donnees['visas'])->get();

        foreach ($visas as $visa) {
            $visa->restore();
            $this->restaurerDocument($visa);
        }

        return back()->with('succes', $visas->count().' visa(s) de publicité restauré(s).');
    }

    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'visas' => ['required', 'array', 'min:1'],
            'visas.*' => ['integer'],
        ]);

        $visas = VisaPublicite::onlyTrashed()->whereIn('id', $donnees['visas'])->get();

        foreach ($visas as $visa) {
            if ($visa->document_id) {
                Document::query()->find($visa->document_id)?->delete();
            }

            $visa->forceDelete();
        }

        return back()->with('succes', $visas->count().' visa(s) de publicité supprimé(s) définitivement.');
    }

    /** Dépose (ou remplace) LE fichier du visa — case fixe unique, voir le docblock de la classe. */
    public function uploaderFichier(Request $request, VisaPublicite $visa): RedirectResponse
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($visa->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $visa);

        $ancienDocumentId = $visa->document_id;
        $visa->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(VisaPublicite $visa): RedirectResponse
    {
        abort_unless(ResourceAccess::can('visas_publicite', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($visa->document);
        if ($reponse) {
            return $reponse;
        }

        if ($visa->document_id) {
            Document::query()->find($visa->document_id)?->delete();
            $visa->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?VisaPublicite $visa = null): array
    {
        return $request->validate([
            // max dynamique = année civile en cours — EXACT MIROIR du garde-fou
            // ajouté à EtatFinancierController::valider() (demande explicite
            // du client, incohérence signalée sur les champs date/année).
            // BUG CORRIGÉ ICI : l'unicité ignorait les lignes à la corbeille,
            // alors que la table n'a plus de contrainte unique brute en base
            // (voir le docblock de la migration create_visas_publicite_table) —
            // sans ce ->whereNull('deleted_at'), impossible de recréer un
            // enregistrement pour une année dont l'ancien est seulement à la
            // corbeille.
            'annee' => [
                'required', 'integer', 'min:2000', 'max:'.now()->year,
                Rule::unique('visas_publicite', 'annee')
                    ->where(fn ($q) => $q->whereNull('deleted_at'))
                    ->ignore($visa?->id),
            ],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** Dépose le fichier envoyé et crée le App\Models\Document derrière — EXACT MIROIR d'EtatFinancierController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, VisaPublicite $visa): Document
    {
        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"VISA_PUBLICITE\" est introuvable — contactez l'administrateur.");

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
            'description' => 'Visa de publicité '.$visa->annee,
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Type de document VISA_PUBLICITE déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'VISA_PUBLICITE')->first();
    }
}
