<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Document;
use App\Models\Filiere;
use App\Models\Parametre;
use App\Models\PvSoutenance;
use App\Models\SessionSoutenance;
use App\Models\TypeDocument;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * "Sessions de soutenance" — nouveau menu demandé explicitement par le
 * client, distinct de l'écran "PV de soutenance" (un enregistrement par
 * étudiant, voir App\Http\Controllers\PvSoutenanceController) : ici, un
 * "dossier" représente toute une PÉRIODE de soutenances (type normale/
 * spéciale, du/au), voir le docblock de App\Models\SessionSoutenance pour le
 * contexte complet.
 *
 * Lien direct dans la sidebar, juste après "PV de soutenance" — décision
 * explicite du client (question posée avant implémentation : "Nouveau lien,
 * juste après 'PV de soutenance' (Recommandé)"), plutôt qu'un onglet dans
 * l'écran existant.
 *
 * Les deux fichiers de la session (programme de soutenance, liste des
 * attestations) suivent EXACTEMENT le même principe que
 * App\Http\Controllers\RapportIngriddController (deux colonnes `document_id`
 * fixes, voir uploaderVolet()/supprimerVolet() ci-dessous) — à la différence
 * que cette ressource a sa propre corbeille (une session de soutenance est
 * créée/supprimée librement par l'utilisateur, contrairement à un
 * App\Models\RapportIngridd toujours existant pour chaque année académique).
 *
 * show() affiche, en plus des deux fichiers, un SECOND tableau filtrable des
 * App\Models\PvSoutenance rattachés à cette session (lien optionnel, voir le
 * docblock du modèle) ainsi que leur nombre total — demande explicite du
 * client ("pour que a travers la gestion de PV de soutenance general on
 * puissent faire un filtre dans un second tableau pour acceder au PV de
 * soutenance d'un etudiant ou savoir combien d'etudiant fonat partie de
 * cette sesion de soutenance").
 */
class SessionSoutenanceController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');

        $colonnesTriables = $this->colonnesTriables();
        $triResolu = $this->resoudreTri($request, $colonnesTriables, 'date_debut', 'desc');

        $requete = SessionSoutenance::query()
            ->withCount('pvSoutenances')
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            // Filtre "Type" (normale/spéciale) — demande explicite du client
            // ("revoir les filtre et recherche afin qu'on puissent filter en
            // fonction des periode, session, etc.").
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->toString()))
            // Filtre "Période" : toute session dont la période RECOUPE
            // l'intervalle [du, au] saisi (l'un ou l'autre peut être laissé
            // vide) — permet par exemple de retrouver toutes les sessions en
            // cours ou à venir à partir d'une certaine date.
            ->when($request->filled('periode_du'), fn ($q) => $q->where('date_fin', '>=', $request->date('periode_du')))
            ->when($request->filled('periode_au'), fn ($q) => $q->where('date_debut', '<=', $request->date('periode_au')));

        $this->appliquerTri($requete, $colonnesTriables, $triResolu);

        $sessions = $requete->paginate(\App\Support\ParPage::valeur(10))->withQueryString();

        return view('gestion.sessions-soutenance.index', [
            'sessions' => $sessions,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && SessionSoutenance::onlyTrashed()->exists(),
            'types' => SessionSoutenance::TYPES,
            'triActuel' => $triResolu[0],
            'directionActuelle' => $triResolu[1],
        ]);
    }

    /** @return array<string, string> */
    protected function colonnesTriables(): array
    {
        return [
            'type' => 'type',
            'date_debut' => 'date_debut',
            'date_fin' => 'date_fin',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'create'), 403);

        return view('gestion.sessions-soutenance.form', [
            'session' => null,
            'types' => SessionSoutenance::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        $session = SessionSoutenance::create($donnees);

        return redirect()
            ->route('gestion.sessions-soutenance.show', $session->id)
            ->with('succes', 'Session de soutenance créée. Vous pouvez maintenant y déposer les documents.');
    }

    /**
     * Fiche de détail : les deux fichiers de la session, PLUS un second
     * tableau filtrable des PV de soutenance rattachés (voir le docblock de
     * la classe) — mêmes filtres que PvSoutenanceController::requeteListe()
     * (niveau, filière, recherche), mais toujours restreints à CETTE session.
     */
    public function show(Request $request, SessionSoutenance $session): View
    {
        $session->load(['programme', 'listeAttestations', 'creePar']);

        $pvSoutenances = PvSoutenance::query()
            ->where('session_soutenance_id', $session->id)
            ->with(['filiere', 'fichiers'])
            ->when($request->filled('niveau'), fn ($q) => $q->where('niveau', $request->string('niveau')->toString()))
            ->when($request->filled('filiere_id'), fn ($q) => $q->where('filiere_id', $request->integer('filiere_id')))
            ->when($request->filled('recherche'), function ($q) use ($request) {
                $terme = $request->string('recherche');
                $q->where(function ($q) use ($terme) {
                    $q->where('nom', 'like', "%{$terme}%")
                        ->orWhere('prenoms', 'like', "%{$terme}%");
                });
            })
            ->orderBy('nom')
            ->paginate(\App\Support\ParPage::valeur(10))
            ->withQueryString();

        return view('gestion.sessions-soutenance.show', [
            'session' => $session,
            'pvSoutenances' => $pvSoutenances,
            'nombreEtudiants' => PvSoutenance::query()->where('session_soutenance_id', $session->id)->count(),
            'niveaux' => PvSoutenance::NIVEAUX,
            'filieres' => Filiere::query()->orderBy('ordre')->get(),
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function edit(SessionSoutenance $session): View
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'edit'), 403);

        return view('gestion.sessions-soutenance.form', [
            'session' => $session,
            'types' => SessionSoutenance::TYPES,
        ]);
    }

    public function update(Request $request, SessionSoutenance $session): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'edit'), 403);

        $session->update($this->valider($request, $session));

        return redirect()
            ->route('gestion.sessions-soutenance.show', $session->id)
            ->with('succes', 'Session de soutenance modifiée.');
    }

    public function destroy(SessionSoutenance $session): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'delete'), 403);

        $session->delete();
        $this->mettreFichiersALaCorbeille($session);

        return redirect()->route('gestion.sessions-soutenance.index')->with('succes', 'Session de soutenance mise à la corbeille.');
    }

    public function restore(int $session): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'delete'), 403);

        $trouvee = SessionSoutenance::onlyTrashed()->findOrFail($session);
        $trouvee->restore();
        $this->restaurerFichiers($trouvee);

        return back()->with('succes', 'Session de soutenance restaurée.');
    }

    public function forceDestroy(int $session): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'delete_definitif'), 403);

        $trouvee = SessionSoutenance::onlyTrashed()->findOrFail($session);
        $this->supprimerFichiersDefinitivement($trouvee);
        $trouvee->forceDelete();

        return redirect()->route('gestion.sessions-soutenance.index', ['corbeille' => 1])->with('succes', 'Session de soutenance supprimée définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'delete_definitif'), 403);

        $sessions = SessionSoutenance::onlyTrashed()->get();

        foreach ($sessions as $session) {
            $this->supprimerFichiersDefinitivement($session);
            $session->forceDelete();
        }

        return redirect()
            ->route('gestion.sessions-soutenance.index', ['corbeille' => 1])
            ->with('succes', $sessions->count().' session(s) de soutenance supprimée(s) définitivement.');
    }

    /**
     * Mise à la corbeille groupée (sélection multiple sur la liste) —
     * demande explicite du client, même modèle que App\Http\Controllers\
     * ReferentielController::mettreCorbeilleGroupee(). AUCUNE garde "encore
     * utilisé" ici : même comportement que destroy() ci-dessus.
     */
    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $sessions = SessionSoutenance::query()->whereIn('id', $donnees['ids'])->get();

        foreach ($sessions as $session) {
            $session->delete();
            $this->mettreFichiersALaCorbeille($session);
        }

        return redirect()->route('gestion.sessions-soutenance.index')->with('succes', $this->messageGroupe($sessions->count(), 'mise(s) à la corbeille'));
    }

    /** Restauration groupée — pendant de mettreCorbeilleGroupee() ci-dessus pour la corbeille. */
    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $sessions = SessionSoutenance::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($sessions as $session) {
            $session->restore();
            $this->restaurerFichiers($session);
        }

        return back()->with('succes', $this->messageGroupe($sessions->count(), 'restaurée(s)'));
    }

    /** Suppression définitive groupée — même cascade que forceDestroy()/viderCorbeille() ci-dessus. */
    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $sessions = SessionSoutenance::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($sessions as $session) {
            $this->supprimerFichiersDefinitivement($session);
            $session->forceDelete();
        }

        return redirect()
            ->route('gestion.sessions-soutenance.index', ['corbeille' => 1])
            ->with('succes', $this->messageGroupe($sessions->count(), 'supprimée(s) définitivement'));
    }

    /** Message de retour générique des trois actions groupées ci-dessus — même principe que TypeContratController::messageGroupe(). */
    protected function messageGroupe(int $traites, string $action, int $ignores = 0): string
    {
        $message = "{$traites} élément(s) {$action}.";

        if ($ignores > 0) {
            $message .= " {$ignores} ignoré(s).";
        }

        return $message;
    }

    /** Pendant de viderCorbeille() pour App\Console\Commands\PurgerCorbeilles — MÊME cascade, limitée aux sessions corbeillées depuis plus de $jours jours. */
    public function purgerAnciennes(int $jours): array
    {
        $sessions = SessionSoutenance::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($sessions as $session) {
            $this->supprimerFichiersDefinitivement($session);
            $session->forceDelete();
        }

        return ['supprimes' => $sessions->count(), 'ignores' => 0];
    }

    /** Cascade MISE À LA CORBEILLE des deux fichiers — même garde-fou (document déjà à la corbeille ignoré) que PvSoutenanceController::mettreFichiersALaCorbeille(). */
    protected function mettreFichiersALaCorbeille(SessionSoutenance $session): void
    {
        foreach ([$session->programme_document_id, $session->liste_attestations_document_id] as $documentId) {
            if (! $documentId) {
                continue;
            }

            $document = Document::query()->find($documentId);
            if ($document && ! $document->trashed()) {
                $document->delete();
            }
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreFichiersALaCorbeille() ci-dessus. */
    protected function restaurerFichiers(SessionSoutenance $session): void
    {
        foreach ([$session->programme_document_id, $session->liste_attestations_document_id] as $documentId) {
            if ($documentId) {
                Document::onlyTrashed()->find($documentId)?->restore();
            }
        }
    }

    /** Suppression définitive des deux fichiers — utilisé par forceDestroy()/viderCorbeille()/purgerAnciennes() ci-dessus. */
    protected function supprimerFichiersDefinitivement(SessionSoutenance $session): void
    {
        foreach ([$session->programme_document_id, $session->liste_attestations_document_id] as $documentId) {
            if ($documentId) {
                Document::query()->find($documentId)?->delete();
            }
        }
    }

    public function uploaderProgramme(Request $request, SessionSoutenance $session): RedirectResponse
    {
        return $this->uploaderVolet($request, $session, 'programme_document_id', 'PROGRAMME_SOUTENANCE', 'Programme de soutenance');
    }

    public function supprimerProgramme(SessionSoutenance $session): RedirectResponse
    {
        return $this->supprimerVolet($session, 'programme_document_id');
    }

    public function uploaderListeAttestations(Request $request, SessionSoutenance $session): RedirectResponse
    {
        return $this->uploaderVolet($request, $session, 'liste_attestations_document_id', 'LISTE_ATTESTATIONS_SOUTENANCE', 'Liste des attestations');
    }

    public function supprimerListeAttestations(SessionSoutenance $session): RedirectResponse
    {
        return $this->supprimerVolet($session, 'liste_attestations_document_id');
    }

    /**
     * Dépose (ou remplace) le fichier d'UN des deux volets ($colonne) —
     * EXACT MIROIR de App\Http\Controllers\RapportIngriddController::uploaderVolet(),
     * voir son docblock.
     */
    protected function uploaderVolet(Request $request, SessionSoutenance $session, string $colonne, string $codeType, string $libelle): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($session->{$this->relationPour($colonne)});
        if ($reponse) {
            return $reponse;
        }

        $type = TypeDocument::query()->where('code', $codeType)->first();
        abort_if(! $type, 500, "Le type de document \"{$codeType}\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;

        $donnees = $request->validate([
            'fichier' => [
                'required',
                'file',
                'max:'.$tailleMaxKo,
                \App\Support\TypesFichiers::regle($parametres->types_fichiers_autorises),
            ],
        ]);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        $document = Document::create([
            'description' => $libelle.' — '.$session->libelleAffiche(),
            'type_document_id' => $type->id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $session->{$colonne};
        $session->update([
            $colonne => $document->id,
            'created_by' => $session->created_by ?? Auth::id(),
        ]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    protected function supprimerVolet(SessionSoutenance $session, string $colonne): RedirectResponse
    {
        abort_unless(ResourceAccess::can('sessions_soutenance', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($session->{$this->relationPour($colonne)});
        if ($reponse) {
            return $reponse;
        }

        if ($session->{$colonne}) {
            Document::query()->find($session->{$colonne})?->delete();
            $session->update([$colonne => null]);
        }

        return back()->with('succes', 'Fichier retiré. La case reste disponible pour un nouveau dépôt.');
    }

    /** Nom de la relation Eloquent correspondant à cette colonne — pour refuserSiVerrouille() sans requête supplémentaire. */
    protected function relationPour(string $colonne): string
    {
        return $colonne === 'programme_document_id' ? 'programme' : 'listeAttestations';
    }

    /**
     * @return array<string, mixed>
     */
    protected function valider(Request $request, ?SessionSoutenance $session = null): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(array_keys(SessionSoutenance::TYPES))],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date', 'after_or_equal:date_debut'],
        ]);
    }
}
