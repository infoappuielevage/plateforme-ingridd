<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Document;
use App\Models\Filiere;
use App\Models\Niveau;
use App\Models\Parametre;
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
 * StatistiqueIngriddController pour le contexte général) — cinquième et
 * dernier volet : la gestion des syllabus. Chaque App\Models\Programme
 * (niveau + filière, voir App\Http\Controllers\ProgrammeController) a SA
 * PROPRE liste de modules (App\Models\ProgrammeModule), chaque module son
 * syllabus — demande explicite du client ("chaque filière et chaque niveau
 * aura sa liste de module et chaque module son syllabus... si un jour
 * d'autre filière s'ajoute on puisse les intégrer avec la liste de leur
 * module").
 *
 * Droit SÉPARÉ de 'curricula' (décision explicite du client, confirmée via
 * question de clarification : "un droit séparé par sous-section") : un rôle
 * "chargé de cours" peut ainsi recevoir UNIQUEMENT ce droit, pour gérer la
 * liste des modules/leurs syllabus, SANS pouvoir créer/modifier un programme
 * lui-même (niveau_id/filiere_id/libellé — réservé à 'curricula', voir
 * ProgrammeController) ni déposer de curriculum. La création d'un NOUVEAU
 * programme (ex. une filière qui vient de s'ajouter) reste donc un geste
 * Curricula — un administrateur crée le programme, puis le chargé de cours
 * (droit 'syllabus' uniquement) y ajoute la liste des modules.
 *
 * Contrairement aux "cases" fixes des autres volets Document INGRIDD, la
 * liste de modules est OUVERTE : un vrai CRUD (store/update/destroy/restore/
 * forceDestroy), voir le docblock de la migration
 * 2026_10_29_000008_create_programme_modules_table.php.
 */
class SyllabusController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    public function __construct()
    {
        abort_unless(ResourceAccess::can('syllabus', 'view'), 403);
    }

    /**
     * Liste des programmes (non corbeillés) — simple point d'entrée pour
     * choisir celui dont on veut gérer les modules. Filtres (niveau, filière,
     * recherche sur le libellé) — demande explicite du client ("ajoute
     * d'autre filtres... pour faciliter les recherches") : liste restant de
     * taille bornée (un programme par combinaison niveau/filière), donc pas
     * de pagination ni de tri par colonne ici, juste ces filtres.
     */
    public function index(Request $request): View
    {
        $niveauFiltre = $request->integer('niveau_id') ?: null;
        $filiereFiltre = $request->integer('filiere_id') ?: null;
        $recherche = trim((string) $request->string('recherche'));

        $programmes = Programme::query()
            ->with(['niveau', 'filiere'])
            ->withCount([
                'modules',
                'modules as modules_avec_syllabus_count' => fn ($q) => $q->whereNotNull('syllabus_document_id'),
            ])
            ->when($niveauFiltre, fn ($q) => $q->where('niveau_id', $niveauFiltre))
            ->when($filiereFiltre, fn ($q) => $q->where('filiere_id', $filiereFiltre))
            ->orderBy('ordre')
            ->get()
            ->filter(function (Programme $programme) use ($recherche) {
                return $recherche === '' || str_contains(
                    \Illuminate\Support\Str::lower($programme->libelleAffiche()),
                    \Illuminate\Support\Str::lower($recherche)
                );
            })
            ->sortBy(fn (Programme $programme) => $programme->libelleAffiche())
            ->values();

        return view('gestion.syllabus.index', [
            'programmes' => $programmes,
            'niveauFiltre' => $niveauFiltre,
            'filiereFiltre' => $filiereFiltre,
            'recherche' => $recherche,
            'niveaux' => Niveau::query()->orderBy('ordre')->get(),
            'filieres' => Filiere::query()->orderBy('ordre')->get(),
        ]);
    }

    /**
     * Modules d'UN programme — filtres (recherche sur le code/libellé, état
     * du syllabus) ET tri cliquable sur les colonnes (code/module/ordre/
     * actif) — même demande explicite du client, appliqués ici en plus du
     * filtre "corbeille" déjà existant.
     */
    public function show(Request $request, Programme $programme): View
    {
        $corbeille = $request->boolean('corbeille');
        $syllabusFiltre = $request->string('syllabus')->toString();
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'ordre', 'asc');

        $requeteModules = $programme->modules()
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($syllabusFiltre === 'depose', fn ($q) => $q->whereNotNull('syllabus_document_id'))
            ->when($syllabusFiltre === 'vide', fn ($q) => $q->whereNull('syllabus_document_id'))
            ->when($recherche !== '', function ($q) use ($recherche) {
                $q->where(function ($sousRequete) use ($recherche) {
                    $sousRequete->where('libelle', 'like', "%{$recherche}%")
                        ->orWhere('code', 'like', "%{$recherche}%");
                });
            })
            ->with('syllabus');
        // $requeteModules reste un HasMany (Relation) après ces ->when()/
        // ->with() — Relation::__call() renvoie $this (la Relation) plutôt
        // que le Builder sous-jacent dès que la méthode forwardée retourne
        // ce même Builder, pour permettre un chaînage fluide. appliquerTri()
        // exige explicitement un Illuminate\Database\Eloquent\Builder (voir
        // ListeTriable::appliquerTri()) : ->getQuery() expose ce Builder
        // Eloquent sous-jacent (PAS le Illuminate\Database\Query\Builder SQL
        // — Relation::$query est bien typé Eloquent\Builder), identique à
        // celui que $requeteModules->get() utilisera ensuite (même
        // référence d'objet), donc orderBy() appliqué ici s'applique aussi
        // au get() plus bas.
        $this->appliquerTri($requeteModules->getQuery(), $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        $modules = $requeteModules->get();

        return view('gestion.syllabus.show', [
            'programme' => $programme,
            'modules' => $modules,
            'corbeille' => $corbeille,
            'syllabusFiltre' => $syllabusFiltre,
            'recherche' => $recherche,
            'corbeillePeutEtreVidee' => $corbeille && ProgrammeModule::onlyTrashed()->where('programme_id', $programme->id)->exists(),
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** @return array<string, string> */
    protected function colonnesTriables(): array
    {
        return [
            'code' => 'code',
            'libelle' => 'libelle',
            'ordre' => 'ordre',
            'actif' => 'actif',
        ];
    }

    public function store(Request $request, Programme $programme): RedirectResponse
    {
        abort_unless(ResourceAccess::can('syllabus', 'create'), 403);

        $donnees = $this->valider($request, $programme, null);
        $donnees['programme_id'] = $programme->id;
        $donnees['created_by'] = Auth::id();

        ProgrammeModule::create($donnees);

        return redirect()->route('gestion.syllabus.show', $programme)->with('succes', 'Module ajouté.');
    }

    public function update(Request $request, Programme $programme, ProgrammeModule $module): RedirectResponse
    {
        abort_unless(ResourceAccess::can('syllabus', 'edit'), 403);
        abort_if($module->programme_id !== $programme->id, 404);

        $module->update($this->valider($request, $programme, $module));

        return redirect()->route('gestion.syllabus.show', $programme)->with('succes', 'Module modifié.');
    }

    public function destroy(Programme $programme, ProgrammeModule $module): RedirectResponse
    {
        abort_unless(ResourceAccess::can('syllabus', 'delete'), 403);
        abort_if($module->programme_id !== $programme->id, 404);

        $module->delete();
        $this->mettreFichierALaCorbeille($module);

        return back()->with('succes', 'Module mis à la corbeille.');
    }

    public function restore(Programme $programme, int $module): RedirectResponse
    {
        abort_unless(ResourceAccess::can('syllabus', 'delete'), 403);

        $trouve = ProgrammeModule::onlyTrashed()->where('programme_id', $programme->id)->findOrFail($module);
        $trouve->restore();

        if ($trouve->syllabus_document_id) {
            Document::onlyTrashed()->find($trouve->syllabus_document_id)?->restore();
        }

        return back()->with('succes', 'Module restauré.');
    }

    public function forceDestroy(Programme $programme, int $module): RedirectResponse
    {
        abort_unless(ResourceAccess::can('syllabus', 'delete_definitif'), 403);

        $trouve = ProgrammeModule::onlyTrashed()->where('programme_id', $programme->id)->findOrFail($module);

        if ($trouve->syllabus_document_id) {
            Document::query()->find($trouve->syllabus_document_id)?->delete();
        }

        $trouve->forceDelete();

        return redirect()->route('gestion.syllabus.show', ['programme' => $programme, 'corbeille' => 1])->with('succes', 'Module supprimé définitivement.');
    }

    /** "Vider la corbeille" — limité aux modules DE CE PROGRAMME (contrairement à App\Support\CorbeillesGlobales, qui ne couvre pas ce volet nested — voir son docblock). */
    public function viderCorbeille(Programme $programme): RedirectResponse
    {
        abort_unless(ResourceAccess::can('syllabus', 'delete_definitif'), 403);

        $modules = ProgrammeModule::onlyTrashed()->where('programme_id', $programme->id)->get();

        foreach ($modules as $module) {
            if ($module->syllabus_document_id) {
                Document::query()->find($module->syllabus_document_id)?->delete();
            }

            $module->forceDelete();
        }

        return redirect()
            ->route('gestion.syllabus.show', ['programme' => $programme, 'corbeille' => 1])
            ->with('succes', $modules->count().' module(s) supprimé(s) définitivement.');
    }

    /**
     * Mise à la corbeille groupée (sélection multiple sur la liste des
     * modules d'UN programme) — demande explicite du client, même modèle
     * que App\Http\Controllers\ReferentielController::mettreCorbeilleGroupee().
     * AUCUNE garde "encore utilisé" ici : même comportement que destroy()
     * ci-dessus. Requête bornée à `programme_id` (comme restore()/
     * forceDestroy() ci-dessus) : des ids d'un AUTRE programme ne peuvent
     * jamais être touchés depuis cet écran.
     */
    public function mettreCorbeilleGroupee(Request $request, Programme $programme): RedirectResponse
    {
        abort_unless(ResourceAccess::can('syllabus', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $modules = ProgrammeModule::query()->where('programme_id', $programme->id)->whereIn('id', $donnees['ids'])->get();

        foreach ($modules as $module) {
            $module->delete();
            $this->mettreFichierALaCorbeille($module);
        }

        return redirect()->route('gestion.syllabus.show', $programme)->with('succes', $this->messageGroupe($modules->count(), 'mis(e)(s) à la corbeille'));
    }

    /** Restauration groupée — pendant de mettreCorbeilleGroupee() ci-dessus pour la corbeille. */
    public function restaurerGroupe(Request $request, Programme $programme): RedirectResponse
    {
        abort_unless(ResourceAccess::can('syllabus', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $modules = ProgrammeModule::onlyTrashed()->where('programme_id', $programme->id)->whereIn('id', $donnees['ids'])->get();

        foreach ($modules as $module) {
            $module->restore();

            if ($module->syllabus_document_id) {
                Document::onlyTrashed()->find($module->syllabus_document_id)?->restore();
            }
        }

        return redirect()
            ->route('gestion.syllabus.show', ['programme' => $programme, 'corbeille' => 1])
            ->with('succes', $this->messageGroupe($modules->count(), 'restauré(e)(s)'));
    }

    /** Suppression définitive groupée — même cascade que forceDestroy()/viderCorbeille() ci-dessus. */
    public function forceDestroyGroupe(Request $request, Programme $programme): RedirectResponse
    {
        abort_unless(ResourceAccess::can('syllabus', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $modules = ProgrammeModule::onlyTrashed()->where('programme_id', $programme->id)->whereIn('id', $donnees['ids'])->get();

        foreach ($modules as $module) {
            if ($module->syllabus_document_id) {
                Document::query()->find($module->syllabus_document_id)?->delete();
            }

            $module->forceDelete();
        }

        return redirect()
            ->route('gestion.syllabus.show', ['programme' => $programme, 'corbeille' => 1])
            ->with('succes', $this->messageGroupe($modules->count(), 'supprimé(e)(s) définitivement'));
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

    /**
     * Pendant de viderCorbeille() pour App\Console\Commands\PurgerCorbeilles
     * — contrairement à viderCorbeille() ci-dessus, balaie TOUS les
     * programmes (pas de notion d'URL pour une purge planifiée, voir le
     * docblock de PurgerCorbeilles).
     */
    public function purgerAnciennes(int $jours): array
    {
        $modules = ProgrammeModule::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($modules as $module) {
            if ($module->syllabus_document_id) {
                Document::query()->find($module->syllabus_document_id)?->delete();
            }

            $module->forceDelete();
        }

        return ['supprimes' => $modules->count(), 'ignores' => 0];
    }

    /** Dépose (ou remplace) le syllabus de ce module — même principe que ProgrammeController::uploaderCurriculum(). */
    public function uploaderFichier(Request $request, Programme $programme, ProgrammeModule $module): RedirectResponse
    {
        abort_unless(ResourceAccess::can('syllabus', 'edit'), 403);
        abort_if($module->programme_id !== $programme->id, 404);

        $reponse = $this->refuserSiVerrouille($module->syllabus);
        if ($reponse) {
            return $reponse;
        }

        $type = TypeDocument::query()->where('code', 'SYLLABUS_FILIERES')->first();
        abort_if(! $type, 500, "Le type de document \"SYLLABUS_FILIERES\" est introuvable — contactez l'administrateur.");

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
            'description' => 'Syllabus — '.$programme->libelleAffiche().' — '.$module->libelle,
            'type_document_id' => $type->id,
            'filiere_id' => $programme->filiere_id,
            'niveau_id' => $programme->niveau_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $module->syllabus_document_id;
        $module->update(['syllabus_document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Syllabus déposé.');
    }

    public function supprimerFichier(Programme $programme, ProgrammeModule $module): RedirectResponse
    {
        abort_unless(ResourceAccess::can('syllabus', 'delete'), 403);
        abort_if($module->programme_id !== $programme->id, 404);

        $reponse = $this->refuserSiVerrouille($module->syllabus);
        if ($reponse) {
            return $reponse;
        }

        if ($module->syllabus_document_id) {
            Document::query()->find($module->syllabus_document_id)?->delete();
            $module->update(['syllabus_document_id' => null]);
        }

        return back()->with('succes', 'Syllabus retiré.');
    }

    /** Cascade MISE À LA CORBEILLE sur le syllabus déjà déposé — même principe que ProgrammeController::mettreFichiersALaCorbeille(). */
    protected function mettreFichierALaCorbeille(ProgrammeModule $module): void
    {
        if (! $module->syllabus_document_id) {
            return;
        }

        $document = Document::query()->find($module->syllabus_document_id);
        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, Programme $programme, ?ProgrammeModule $module): array
    {
        $donnees = $request->validate([
            'code' => ['nullable', 'string', 'max:50'],
            'libelle' => [
                'required', 'string', 'max:150',
                Rule::unique('programme_modules', 'libelle')
                    ->where(fn ($q) => $q->where('programme_id', $programme->id))
                    ->ignore($module?->id),
            ],
            'ordre' => ['required', 'integer', 'min:0'],
        ], [
            'libelle.unique' => 'Un module porte déjà ce libellé pour ce programme.',
        ]);

        $donnees['actif'] = $request->boolean('actif');

        return $donnees;
    }
}
