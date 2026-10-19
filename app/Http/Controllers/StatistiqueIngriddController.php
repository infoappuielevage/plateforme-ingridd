<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\StatistiqueIngridd;
use App\Models\TypeDocument;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * "Document INGRIDD" (demande explicite du client, "un menu pour Document
 * INGRIDD") — premier volet : la gestion des statistiques INGRIDD, UN
 * FICHIER PAR ANNÉE ACADÉMIQUE à importer. Voir le docblock de
 * App\Models\StatistiqueIngridd et de la migration
 * 2026_10_29_000004_create_statistiques_ingridd_table.php.
 *
 * Aucune création/suppression de ligne ici (contrairement à
 * App\Http\Controllers\ListeFinanceEtudiantController, où l'utilisateur crée
 * lui-même une ligne par année) : une case existe déjà pour CHAQUE année
 * académique, créée automatiquement (voir App\Models\AnneeAcademique::booted()
 * et StatistiqueIngridd::synchroniserPourAnnee()) — ce contrôleur se contente
 * donc de lister ces cases et de déposer/remplacer/retirer leur fichier,
 * même principe que App\Models\EnseignantFichier/PvSoutenanceFichier (pas de
 * SoftDeletes sur la case elle-même, voir le docblock du modèle).
 */
class StatistiqueIngriddController extends Controller
{
    use VerifieVerrouillage;

    /**
     * Nombre d'années académiques récentes affichées par défaut sur
     * l'écran (le reste est replié, voir resources/views/gestion/
     * statistiques-ingridd/index.blade.php et le docblock de
     * resources/views/gestion/partials/_lignes-repliees-pied.blade.php) —
     * demande explicite du client ("si les années académiques
     * s'accumulent ça sera difficile de se repérer").
     */
    public const NOMBRE_ANNEES_VISIBLES = 8;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('statistiques_ingridd', 'view'), 403);
    }

    public function index(): View
    {
        // Filet de sécurité, même principe que App\Models\TypeDepense::
        // synchroniserPourAnnee() appelé au même endroit pour "Dépenses" :
        // couvre une année académique créée AVANT l'introduction de ce
        // volet, sur une base où la migration de backfill n'aurait pas
        // encore tourné (ex. restauration d'une sauvegarde ancienne).
        AnneeAcademique::query()->get()->each(fn (AnneeAcademique $annee) => StatistiqueIngridd::synchroniserPourAnnee($annee));

        $statistiques = StatistiqueIngridd::query()
            ->with(['anneeAcademique', 'document'])
            ->get()
            ->sortByDesc(fn (StatistiqueIngridd $statistique) => $statistique->anneeAcademique?->libelle)
            ->values();

        return view('gestion.statistiques-ingridd.index', [
            'statistiques' => $statistiques,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    /** Dépose (ou remplace) le fichier d'UNE année — même principe que PvSoutenanceController::uploaderFichier(), directement sur la case plutôt que via une table de "cases" séparée. */
    public function uploaderFichier(Request $request, StatistiqueIngridd $statistique): RedirectResponse
    {
        abort_unless(ResourceAccess::can('statistiques_ingridd', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($statistique->document);
        if ($reponse) {
            return $reponse;
        }

        $type = $this->typeDocument();
        abort_if(! $type, 500, "Le type de document \"STATISTIQUE_INGRIDD\" est introuvable — contactez l'administrateur.");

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

        $statistique->loadMissing('anneeAcademique');

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        $document = Document::create([
            'description' => 'Statistiques INGRIDD — '.$statistique->anneeAcademique?->libelle,
            'type_document_id' => $type->id,
            'annee_academique_id' => $statistique->annee_academique_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $statistique->document_id;
        $statistique->update([
            'document_id' => $document->id,
            'created_by' => $statistique->created_by ?? Auth::id(),
        ]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(StatistiqueIngridd $statistique): RedirectResponse
    {
        abort_unless(ResourceAccess::can('statistiques_ingridd', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($statistique->document);
        if ($reponse) {
            return $reponse;
        }

        if ($statistique->document_id) {
            Document::query()->find($statistique->document_id)?->delete();
            $statistique->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré. La case reste disponible pour un nouveau dépôt.');
    }

    /** Type de document STATISTIQUE_INGRIDD déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocument(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'STATISTIQUE_INGRIDD')->first();
    }
}
