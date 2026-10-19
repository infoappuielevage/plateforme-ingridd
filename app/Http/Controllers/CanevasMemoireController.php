<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\CanevasMemoire;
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
 * "Document INGRIDD" (voir le docblock de App\Http\Controllers\
 * StatistiqueIngriddController pour le contexte général) — troisième volet :
 * le canevas des mémoires, UN SEUL fichier pour TOUTE la plateforme (demande
 * explicite du client, "de façon générale et non par année académique").
 * Voir App\Models\CanevasMemoire::actuel() — EXACT MIROIR de
 * App\Models\Parametre::actuel() pour la ligne unique id=1.
 *
 * Pas d'index() au sens d'une liste : show() affiche directement (et crée au
 * passage si besoin) la ligne unique.
 */
class CanevasMemoireController extends Controller
{
    use VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('canevas_memoires', 'view'), 403);
    }

    public function show(): View
    {
        $canevas = CanevasMemoire::actuel();
        $canevas->load('document');

        return view('gestion.canevas-memoire.show', [
            'canevas' => $canevas,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function uploaderFichier(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('canevas_memoires', 'edit'), 403);

        $canevas = CanevasMemoire::actuel();

        $reponse = $this->refuserSiVerrouille($canevas->document);
        if ($reponse) {
            return $reponse;
        }

        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"CANEVAS_MEMOIRE\" est introuvable — contactez l'administrateur.");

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
            'description' => 'Canevas des mémoires',
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $canevas->document_id;
        $canevas->update([
            'document_id' => $document->id,
            'created_by' => $canevas->created_by ?? Auth::id(),
        ]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('canevas_memoires', 'delete'), 403);

        $canevas = CanevasMemoire::actuel();

        $reponse = $this->refuserSiVerrouille($canevas->document);
        if ($reponse) {
            return $reponse;
        }

        if ($canevas->document_id) {
            Document::query()->find($canevas->document_id)?->delete();
            $canevas->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré. La case reste disponible pour un nouveau dépôt.');
    }

    /** Type de document CANEVAS_MEMOIRE déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'CANEVAS_MEMOIRE')->first();
    }
}
