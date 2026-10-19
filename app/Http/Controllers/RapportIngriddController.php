<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\RapportIngridd;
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
 * StatistiqueIngriddController pour le contexte général) — deuxième volet :
 * la gestion des rapports de rentrée ET de fin d'année, DEUX fichiers par
 * année académique (demande explicite du client, "un fichier à importer
 * pour chaque rapport, chaque année"). Voir App\Models\RapportIngridd.
 *
 * Deux paires de méthodes (rentrée/fin d'année) plutôt qu'un seul couple
 * paramétré par un segment d'URL — MÊME PRINCIPE que PvSoutenanceController::
 * enregistrerRetraitDiplome()/enregistrerRetraitAttestationSucces() (deux
 * méthodes explicites plutôt qu'un paramètre générique), pour des routes
 * lisibles et une liste blanche implicite (aucun segment arbitraire à
 * valider).
 */
class RapportIngriddController extends Controller
{
    use VerifieVerrouillage;

    /** Même principe que StatistiqueIngriddController::NOMBRE_ANNEES_VISIBLES — voir son docblock. */
    public const NOMBRE_ANNEES_VISIBLES = 8;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('rapports_ingridd', 'view'), 403);
    }

    public function index(): View
    {
        // Filet de sécurité — même principe que StatistiqueIngriddController::index().
        AnneeAcademique::query()->get()->each(fn (AnneeAcademique $annee) => RapportIngridd::synchroniserPourAnnee($annee));

        $rapports = RapportIngridd::query()
            ->with(['anneeAcademique', 'rapportRentree', 'rapportFinAnnee'])
            ->get()
            ->sortByDesc(fn (RapportIngridd $rapport) => $rapport->anneeAcademique?->libelle)
            ->values();

        return view('gestion.rapports-ingridd.index', [
            'rapports' => $rapports,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function uploaderRentree(Request $request, RapportIngridd $rapport): RedirectResponse
    {
        return $this->uploaderVolet($request, $rapport, 'rapport_rentree_document_id', 'RAPPORT_RENTREE', 'Rapport de rentrée');
    }

    public function supprimerRentree(RapportIngridd $rapport): RedirectResponse
    {
        return $this->supprimerVolet($rapport, 'rapport_rentree_document_id');
    }

    public function uploaderFinAnnee(Request $request, RapportIngridd $rapport): RedirectResponse
    {
        return $this->uploaderVolet($request, $rapport, 'rapport_fin_annee_document_id', 'RAPPORT_FIN_ANNEE', "Rapport de fin d'année");
    }

    public function supprimerFinAnnee(RapportIngridd $rapport): RedirectResponse
    {
        return $this->supprimerVolet($rapport, 'rapport_fin_annee_document_id');
    }

    /**
     * Dépose (ou remplace) le fichier d'UN des deux volets ($colonne) pour
     * une année donnée — factorisé puisque les deux volets ne diffèrent que
     * par la colonne visée, le code de type de document et le libellé
     * affiché sur le Document créé.
     */
    protected function uploaderVolet(Request $request, RapportIngridd $rapport, string $colonne, string $codeType, string $libelle): RedirectResponse
    {
        abort_unless(ResourceAccess::can('rapports_ingridd', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($rapport->{$this->relationPour($colonne)});
        if ($reponse) {
            return $reponse;
        }

        $type = TypeDocument::query()->where('code', $codeType)->first();
        abort_if(! $type, 500, "Le type de document \"{$codeType}\" est introuvable — contactez l'administrateur.");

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

        $rapport->loadMissing('anneeAcademique');

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        $document = Document::create([
            'description' => $libelle.' — '.$rapport->anneeAcademique?->libelle,
            'type_document_id' => $type->id,
            'annee_academique_id' => $rapport->annee_academique_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $rapport->{$colonne};
        $rapport->update([
            $colonne => $document->id,
            'created_by' => $rapport->created_by ?? Auth::id(),
        ]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    protected function supprimerVolet(RapportIngridd $rapport, string $colonne): RedirectResponse
    {
        abort_unless(ResourceAccess::can('rapports_ingridd', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($rapport->{$this->relationPour($colonne)});
        if ($reponse) {
            return $reponse;
        }

        if ($rapport->{$colonne}) {
            Document::query()->find($rapport->{$colonne})?->delete();
            $rapport->update([$colonne => null]);
        }

        return back()->with('succes', 'Fichier retiré. La case reste disponible pour un nouveau dépôt.');
    }

    /** Nom de la relation Eloquent (déjà chargée, voir index()) correspondant à cette colonne — pour refuserSiVerrouille() sans requête supplémentaire. */
    protected function relationPour(string $colonne): string
    {
        return $colonne === 'rapport_rentree_document_id' ? 'rapportRentree' : 'rapportFinAnnee';
    }
}
