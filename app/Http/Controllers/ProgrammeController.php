<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Document;
use App\Models\Filiere;
use App\Models\Niveau;
use App\Models\Programme;
use App\Models\ProgrammeModule;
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
 * StatistiqueIngriddController pour le contexte général) — quatrième volet :
 * la gestion des curricula. Un "programme" (App\Models\Programme) = la
 * combinaison d'UN niveau ET d'UNE filière, CRÉÉE EXPLICITEMENT par
 * l'administration (demande confirmée par le client lors d'une question de
 * clarification) — voir le docblock de la migration
 * 2026_10_29_000007_create_programmes_table.php.
 *
 * `niveau_id`/`filiere_id` ne sont JAMAIS modifiables après création (même
 * principe que `code` sur App\Http\Controllers\TypePieceEtudiantController) :
 * les changer reviendrait à transformer un programme en un autre, ce qui n'a
 * pas de sens une fois un curriculum/des modules déjà rattachés — seuls
 * libellé/ordre/actif restent modifiables, voir valider() ci-dessous.
 *
 * Mise à la corbeille d'un programme : CASCADE sur son curriculum ET sur
 * TOUS ses modules (et leurs syllabus) plutôt qu'un blocage pur — demande du
 * client ("cascade incohérente" déjà corrigée ailleurs, voir le docblock de
 * ReunionController) : un programme retiré par erreur doit pouvoir être
 * restauré avec TOUT son contenu, pas juste débloqué un par un.
 */
class ProgrammeController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('curricula', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');
        // Filtres — demande explicite du client ("ajoute d'autre filtres...
        // pour faciliter les recherches") : par niveau, par filière, par état
        // (actif/inactif), par état du curriculum (déposé/vide) et une
        // recherche libre sur le libellé — même principe que les filtres déjà
        // ajoutés sur les autres écrans (voir App\Http\Controllers\
        // CourrierArriveeController::index()/ClassementMesriController::index()).
        $niveauFiltre = $request->integer('niveau_id') ?: null;
        $filiereFiltre = $request->integer('filiere_id') ?: null;
        $actifFiltre = $request->string('actif')->toString();
        $curriculumFiltre = $request->string('curriculum')->toString();
        $recherche = trim((string) $request->string('recherche'));

        $colonnesTriables = $this->colonnesTriables();
        $triResolu = $this->resoudreTri($request, $colonnesTriables, 'ordre', 'asc');

        $requete = Programme::query()
            ->with(['niveau', 'filiere', 'curriculum'])
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($niveauFiltre, fn ($q) => $q->where('niveau_id', $niveauFiltre))
            ->when($filiereFiltre, fn ($q) => $q->where('filiere_id', $filiereFiltre))
            ->when($actifFiltre === '1', fn ($q) => $q->where('actif', true))
            ->when($actifFiltre === '0', fn ($q) => $q->where('actif', false))
            ->when($curriculumFiltre === 'depose', fn ($q) => $q->whereNotNull('curriculum_document_id'))
            ->when($curriculumFiltre === 'vide', fn ($q) => $q->whereNull('curriculum_document_id'))
            ->when($recherche !== '', fn ($q) => $q->where('libelle', 'like', "%{$recherche}%"));
        $this->appliquerTri($requete, $colonnesTriables, $triResolu);

        $programmes = $requete->paginate(\App\Support\ParPage::valeur(10))->withQueryString();

        return view('gestion.curricula.index', [
            'programmes' => $programmes,
            'corbeille' => $corbeille,
            'niveauFiltre' => $niveauFiltre,
            'filiereFiltre' => $filiereFiltre,
            'actifFiltre' => $actifFiltre,
            'curriculumFiltre' => $curriculumFiltre,
            'recherche' => $recherche,
            'niveaux' => Niveau::query()->orderBy('ordre')->get(),
            'filieres' => Filiere::query()->orderBy('ordre')->get(),
            'corbeillePeutEtreVidee' => $corbeille && Programme::onlyTrashed()->exists(),
            'tailleMaxMo' => \App\Models\Parametre::actuel()->taille_max_document_mo,
            'triActuel' => $triResolu[0],
            'directionActuelle' => $triResolu[1],
        ]);
    }

    /** @return array<string, string|\Closure> */
    protected function colonnesTriables(): array
    {
        return [
            'niveau' => fn ($query, string $direction) => $query->orderBy(
                Niveau::select('libelle')->whereColumn('niveaux.id', 'programmes.niveau_id'),
                $direction
            ),
            'filiere' => fn ($query, string $direction) => $query->orderBy(
                Filiere::select('libelle')->whereColumn('filieres.id', 'programmes.filiere_id'),
                $direction
            ),
            'ordre' => 'ordre',
            'actif' => 'actif',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('curricula', 'create'), 403);

        return view('gestion.curricula.form', [
            'programme' => null,
            'niveaux' => Niveau::query()->where('actif', true)->orderBy('ordre')->get(),
            'filieres' => Filiere::query()->where('actif', true)->orderBy('ordre')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('curricula', 'create'), 403);

        $donnees = $this->valider($request, null);
        $donnees['created_by'] = Auth::id();

        $programme = Programme::create($donnees);

        return redirect()
            ->route('gestion.curricula.index')
            ->with('succes', 'Programme ajouté : '.$programme->libelleAffiche().'.');
    }

    public function edit(Programme $programme): View
    {
        abort_unless(ResourceAccess::can('curricula', 'edit'), 403);

        return view('gestion.curricula.form', [
            'programme' => $programme,
            'niveaux' => Niveau::query()->where('actif', true)->orderBy('ordre')->get(),
            'filieres' => Filiere::query()->where('actif', true)->orderBy('ordre')->get(),
        ]);
    }

    public function update(Request $request, Programme $programme): RedirectResponse
    {
        abort_unless(ResourceAccess::can('curricula', 'edit'), 403);

        $programme->update($this->valider($request, $programme));

        return redirect()->route('gestion.curricula.index')->with('succes', 'Programme modifié.');
    }

    public function destroy(Programme $programme): RedirectResponse
    {
        abort_unless(ResourceAccess::can('curricula', 'delete'), 403);

        $programme->delete();
        $this->mettreFichiersALaCorbeille($programme);

        return back()->with('succes', 'Programme mis à la corbeille.');
    }

    public function restore(int $programme): RedirectResponse
    {
        abort_unless(ResourceAccess::can('curricula', 'delete'), 403);

        $trouve = Programme::onlyTrashed()->findOrFail($programme);
        $trouve->restore();
        $this->restaurerFichiers($trouve);

        return back()->with('succes', 'Programme restauré.');
    }

    public function forceDestroy(int $programme): RedirectResponse
    {
        abort_unless(ResourceAccess::can('curricula', 'delete_definitif'), 403);

        $trouve = Programme::onlyTrashed()->findOrFail($programme);
        $this->supprimerFichiers($trouve);
        $trouve->forceDelete();

        return redirect()->route('gestion.curricula.index', ['corbeille' => 1])->with('succes', 'Programme supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('curricula', 'delete_definitif'), 403);

        $programmes = Programme::onlyTrashed()->get();

        foreach ($programmes as $programme) {
            $this->supprimerFichiers($programme);
            $programme->forceDelete();
        }

        return redirect()
            ->route('gestion.curricula.index', ['corbeille' => 1])
            ->with('succes', $programmes->count().' programme(s) supprimé(s) définitivement.');
    }

    /**
     * Mise à la corbeille groupée (sélection multiple sur la liste) —
     * demande explicite du client, même modèle que App\Http\Controllers\
     * ReferentielController::mettreCorbeilleGroupee(). AUCUNE garde "encore
     * utilisé" ici : même comportement que destroy() ci-dessus (cascade sur
     * le curriculum et tous les modules/syllabus).
     */
    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('curricula', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $programmes = Programme::query()->whereIn('id', $donnees['ids'])->get();

        foreach ($programmes as $programme) {
            $programme->delete();
            $this->mettreFichiersALaCorbeille($programme);
        }

        return redirect()->route('gestion.curricula.index')->with('succes', $this->messageGroupe($programmes->count(), 'mis(e)(s) à la corbeille'));
    }

    /** Restauration groupée — pendant de mettreCorbeilleGroupee() ci-dessus pour la corbeille. */
    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('curricula', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $programmes = Programme::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($programmes as $programme) {
            $programme->restore();
            $this->restaurerFichiers($programme);
        }

        return back()->with('succes', $this->messageGroupe($programmes->count(), 'restauré(e)(s)'));
    }

    /** Suppression définitive groupée — même cascade que forceDestroy()/viderCorbeille() ci-dessus. */
    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('curricula', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $programmes = Programme::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($programmes as $programme) {
            $this->supprimerFichiers($programme);
            $programme->forceDelete();
        }

        return redirect()
            ->route('gestion.curricula.index', ['corbeille' => 1])
            ->with('succes', $this->messageGroupe($programmes->count(), 'supprimé(e)(s) définitivement'));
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

    /** Pendant de viderCorbeille() pour App\Console\Commands\PurgerCorbeilles. */
    public function purgerAnciennes(int $jours): array
    {
        $programmes = Programme::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($programmes as $programme) {
            $this->supprimerFichiers($programme);
            $programme->forceDelete();
        }

        return ['supprimes' => $programmes->count(), 'ignores' => 0];
    }

    /** Dépose (ou remplace) le curriculum de ce programme — UN SEUL fichier, directement sur `curriculum_document_id` (pas de table de "cases" séparée). */
    public function uploaderCurriculum(Request $request, Programme $programme): RedirectResponse
    {
        abort_unless(ResourceAccess::can('curricula', 'edit'), 403);

        $reponse = $this->refuserSiVerrouille($programme->curriculum);
        if ($reponse) {
            return $reponse;
        }

        $type = TypeDocument::query()->where('code', 'CURRICULUM')->first();
        abort_if(! $type, 500, "Le type de document \"CURRICULUM\" est introuvable — contactez l'administrateur.");

        $parametres = \App\Models\Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;

        $donnees = $request->validate([
            'fichier' => [
                'required',
                'file',
                'max:'.$tailleMaxKo,
                \App\Support\TypesFichiers::regle($parametres->types_fichiers_autorises),
            ],
        ]);

        $programme->loadMissing(['niveau', 'filiere']);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        $document = Document::create([
            'description' => 'Curriculum — '.$programme->libelleAffiche(),
            'type_document_id' => $type->id,
            'filiere_id' => $programme->filiere_id,
            'niveau_id' => $programme->niveau_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $programme->curriculum_document_id;
        $programme->update(['curriculum_document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Curriculum déposé.');
    }

    public function supprimerCurriculum(Programme $programme): RedirectResponse
    {
        abort_unless(ResourceAccess::can('curricula', 'delete'), 403);

        $reponse = $this->refuserSiVerrouille($programme->curriculum);
        if ($reponse) {
            return $reponse;
        }

        if ($programme->curriculum_document_id) {
            Document::query()->find($programme->curriculum_document_id)?->delete();
            $programme->update(['curriculum_document_id' => null]);
        }

        return back()->with('succes', 'Curriculum retiré.');
    }

    /**
     * Cascade MISE À LA CORBEILLE — demande explicite du client ("cascade
     * incohérente", voir le docblock de la classe) : le curriculum ET tous
     * les modules de ce programme (avec leurs syllabus) suivent le programme
     * à la corbeille.
     */
    protected function mettreFichiersALaCorbeille(Programme $programme): void
    {
        if ($programme->curriculum_document_id) {
            $document = Document::query()->find($programme->curriculum_document_id);
            if ($document && ! $document->trashed()) {
                $document->delete();
            }
        }

        $programme->loadMissing('modules');
        foreach ($programme->modules as $module) {
            if ($module->syllabus_document_id) {
                $document = Document::query()->find($module->syllabus_document_id);
                if ($document && ! $document->trashed()) {
                    $document->delete();
                }
            }

            $module->delete();
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreFichiersALaCorbeille() ci-dessus. */
    protected function restaurerFichiers(Programme $programme): void
    {
        if ($programme->curriculum_document_id) {
            Document::onlyTrashed()->find($programme->curriculum_document_id)?->restore();
        }

        ProgrammeModule::onlyTrashed()->where('programme_id', $programme->id)->get()->each(function (ProgrammeModule $module) {
            $module->restore();

            if ($module->syllabus_document_id) {
                Document::onlyTrashed()->find($module->syllabus_document_id)?->restore();
            }
        });
    }

    /** Suppression définitive : met aussi À LA CORBEILLE (jamais supprimé physiquement, même principe que PvSoutenanceController::forceDestroy()) chaque document encore attaché, y compris ceux des modules — la cascade SQL (cascadeOnDelete sur programme_modules.programme_id) supprime ensuite les lignes de module elles-mêmes. */
    protected function supprimerFichiers(Programme $programme): void
    {
        if ($programme->curriculum_document_id) {
            Document::query()->find($programme->curriculum_document_id)?->delete();
        }

        ProgrammeModule::withTrashed()->where('programme_id', $programme->id)->get()->each(function (ProgrammeModule $module) {
            if ($module->syllabus_document_id) {
                Document::query()->find($module->syllabus_document_id)?->delete();
            }
        });
    }

    /**
     * @return array<string, mixed>
     *
     * Unicité (niveau_id, filiere_id) revalidée ici via Rule::unique() avec
     * une clause ->where() — même principe que PvSoutenanceController::
     * valider() pour numero_ordre_registre (unique PAR niveau) : la
     * contrainte réelle porte sur la PAIRE, pas sur une seule colonne.
     */
    protected function valider(Request $request, ?Programme $programme): array
    {
        $donnees = $request->validate([
            'niveau_id' => [
                $programme ? 'nullable' : 'required',
                Rule::exists('niveaux', 'id'),
                Rule::unique('programmes', 'niveau_id')
                    ->where(fn ($q) => $q->where('filiere_id', $request->input('filiere_id')))
                    ->ignore($programme?->id),
            ],
            'filiere_id' => [
                $programme ? 'nullable' : 'required',
                Rule::exists('filieres', 'id'),
            ],
            'libelle' => ['nullable', 'string', 'max:150'],
            'ordre' => ['required', 'integer', 'min:0'],
        ], [
            'niveau_id.unique' => 'Un programme existe déjà pour cette combinaison niveau/filière.',
        ]);

        $donnees['actif'] = $request->boolean('actif');

        if ($programme) {
            // niveau_id/filiere_id ne se modifient jamais après création —
            // voir le docblock de la classe.
            unset($donnees['niveau_id'], $donnees['filiere_id']);
        } else {
            $donnees['niveau_id'] = (int) $donnees['niveau_id'];
            $donnees['filiere_id'] = (int) $donnees['filiere_id'];
        }

        return $donnees;
    }
}
