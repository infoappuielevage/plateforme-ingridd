<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\AnneeAcademique;
use App\Models\Conseil;
use App\Models\ConseilFichier;
use App\Models\Document;
use App\Models\Parametre;
use App\Models\TypeDocument;
use App\Support\FichiersExcel;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Document INGRIDD" (voir le docblock de App\Http\Controllers\
 * StatistiqueIngriddController pour le contexte général), sixième et
 * septième volets : Conseil scientifique et Conseil d'établissement —
 * demande explicite du client, "on a la gestion du conseil scientifique et
 * la gestion du conseil d'établissement. pour les deux, il y'a au moins
 * deux conseils au minimum par année académique" (purement informatif sur
 * le NOMBRE — choix explicite du client, voir DEFINITIONS/aucune
 * limite/alerte codée ici : l'écran accepte autant de conseils que
 * nécessaire par année, sans minimum imposé).
 *
 * MIROIR de App\Http\Controllers\ReunionController ("comme les réunions" —
 * choix explicite du client) : chaque conseil = une date + une année
 * académique + une description + UN rapport (case fixe unique) + des
 * pièces jointes en nombre libre. SEULE différence structurelle : pas de
 * "type de conseil" (pas d'équivalent à sous_type_document_id, un conseil
 * n'a rien à préciser au-delà de sa date/description).
 *
 * UN SEUL contrôleur pour les deux volets (comme App\Http\Controllers\
 * ReferentielController pour filières/niveaux/années académiques/grades) :
 * "Conseil scientifique" et "Conseil d'établissement" partagent EXACTEMENT
 * la même forme (voir App\Models\Conseil, colonne `type` discriminante) — un
 * contrôleur dédié par volet dupliquerait ~600 lignes identiques. DEFINITIONS
 * ci-dessous est le seul endroit à modifier pour changer le comportement
 * d'un des deux volets. CHACUN garde néanmoins son PROPRE droit
 * App\Support\ResourceAccess (décision déjà actée pour les cinq premiers
 * volets de Document INGRIDD, "un droit séparé par sous-section") : pas de
 * __construct() ici (contrairement aux autres contrôleurs dédiés) — MÊME
 * RAISON que ReferentielController (le type/référentiel est un paramètre de
 * route, indisponible proprement dans un constructeur), chaque méthode
 * vérifie donc elle-même le droit du volet concerné via definition().
 */
class ConseilController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    /**
     * @var array<string, array{type: string, cle: string, singulier: string, pluriel: string, code_type_document: string}>
     */
    protected const DEFINITIONS = [
        'scientifique' => [
            'type' => Conseil::TYPE_SCIENTIFIQUE,
            'cle' => 'conseil_scientifique',
            'singulier' => 'conseil scientifique',
            'pluriel' => 'Conseils scientifiques',
            'code_type_document' => 'CONSEIL_SCIENTIFIQUE',
        ],
        'etablissement' => [
            'type' => Conseil::TYPE_ETABLISSEMENT,
            'cle' => 'conseil_etablissement',
            'singulier' => "conseil d'établissement",
            'pluriel' => "Conseils d'établissement",
            'code_type_document' => 'CONSEIL_ETABLISSEMENT',
        ],
    ];

    public function index(Request $request, string $typeConseil): View
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'view'), 403);

        $corbeille = $request->boolean('corbeille');

        $anneesAcademiques = AnneeAcademique::query()->orderByDesc('libelle')->get();
        $anneeActifId = $this->ongletAnneeValide($request, $anneesAcademiques);

        $conseils = $this->requeteListe($request, $definition, $corbeille, $anneeActifId)->paginate(8)->withQueryString();

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'date_conseil', 'desc');

        return view('gestion.conseils.index', [
            'typeConseil' => $typeConseil,
            'definition' => $definition,
            'conseils' => $conseils,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && Conseil::query()->duType($definition['type'])->onlyTrashed()->exists(),
            'anneesAcademiques' => $anneesAcademiques,
            'anneeActifId' => $anneeActifId,
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    /** Export Excel (.xlsx) de la liste — même principe que les autres écrans dédiés. */
    public function export(Request $request, string $typeConseil): StreamedResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'view'), 403);

        $corbeille = $request->boolean('corbeille');
        $anneeActifId = $this->ongletAnneeValide($request, AnneeAcademique::query()->orderByDesc('libelle')->get());
        $conseils = $this->requeteListe($request, $definition, $corbeille, $anneeActifId)->get();

        $lignes = $conseils->map(fn (Conseil $conseil) => [
            $conseil->date_conseil?->format('d/m/Y'),
            $conseil->anneeAcademique?->libelle,
            $conseil->description,
        ]);

        return FichiersExcel::exporter(
            \Illuminate\Support\Str::slug($definition['pluriel']).'-'.now()->format('Y-m-d').'.xlsx',
            ['Date', 'Année académique', 'Description'],
            $lignes
        );
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Conseil> */
    protected function requeteListe(Request $request, array $definition, bool $corbeille, ?int $anneeActifId): \Illuminate\Database\Eloquent\Builder
    {
        $query = Conseil::query()
            ->duType($definition['type'])
            ->with(['anneeAcademique', 'fichiers'])
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeActifId !== null, fn ($q) => $q->where('annee_academique_id', $anneeActifId))
            ->when($request->filled('recherche'), function ($q) use ($request) {
                $terme = $request->string('recherche');
                $q->where('description', 'like', "%{$terme}%");
            });

        $this->appliquerTri($query, $this->colonnesTriables(), $this->resoudreTri($request, $this->colonnesTriables(), 'date_conseil', 'desc'));

        return $query;
    }

    /** @return array<string, string|\Closure> */
    protected function colonnesTriables(): array
    {
        return [
            'date_conseil' => 'date_conseil',
            'annee_academique' => fn ($query, string $direction) => $query->orderBy(
                AnneeAcademique::select('libelle')->whereColumn('annees_academiques.id', 'conseils.annee_academique_id'),
                $direction
            ),
            'description' => 'description',
            'fichiers_deposes' => function ($query, string $direction) {
                $query->withCount(['fichiers as fichiers_deposes_count' => fn ($q) => $q->whereNotNull('document_id')])
                    ->orderBy('fichiers_deposes_count', $direction);
            },
        ];
    }

    /** MIROIR de ReunionController::ongletAnneeValide() — voir son docblock. */
    protected function ongletAnneeValide(Request $request, $anneesAcademiques): ?int
    {
        $id = $request->integer('annee_academique_id');

        return $id !== 0 && $anneesAcademiques->contains('id', $id) ? $id : null;
    }

    public function create(string $typeConseil): View
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'create'), 403);

        return view('gestion.conseils.form', [
            'typeConseil' => $typeConseil,
            'definition' => $definition,
            'conseil' => null,
            'anneesAcademiques' => AnneeAcademique::query()->where('actif', true)->orderByDesc('libelle')->get(),
        ]);
    }

    public function store(Request $request, string $typeConseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['type'] = $definition['type'];
        $donnees['created_by'] = Auth::id();

        $conseil = DB::transaction(function () use ($donnees) {
            $conseil = Conseil::create($donnees);
            $this->creerCasesVides($conseil);

            return $conseil;
        });

        return redirect()
            ->route('gestion.conseils.show', ['typeConseil' => $typeConseil, 'conseil' => $conseil->id])
            ->with('succes', ucfirst($definition['singulier']).' créé(e). Vous pouvez maintenant y déposer le rapport et d\'éventuelles pièces jointes.');
    }

    public function show(string $typeConseil, Conseil $conseil): View
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'view'), 403);
        $this->verifierType($conseil, $definition);

        $conseil->load(['anneeAcademique', 'creePar', 'fichiers.document']);

        $rapport = $conseil->fichiers->firstWhere('role', ConseilFichier::ROLE_RAPPORT);

        $piecesJointes = $conseil->fichiers
            ->where('role', ConseilFichier::ROLE_PIECE_JOINTE)
            ->sortBy('numero');

        return view('gestion.conseils.show', [
            'typeConseil' => $typeConseil,
            'definition' => $definition,
            'conseil' => $conseil,
            'rapport' => $rapport,
            'piecesJointes' => $piecesJointes,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function edit(string $typeConseil, Conseil $conseil): View
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'edit'), 403);
        $this->verifierType($conseil, $definition);

        return view('gestion.conseils.form', [
            'typeConseil' => $typeConseil,
            'definition' => $definition,
            'conseil' => $conseil,
            'anneesAcademiques' => AnneeAcademique::query()->where('actif', true)->orderByDesc('libelle')->get(),
        ]);
    }

    public function update(Request $request, string $typeConseil, Conseil $conseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'edit'), 403);
        $this->verifierType($conseil, $definition);

        $conseil->update($this->valider($request));

        return redirect()
            ->route('gestion.conseils.show', ['typeConseil' => $typeConseil, 'conseil' => $conseil->id])
            ->with('succes', ucfirst($definition['singulier']).' modifié(e).');
    }

    public function destroy(string $typeConseil, Conseil $conseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'delete'), 403);
        $this->verifierType($conseil, $definition);

        $conseil->delete();
        $this->mettreFichiersALaCorbeille($conseil);

        return redirect()
            ->route('gestion.conseils.index', ['typeConseil' => $typeConseil])
            ->with('succes', ucfirst($definition['singulier']).' mis(e) à la corbeille.');
    }

    public function restore(string $typeConseil, int $conseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'delete'), 403);

        $conseilTrouve = Conseil::onlyTrashed()->findOrFail($conseil);
        $this->verifierType($conseilTrouve, $definition);

        $conseilTrouve->restore();
        $this->restaurerFichiers($conseilTrouve);

        return back()->with('succes', ucfirst($definition['singulier']).' restauré(e).');
    }

    public function forceDestroy(string $typeConseil, int $conseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'delete_definitif'), 403);

        $conseilTrouve = Conseil::onlyTrashed()->with('fichiers')->findOrFail($conseil);
        $this->verifierType($conseilTrouve, $definition);

        foreach ($conseilTrouve->fichiers as $fichier) {
            if ($fichier->document_id) {
                Document::query()->find($fichier->document_id)?->delete();
            }
        }

        $conseilTrouve->forceDelete();

        return redirect()
            ->route('gestion.conseils.index', ['typeConseil' => $typeConseil, 'corbeille' => 1])
            ->with('succes', ucfirst($definition['singulier']).' supprimé(e) définitivement.');
    }

    public function viderCorbeille(string $typeConseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'delete_definitif'), 403);

        $conseils = Conseil::query()->duType($definition['type'])->onlyTrashed()->with('fichiers')->get();

        foreach ($conseils as $conseil) {
            foreach ($conseil->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $conseil->forceDelete();
        }

        return redirect()
            ->route('gestion.conseils.index', ['typeConseil' => $typeConseil, 'corbeille' => 1])
            ->with('succes', $conseils->count().' '.$definition['singulier'].'(s) supprimé(e)(s) définitivement.');
    }

    /** Pendant de viderCorbeille() pour App\Console\Commands\PurgerCorbeilles — voir ReunionController::purgerAnciennes(). */
    public function purgerAnciennes(string $typeConseil, int $jours): array
    {
        $definition = $this->definition($typeConseil);

        $conseils = Conseil::query()->duType($definition['type'])->onlyTrashed()->with('fichiers')->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($conseils as $conseil) {
            foreach ($conseil->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $conseil->forceDelete();
        }

        return ['supprimes' => $conseils->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request, string $typeConseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'delete'), 403);

        $donnees = $request->validate([
            'conseils' => ['required', 'array', 'min:1'],
            'conseils.*' => ['integer'],
        ]);

        $conseils = Conseil::query()->duType($definition['type'])->with('fichiers')->whereIn('id', $donnees['conseils'])->get();

        foreach ($conseils as $conseil) {
            $conseil->delete();
            $this->mettreFichiersALaCorbeille($conseil);
        }

        return back()->with('succes', $conseils->count().' '.$definition['singulier'].'(s) mis(e)(s) à la corbeille.');
    }

    public function restaurerGroupe(Request $request, string $typeConseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'delete'), 403);

        $donnees = $request->validate([
            'conseils' => ['required', 'array', 'min:1'],
            'conseils.*' => ['integer'],
        ]);

        $conseils = Conseil::query()->duType($definition['type'])->onlyTrashed()->with('fichiers')->whereIn('id', $donnees['conseils'])->get();

        foreach ($conseils as $conseil) {
            $conseil->restore();
            $this->restaurerFichiers($conseil);
        }

        return back()->with('succes', $conseils->count().' '.$definition['singulier'].'(s) restauré(e)(s).');
    }

    public function forceDestroyGroupe(Request $request, string $typeConseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'delete_definitif'), 403);

        $donnees = $request->validate([
            'conseils' => ['required', 'array', 'min:1'],
            'conseils.*' => ['integer'],
        ]);

        $conseils = Conseil::query()->duType($definition['type'])->onlyTrashed()->with('fichiers')->whereIn('id', $donnees['conseils'])->get();

        foreach ($conseils as $conseil) {
            foreach ($conseil->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            $conseil->forceDelete();
        }

        return back()->with('succes', $conseils->count().' '.$definition['singulier'].'(s) supprimé(e)(s) définitivement.');
    }

    /** Dépose (ou remplace) LE rapport du conseil — case fixe unique, voir le docblock de la classe. */
    public function uploaderRapport(Request $request, string $typeConseil, Conseil $conseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'edit'), 403);
        $this->verifierType($conseil, $definition);

        $fichier = $conseil->fichiers()->where('role', ConseilFichier::ROLE_RAPPORT)->firstOrFail();

        $reponse = $this->refuserSiVerrouille($fichier->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->creerDocumentDepose($request, $conseil, $definition, 'Rapport du conseil');

        $ancienDocumentId = $fichier->document_id;
        $fichier->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Rapport déposé.');
    }

    public function supprimerRapport(string $typeConseil, Conseil $conseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'delete'), 403);
        $this->verifierType($conseil, $definition);

        $fichier = $conseil->fichiers()->where('role', ConseilFichier::ROLE_RAPPORT)->firstOrFail();

        $reponse = $this->refuserSiVerrouille($fichier->document);
        if ($reponse) {
            return $reponse;
        }

        if ($fichier->document_id) {
            Document::query()->find($fichier->document_id)?->delete();
            $fichier->update(['document_id' => null]);
        }

        return back()->with('succes', 'Rapport retiré. La case reste disponible pour un nouveau dépôt.');
    }

    public function ajouterPieceJointe(Request $request, string $typeConseil, Conseil $conseil): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'edit'), 403);
        $this->verifierType($conseil, $definition);

        $libelle = $request->input('libelle');
        $request->validate(['libelle' => ['nullable', 'string', 'max:150']]);

        $document = $this->creerDocumentDepose($request, $conseil, $definition, $libelle ?: 'Pièce jointe');

        $numeroSuivant = (int) $conseil->fichiers()->where('role', ConseilFichier::ROLE_PIECE_JOINTE)->max('numero') + 1;

        ConseilFichier::create([
            'conseil_id' => $conseil->id,
            'role' => ConseilFichier::ROLE_PIECE_JOINTE,
            'numero' => $numeroSuivant,
            'libelle' => $libelle,
            'document_id' => $document->id,
        ]);

        return back()->with('succes', 'Pièce jointe ajoutée.');
    }

    public function supprimerPieceJointe(string $typeConseil, Conseil $conseil, ConseilFichier $fichier): RedirectResponse
    {
        $definition = $this->definition($typeConseil);
        abort_unless(ResourceAccess::can($definition['cle'], 'delete'), 403);
        $this->verifierType($conseil, $definition);
        abort_if($fichier->conseil_id !== $conseil->id, 404);
        abort_if($fichier->role !== ConseilFichier::ROLE_PIECE_JOINTE, 404);

        $reponse = $this->refuserSiVerrouille($fichier->document);
        if ($reponse) {
            return $reponse;
        }

        if ($fichier->document_id) {
            Document::query()->find($fichier->document_id)?->delete();
        }

        $fichier->delete();

        return back()->with('succes', 'Pièce jointe retirée.');
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request): array
    {
        return $request->validate([
            'annee_academique_id' => ['required', Rule::exists('annees_academiques', 'id')],
            'date_conseil' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** Crée la case fixe "rapport", vide, à la création du conseil. */
    protected function creerCasesVides(Conseil $conseil): void
    {
        ConseilFichier::create([
            'conseil_id' => $conseil->id,
            'role' => ConseilFichier::ROLE_RAPPORT,
            'numero' => null,
            'libelle' => null,
            'document_id' => null,
        ]);
    }

    protected function creerDocumentDepose(Request $request, Conseil $conseil, array $definition, string $libelleDescription): Document
    {
        $type = $this->typeDocumentConseil($definition);
        abort_if(! $type, 500, "Le type de document \"{$definition['code_type_document']}\" est introuvable — contactez l'administrateur.");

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

        return Document::create([
            'description' => $conseil->libelleType().' du '.$conseil->date_conseil->format('d/m/Y').' — '.$libelleDescription,
            'type_document_id' => $type->id,
            'annee_academique_id' => $conseil->annee_academique_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    protected function typeDocumentConseil(array $definition): ?TypeDocument
    {
        return TypeDocument::query()->where('code', $definition['code_type_document'])->first();
    }

    /** MIROIR de ReunionController::mettreFichiersALaCorbeille() — voir son docblock. */
    protected function mettreFichiersALaCorbeille(Conseil $conseil): void
    {
        $conseil->loadMissing('fichiers');

        foreach ($conseil->fichiers as $fichier) {
            if (! $fichier->document_id) {
                continue;
            }

            $document = Document::query()->find($fichier->document_id);
            if ($document && ! $document->trashed()) {
                $document->delete();
            }
        }
    }

    /** MIROIR de ReunionController::restaurerFichiers() — voir son docblock. */
    protected function restaurerFichiers(Conseil $conseil): void
    {
        $conseil->loadMissing('fichiers');

        foreach ($conseil->fichiers as $fichier) {
            if ($fichier->document_id) {
                Document::onlyTrashed()->find($fichier->document_id)?->restore();
            }
        }
    }

    /** @return array{type: string, cle: string, singulier: string, pluriel: string, code_type_document: string} */
    protected function definition(string $typeConseil): array
    {
        return self::DEFINITIONS[$typeConseil] ?? abort(404);
    }

    /** Un conseil scientifique ouvert via l'URL "conseil d'établissement" (lien trafiqué) est introuvable — jamais mélangé entre les deux volets malgré la table partagée. */
    protected function verifierType(Conseil $conseil, array $definition): void
    {
        abort_if($conseil->type !== $definition['type'], 404);
    }
}
