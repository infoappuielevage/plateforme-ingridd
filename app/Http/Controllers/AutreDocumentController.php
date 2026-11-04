<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\AutreDocument;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\TypeAutreDocument;
use App\Models\TypeDocument;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * "Autres documents" (voir le docblock de App\Models\AutreDocument) : le
 * dépôt des documents divers eux-mêmes (les CASES) — la gestion des TYPES
 * se fait depuis l'écran séparé App\Http\Controllers\
 * TypeAutreDocumentController (même séparation que "Types de fiches de
 * renseignement" / "Fiches de renseignement").
 *
 * Pas de création/suppression de case ici : les cases sont entièrement
 * auto-générées/synchronisées par App\Models\TypeAutreDocument (voir son
 * docblock) — ce contrôleur ne fait que déposer/retirer le fichier d'une
 * case déjà existante, même principe que App\Http\Controllers\
 * FicheRenseignementController.
 *
 * DIFFÉRENCE volontaire avec FicheRenseignementController::index() : ce
 * volet est délibérément générique et amené à grossir ("tout autre document
 * à l'avenir") — demande explicite du client d'y garder des "filtres
 * facilement" et une "pagination classique" plutôt qu'un regroupement par
 * type non paginé. index() ci-dessous est donc un TABLEAU PLAT, triable
 * (ListeTriable), filtrable (recherche libre + statut déposé/à déposer) et
 * paginé, plutôt qu'un regroupement en cartes par type.
 */
class AutreDocumentController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('autres_documents', 'view'), 403);
    }

    public function index(Request $request): View
    {
        // Filet de sécurité — même principe que App\Http\Controllers\
        // FicheRenseignementController::index() (voir son commentaire, lui
        // même aligné sur StatistiqueIngriddController::index()/
        // RapportIngriddController::index()/DepenseController::index()) :
        // couvre toute filière ou tout type de document divers apparu en
        // base par un chemin qui contourne les événements Eloquent habituels
        // (App\Models\Filiere::booted(), App\Http\Controllers\
        // TypeAutreDocumentController::store()/update()/restore()).
        // synchroniserCasesRetroactives() est idempotente : sans risque à
        // rejouer à chaque affichage de l'écran.
        TypeAutreDocument::query()->where('actif', true)->get()
            ->each(fn (TypeAutreDocument $type) => $type->synchroniserCasesRetroactives());

        $colonnesTriables = $this->colonnesTriables();
        $triResolu = $this->resoudreTri($request, $colonnesTriables, 'type', 'asc');

        $requete = AutreDocument::query()
            ->with(['typeAutreDocument', 'filiere', 'document'])
            ->whereHas('typeAutreDocument')
            ->when($request->filled('recherche'), function (Builder $q) use ($request) {
                $terme = $request->string('recherche');
                $q->where(function (Builder $q2) use ($terme) {
                    $q2->whereHas('typeAutreDocument', fn (Builder $q3) => $q3->where('libelle', 'like', "%{$terme}%"))
                        ->orWhereHas('filiere', fn (Builder $q3) => $q3->where('libelle', 'like', "%{$terme}%"));
                });
            })
            ->when($request->filled('statut'), function (Builder $q) use ($request) {
                $statut = $request->string('statut');
                if ($statut === 'depose') {
                    $q->whereNotNull('document_id');
                } elseif ($statut === 'a_deposer') {
                    $q->whereNull('document_id');
                }
            });

        $this->appliquerTri($requete, $colonnesTriables, $triResolu);

        $documents = $requete->paginate(8)->withQueryString();

        return view('gestion.autres-documents.index', [
            'documents' => $documents,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
            'triActuel' => $triResolu[0],
            'directionActuelle' => $triResolu[1],
        ]);
    }

    /** @return array<string, Closure(Builder, string): void> */
    protected function colonnesTriables(): array
    {
        return [
            'type' => function (Builder $query, string $direction) {
                $query->join('types_autres_documents', 'types_autres_documents.id', '=', 'autres_documents.type_autre_document_id')
                    ->orderBy('types_autres_documents.ordre', $direction)
                    ->select('autres_documents.*');
            },
            'filiere' => function (Builder $query, string $direction) {
                $query->leftJoin('filieres', 'filieres.id', '=', 'autres_documents.filiere_id')
                    ->orderBy('filieres.libelle', $direction)
                    ->select('autres_documents.*');
            },
            'statut' => fn (Builder $query, string $direction) => $query->orderBy('document_id', $direction),
        ];
    }

    public function uploaderFichier(Request $request, AutreDocument $autreDocument): RedirectResponse
    {
        abort_unless(ResourceAccess::can('autres_documents', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($autreDocument->document);
        if ($reponse) {
            return $reponse;
        }

        $type = TypeDocument::query()->where('code', 'AUTRE_DOCUMENT')->first();
        abort_if(! $type, 500, "Le type de document \"AUTRE_DOCUMENT\" est introuvable — contactez l'administrateur.");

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

        $autreDocument->loadMissing(['typeAutreDocument', 'filiere']);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        $document = Document::create([
            'description' => $autreDocument->libelle(),
            'type_document_id' => $type->id,
            'filiere_id' => $autreDocument->filiere_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $autreDocument->document_id;
        $autreDocument->update([
            'document_id' => $document->id,
            'created_by' => $autreDocument->created_by ?? Auth::id(),
        ]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(AutreDocument $autreDocument): RedirectResponse
    {
        abort_unless(ResourceAccess::can('autres_documents', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($autreDocument->document);
        if ($reponse) {
            return $reponse;
        }

        if ($autreDocument->document_id) {
            Document::query()->find($autreDocument->document_id)?->delete();
            $autreDocument->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré. La case reste disponible pour un nouveau dépôt.');
    }
}
