<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Document;
use App\Models\DossierIngriddPiece;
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
 * "Document INGRIDD" (voir le docblock de App\Http\Controllers\
 * StatistiqueIngriddController pour le contexte général) — nouveau volet :
 * la gestion du "Dossier INGRIDD" (pièces administratives de l'institution,
 * demande explicite du client, voir le docblock de la migration
 * 2026_10_31_000001_create_dossier_ingridd_pieces_table.php pour la liste
 * complète et le choix d'une table unique).
 *
 * Référentiel ADMINISTRABLE (l'administration peut ajouter/renommer/réordonner
 * des pièces, le client a terminé sa liste par "etc...") : CRUD complet
 * mirroir de App\Http\Controllers\TypePieceEnseignantController, PLUS
 * l'upload/retrait de fichier directement sur chaque ligne (mirroir de
 * App\Http\Controllers\ProgrammeController::uploaderCurriculum(), un seul
 * fichier par ligne, pas de table de "cases" séparée).
 */
class DossierIngriddController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('dossier_ingridd', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');

        $colonnesTriables = $this->colonnesTriables();
        $triResolu = $this->resoudreTri($request, $colonnesTriables, 'ordre', 'asc');

        $requete = DossierIngriddPiece::query()
            ->with('document')
            ->when($corbeille, fn ($q) => $q->onlyTrashed());
        $this->appliquerTri($requete, $colonnesTriables, $triResolu);

        $pieces = $requete->paginate(15)->withQueryString();

        return view('gestion.dossier-ingridd.index', [
            'pieces' => $pieces,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && DossierIngriddPiece::onlyTrashed()->exists(),
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
            'triActuel' => $triResolu[0],
            'directionActuelle' => $triResolu[1],
        ]);
    }

    /** @return array<string, string> */
    protected function colonnesTriables(): array
    {
        return [
            'libelle' => 'libelle',
            'ordre' => 'ordre',
            'actif' => 'actif',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('dossier_ingridd', 'create'), 403);

        return view('gestion.dossier-ingridd.form', ['piece' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('dossier_ingridd', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        DossierIngriddPiece::create($donnees);

        return redirect()->route('gestion.dossier-ingridd.index')->with('succes', 'Pièce ajoutée.');
    }

    public function edit(DossierIngriddPiece $piece): View
    {
        abort_unless(ResourceAccess::can('dossier_ingridd', 'edit'), 403);

        return view('gestion.dossier-ingridd.form', ['piece' => $piece]);
    }

    public function update(Request $request, DossierIngriddPiece $piece): RedirectResponse
    {
        abort_unless(ResourceAccess::can('dossier_ingridd', 'edit'), 403);

        $piece->update($this->valider($request));

        return redirect()->route('gestion.dossier-ingridd.index')->with('succes', 'Pièce modifiée.');
    }

    public function destroy(DossierIngriddPiece $piece): RedirectResponse
    {
        abort_unless(ResourceAccess::can('dossier_ingridd', 'delete'), 403);

        if ($piece->document_id) {
            return back()->withErrors([
                'suppression' => 'Cette pièce a déjà un fichier déposé : retirez-le avant de la mettre à la corbeille.',
            ]);
        }

        $piece->delete();

        return back()->with('succes', 'Pièce mise à la corbeille.');
    }

    public function restore(int $piece): RedirectResponse
    {
        abort_unless(ResourceAccess::can('dossier_ingridd', 'delete'), 403);

        DossierIngriddPiece::onlyTrashed()->findOrFail($piece)->restore();

        return back()->with('succes', 'Pièce restaurée.');
    }

    public function forceDestroy(int $piece): RedirectResponse
    {
        abort_unless(ResourceAccess::can('dossier_ingridd', 'delete_definitif'), 403);

        DossierIngriddPiece::onlyTrashed()->findOrFail($piece)->forceDelete();

        return back()->with('succes', 'Pièce supprimée définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('dossier_ingridd', 'delete_definitif'), 403);

        $pieces = DossierIngriddPiece::onlyTrashed()->get();

        foreach ($pieces as $piece) {
            $piece->forceDelete();
        }

        return redirect()
            ->route('gestion.dossier-ingridd.index', ['corbeille' => 1])
            ->with('succes', $pieces->count().' pièce(s) supprimée(s) définitivement.');
    }

    /** Pendant de viderCorbeille() pour App\Console\Commands\PurgerCorbeilles. */
    public function purgerAnciennes(int $jours): array
    {
        $pieces = DossierIngriddPiece::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($pieces as $piece) {
            $piece->forceDelete();
        }

        return ['supprimes' => $pieces->count(), 'ignores' => 0];
    }

    /** Dépose (ou remplace) le fichier de cette pièce — UN SEUL fichier par ligne, directement sur `document_id` (pas de table de "cases" séparée), même principe que App\Http\Controllers\ProgrammeController::uploaderCurriculum(). */
    public function uploaderFichier(Request $request, DossierIngriddPiece $piece): RedirectResponse
    {
        abort_unless(ResourceAccess::can('dossier_ingridd', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($piece->document);
        if ($reponse) {
            return $reponse;
        }

        $type = TypeDocument::query()->where('code', 'DOSSIER_INGRIDD')->first();
        abort_if(! $type, 500, "Le type de document \"DOSSIER_INGRIDD\" est introuvable — contactez l'administrateur.");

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

        $document = Document::create([
            'description' => $piece->libelle,
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $piece->document_id;
        $piece->update([
            'document_id' => $document->id,
            'created_by' => $piece->created_by ?? Auth::id(),
        ]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(DossierIngriddPiece $piece): RedirectResponse
    {
        abort_unless(ResourceAccess::can('dossier_ingridd', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($piece->document);
        if ($reponse) {
            return $reponse;
        }

        if ($piece->document_id) {
            Document::query()->find($piece->document_id)?->delete();
            $piece->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré. La pièce reste disponible pour un nouveau dépôt.');
    }

    protected function valider(Request $request): array
    {
        $donnees = $request->validate([
            'libelle' => ['required', 'string', 'max:150'],
            'ordre' => ['required', 'integer', 'min:0'],
        ]);

        $donnees['actif'] = $request->boolean('actif');

        return $donnees;
    }
}
