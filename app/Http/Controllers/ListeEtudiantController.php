<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\ListeEtudiant;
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
 * Dépôt des "Listes des étudiants" (les CASES, voir App\Models\ListeEtudiant)
 * — nouvel écran dédié, EXACT MIROIR structurel d'App\Http\Controllers\
 * FicheRenseignementController (demande explicite du client, "COMME POUR LES
 * FICHES DE RENSEIGNEMENTS... FAIT DE MEME POUR LA GESTION DE LA LISTE DES
 * ETUDIANTS DANS UN ECRAN A PART").
 *
 * Pas de création/suppression de case ici, ni de référentiel "Types" séparé
 * (voir le docblock d'App\Models\ListeEtudiant pour la différence avec
 * "Fiches de renseignement" sur ce point) : les cases sont entièrement
 * auto-générées/synchronisées sur Filière x Niveau x Année académique — ce
 * contrôleur ne fait que déposer/retirer le fichier d'une case déjà
 * existante.
 */
class ListeEtudiantController extends Controller
{
    use VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('listes_etudiants', 'view'), 403);
    }

    public function index(Request $request): View
    {
        // Filet de sécurité — même principe qu'App\Http\Controllers\
        // FicheRenseignementController::index() : couvre toute combinaison
        // Filière/Niveau/Année académique apparue en base par un chemin qui
        // contourne les hooks Eloquent habituels. Idempotente : sans risque
        // à rejouer à chaque affichage de l'écran.
        ListeEtudiant::synchroniserToutesLesCases();

        // Filtre "Année académique" — demande implicite (voir le docblock de
        // la migration de création de table) : le nombre de cases grandit
        // chaque année (Filière x Niveau x Année académique), contrairement
        // à "Fiches de renseignement" dont le nombre de cases reste borné.
        // Limiter l'affichage par défaut à l'année la plus RÉCENTE (plutôt
        // que toutes les années d'un coup) garde l'écran lisible, tout en
        // restant modifiable via le filtre — même principe que
        // DocumentSeeder, section "Liste des étudiants" (démonstration
        // générée uniquement pour l'année la plus récente).
        $anneesAcademiques = AnneeAcademique::query()->orderByDesc('libelle')->get();
        $anneeFiltreId = $request->integer('annee_academique_id') ?: null;
        $anneeFiltree = $anneeFiltreId
            ? $anneesAcademiques->firstWhere('id', $anneeFiltreId)
            : $anneesAcademiques->firstWhere('actif', true) ?? $anneesAcademiques->first();

        $listes = ListeEtudiant::query()
            ->with(['filiere', 'niveau', 'anneeAcademique', 'document'])
            ->when($anneeFiltree, fn ($q) => $q->where('annee_academique_id', $anneeFiltree->id))
            ->get()
            ->filter(fn (ListeEtudiant $liste) => $liste->filiere !== null && $liste->niveau !== null)
            ->sortBy(fn (ListeEtudiant $liste) => [$liste->filiere->ordre, $liste->niveau->ordre])
            ->values()
            ->groupBy(fn (ListeEtudiant $liste) => $liste->filiere_id);

        return view('gestion.listes-etudiants.index', [
            'groupes' => $listes,
            'anneesAcademiques' => $anneesAcademiques,
            'anneeFiltree' => $anneeFiltree,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function uploaderFichier(Request $request, ListeEtudiant $listeEtudiant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_etudiants', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($listeEtudiant->document);
        if ($reponse) {
            return $reponse;
        }

        $type = TypeDocument::query()->where('code', 'LISTE_ETUDIANTS')->first();
        abort_if(! $type, 500, "Le type de document \"LISTE_ETUDIANTS\" est introuvable — contactez l'administrateur.");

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

        $listeEtudiant->loadMissing(['filiere', 'niveau', 'anneeAcademique']);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        $document = Document::create([
            'description' => $listeEtudiant->libelle(),
            'type_document_id' => $type->id,
            'filiere_id' => $listeEtudiant->filiere_id,
            'niveau_id' => $listeEtudiant->niveau_id,
            'annee_academique_id' => $listeEtudiant->annee_academique_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $listeEtudiant->document_id;
        $listeEtudiant->update([
            'document_id' => $document->id,
            'created_by' => $listeEtudiant->created_by ?? Auth::id(),
        ]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(ListeEtudiant $listeEtudiant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('listes_etudiants', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($listeEtudiant->document);
        if ($reponse) {
            return $reponse;
        }

        if ($listeEtudiant->document_id) {
            Document::query()->find($listeEtudiant->document_id)?->delete();
            $listeEtudiant->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré. La case reste disponible pour un nouveau dépôt.');
    }
}
