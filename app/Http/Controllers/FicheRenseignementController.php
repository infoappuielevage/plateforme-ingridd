<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Document;
use App\Models\FicheRenseignement;
use App\Models\Parametre;
use App\Models\TypeDocument;
use App\Models\TypeFicheRenseignement;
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
 * le dépôt des fiches de renseignement elles-mêmes (les CASES, voir
 * App\Models\FicheRenseignement) — la gestion des TYPES de fiche (le
 * référentiel) se fait depuis l'écran séparé
 * App\Http\Controllers\TypeFicheRenseignementController (même séparation
 * que "Types de pièces (enseignant)" / dossier enseignant).
 *
 * Pas de création/suppression de case ici : les cases sont entièrement
 * auto-générées/synchronisées par App\Models\TypeFicheRenseignement (voir
 * son docblock) — ce contrôleur ne fait que déposer/retirer le fichier
 * d'une case déjà existante, même principe que App\Http\Controllers\
 * EnseignantController::uploaderFichier()/supprimerFichier().
 */
class FicheRenseignementController extends Controller
{
    use VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('fiches_renseignement', 'view'), 403);
    }

    public function index(): View
    {
        // Filet de sécurité — même principe que App\Http\Controllers\
        // StatistiqueIngriddController::index()/RapportIngriddController::
        // index() (voir leur commentaire) et App\Http\Controllers\
        // DepenseController::index() : couvre toute filière ou tout type de
        // fiche apparu en base par un chemin qui contourne les événements
        // Eloquent habituels (App\Models\Filiere::booted(),
        // App\Http\Controllers\TypeFicheRenseignementController::store()/
        // update()/restore()) — ex. restauration d'une sauvegarde ancienne,
        // import, ou donnée créée avant l'introduction de ce volet.
        // synchroniserCasesRetroactives() est idempotente : sans risque à
        // rejouer à chaque affichage de l'écran.
        TypeFicheRenseignement::query()->where('actif', true)->get()
            ->each(fn (TypeFicheRenseignement $type) => $type->synchroniserCasesRetroactives());

        $fiches = FicheRenseignement::query()
            ->with(['typeFicheRenseignement', 'filiere', 'document'])
            ->get()
            ->filter(fn (FicheRenseignement $fiche) => $fiche->typeFicheRenseignement !== null)
            ->sortBy(fn (FicheRenseignement $fiche) => [
                $fiche->typeFicheRenseignement->ordre,
                $fiche->filiere?->libelle ?? '',
            ])
            ->values()
            ->groupBy(fn (FicheRenseignement $fiche) => $fiche->typeFicheRenseignement->id);

        return view('gestion.fiches-renseignement.index', [
            'groupes' => $fiches,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function uploaderFichier(Request $request, FicheRenseignement $ficheRenseignement): RedirectResponse
    {
        abort_unless(ResourceAccess::can('fiches_renseignement', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($ficheRenseignement->document);
        if ($reponse) {
            return $reponse;
        }

        $type = TypeDocument::query()->where('code', 'FICHE_RENSEIGNEMENT')->first();
        abort_if(! $type, 500, "Le type de document \"FICHE_RENSEIGNEMENT\" est introuvable — contactez l'administrateur.");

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

        $ficheRenseignement->loadMissing(['typeFicheRenseignement', 'filiere']);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        $document = Document::create([
            'description' => $ficheRenseignement->libelle(),
            'type_document_id' => $type->id,
            'filiere_id' => $ficheRenseignement->filiere_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $ficheRenseignement->document_id;
        $ficheRenseignement->update([
            'document_id' => $document->id,
            'created_by' => $ficheRenseignement->created_by ?? Auth::id(),
        ]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(FicheRenseignement $ficheRenseignement): RedirectResponse
    {
        abort_unless(ResourceAccess::can('fiches_renseignement', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($ficheRenseignement->document);
        if ($reponse) {
            return $reponse;
        }

        if ($ficheRenseignement->document_id) {
            Document::query()->find($ficheRenseignement->document_id)?->delete();
            $ficheRenseignement->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré. La case reste disponible pour un nouveau dépôt.');
    }
}
