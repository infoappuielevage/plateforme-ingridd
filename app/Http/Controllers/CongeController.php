<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Conge;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\TypeConge;
use App\Models\TypeDocument;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Gestion des Congés — demande explicite du client ("FAIT un autre ecrran
 * pour les AUTORISATION DE congés et reprise comme pour la gestion des
 * depenses"), EXACT MIROIR structurel d'App\Http\Controllers\
 * DepenseController.
 *
 * Catégories (App\Models\TypeConge) gérées depuis l'administration, pas ici
 * — voir App\Http\Controllers\TypeCongeController. Chaque onglet (route
 * `{typeConge:code}`, liaison de modèle directement sur `code` — même
 * principe que "depenses"/"contrats", évite le piège `->where()` chaîné déjà
 * rencontré avec les Recettes, voir routes/web.php) affiche la liste des
 * années académiques pour cette catégorie, CHACUNE DÉJÀ POURVUE de sa ligne
 * App\Models\Conge (créée automatiquement, voir App\Models\TypeConge::
 * synchroniserCasesRetroactives()/synchroniserPourAnnee()) — donc PAS
 * d'étape de création manuelle ici : uploaderAutorisation()/
 * uploaderReprise() ci-dessous déposent directement le fichier sur la ligne
 * déjà existante.
 */
class CongeController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('conges', 'view'), 403);
    }

    public function index(Request $request, TypeConge $typeConge): View
    {
        abort_if(! $typeConge->actif, 404);

        // Filet de sécurité — même principe que DepenseController::index() :
        // couvre toute année académique ou catégorie de congé apparue en
        // base par un chemin qui contourne les événements Eloquent habituels
        // (App\Models\AnneeAcademique::booted(), App\Http\Controllers\
        // TypeCongeController::store()/update()/restore()). Idempotente
        // (firstOrCreate) : sans risque à rejouer à chaque affichage de
        // l'écran.
        $typeConge->synchroniserCasesRetroactives();

        $conges = Conge::query()
            ->with(['anneeAcademique', 'autorisationDocument', 'repriseDocument'])
            ->where('type_conge_id', $typeConge->id)
            ->get();

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'annee_academique', 'desc');
        $conges = $this->trierCollection($conges, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $parametres = Parametre::actuel();

        return view('gestion.conges.index', [
            'typeConge' => $typeConge,
            'categories' => $this->categoriesActives(),
            'conges' => $conges,
            'tailleMaxMo' => $parametres->taille_max_document_mo,
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, \Closure(Conge): mixed> */
    protected function colonnesTriables(): array
    {
        return [
            'annee_academique' => fn (Conge $c) => $c->anneeAcademique?->libelle,
        ];
    }

    /** Dépose (ou remplace) l'autorisation de congé. */
    public function uploaderAutorisation(Request $request, TypeConge $typeConge, Conge $conge): RedirectResponse
    {
        abort_unless(ResourceAccess::can('conges', 'edit'), 403);
        abort_if($conge->type_conge_id !== $typeConge->id, 404);

        $reponse = $this->refuserSiVerrouille($conge->autorisationDocument);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $conge, 'Autorisation');

        $ancienDocumentId = $conge->autorisation_document_id;
        $conge->update(['autorisation_document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Autorisation déposée.');
    }

    public function supprimerAutorisation(TypeConge $typeConge, Conge $conge): RedirectResponse
    {
        abort_unless(ResourceAccess::can('conges', 'delete'), 403);
        abort_if($conge->type_conge_id !== $typeConge->id, 404);

        $reponse = $this->refuserSiVerrouille($conge->autorisationDocument);
        if ($reponse) {
            return $reponse;
        }

        if ($conge->autorisation_document_id) {
            Document::query()->find($conge->autorisation_document_id)?->delete();
            $conge->update(['autorisation_document_id' => null]);
        }

        return back()->with('succes', 'Autorisation retirée.');
    }

    /** Dépose (ou remplace) le document de reprise. */
    public function uploaderReprise(Request $request, TypeConge $typeConge, Conge $conge): RedirectResponse
    {
        abort_unless(ResourceAccess::can('conges', 'edit'), 403);
        abort_if($conge->type_conge_id !== $typeConge->id, 404);

        $reponse = $this->refuserSiVerrouille($conge->repriseDocument);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $conge, 'Reprise');

        $ancienDocumentId = $conge->reprise_document_id;
        $conge->update(['reprise_document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Reprise déposée.');
    }

    public function supprimerReprise(TypeConge $typeConge, Conge $conge): RedirectResponse
    {
        abort_unless(ResourceAccess::can('conges', 'delete'), 403);
        abort_if($conge->type_conge_id !== $typeConge->id, 404);

        $reponse = $this->refuserSiVerrouille($conge->repriseDocument);
        if ($reponse) {
            return $reponse;
        }

        if ($conge->reprise_document_id) {
            Document::query()->find($conge->reprise_document_id)?->delete();
            $conge->update(['reprise_document_id' => null]);
        }

        return back()->with('succes', 'Reprise retirée.');
    }

    /** Catégories actives, pour les onglets (voir gestion/conges/_onglets.blade.php) — partagé par index() et la redirection de routes/web.php. */
    protected function categoriesActives()
    {
        return TypeConge::query()->where('actif', true)->orderBy('ordre')->get();
    }

    /** Dépose le fichier envoyé et crée le App\Models\Document derrière — même principe que DepenseController::creerDocumentDepose(). */
    protected function creerDocumentDepose(Request $request, Conge $conge, string $libelleCase): Document
    {
        $type = $this->typeDocumentConge();
        abort_if(! $type, 500, "Le type de document \"CONGE\" est introuvable — contactez l'administrateur.");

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

        $conge->loadMissing(['typeConge', 'anneeAcademique']);

        return Document::create([
            'description' => $conge->typeConge->libelle.' '.$conge->anneeAcademique?->libelle.' — '.$libelleCase,
            'type_document_id' => $type->id,
            'annee_academique_id' => $conge->annee_academique_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /** Type de document CONGE déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocumentConge(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'CONGE')->first();
    }
}
