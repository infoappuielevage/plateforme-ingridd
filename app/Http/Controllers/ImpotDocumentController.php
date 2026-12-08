<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\Document;
use App\Models\ImpotDocument;
use App\Models\Parametre;
use App\Models\TypeDocument;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/**
 * Finances > Dossier impôts — demande explicite du client (07/12/2026) :
 * "GESTION DOSSIER IMPOTS (composé de attestations (par année, on peut avoir
 * plusieurs attestations dans une année), correspondance (par année, on peut
 * avoir plusieurs correspondances dans une année))". Année CIVILE (choix du
 * client), chaque document = date + fichier + observation.
 *
 * UN seul contrôleur pour les deux volets, sélectionnés par le segment
 * d'URL {volet} (attestations / correspondances, voir
 * App\Models\ImpotDocument::VOLETS) — même principe que ConseilController
 * pour Conseil scientifique / Conseil d'établissement. EXACT MIROIR
 * d'App\Http\Controllers\ReleveBancaireController pour tout le reste.
 */
class ImpotDocumentController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    protected const RESSOURCE = 'dossier_impots';

    public function __construct()
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'view'), 403);
    }

    public function index(Request $request, string $volet): View
    {
        $definition = $this->definition($volet);
        $corbeille = $request->boolean('corbeille');
        $anneeFiltre = $request->integer('annee') ?: null;
        $recherche = trim((string) $request->string('recherche'));

        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'date_document', 'desc');

        $documents = ImpotDocument::query()
            ->duType($definition['type'])
            ->with('document')
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($anneeFiltre, fn ($q) => $q->where('annee', $anneeFiltre))
            ->when($recherche !== '', function ($q) use ($recherche) {
                $q->where(function ($q) use ($recherche) {
                    $q->where('observation', 'like', "%{$recherche}%")
                        ->orWhereHas('document', fn ($q) => $q->where('nom_original', 'like', "%{$recherche}%"));
                });
            });

        $this->appliquerTri($documents, $this->colonnesTriables(), [$triActuel, $directionActuelle]);

        return view('gestion.impots.index', [
            'volet' => $volet,
            'definition' => $definition,
            'documents' => $documents->paginate(\App\Support\ParPage::valeur(15))->withQueryString(),
            'corbeille' => $corbeille,
            'anneeFiltre' => $anneeFiltre,
            'recherche' => $recherche,
            'annees' => $this->anneesDisponibles($definition['type']),
            'compteurs' => collect(ImpotDocument::VOLETS)->map(fn (array $d) => ImpotDocument::duType($d['type'])->count())->all(),
            'corbeillePeutEtreVidee' => $corbeille && ImpotDocument::onlyTrashed()->duType($definition['type'])->exists(),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
        ]);
    }

    protected function colonnesTriables(): array
    {
        return [
            'annee' => function ($query, string $direction) {
                $query->orderBy('annee', $direction)->orderBy('date_document', $direction)->orderBy('id', $direction);
            },
            'date_document' => function ($query, string $direction) {
                $query->orderBy('date_document', $direction)->orderBy('id', $direction);
            },
            'fichier' => 'document_id',
            'observation' => 'observation',
        ];
    }

    /** @return array<int, int> */
    protected function anneesDisponibles(string $type): array
    {
        return ImpotDocument::withTrashed()->duType($type)->distinct()->pluck('annee')
            ->push((int) now()->year)
            ->unique()->sortDesc()->values()->all();
    }

    public function create(string $volet): View
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'create'), 403);

        return view('gestion.impots.form', [
            'volet' => $volet,
            'definition' => $this->definition($volet),
            'impot' => null,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function store(Request $request, string $volet): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'create'), 403);

        $definition = $this->definition($volet);
        // Champs ET fichier validés ensemble : toutes les erreurs du
        // formulaire s'affichent en une fois.
        $donnees = $this->valider($request, $this->reglesFichier($definition));
        $fichier = $donnees['fichier'];
        unset($donnees['fichier']);
        $donnees['type'] = $definition['type'];
        $donnees['created_by'] = Auth::id();

        $impot = ImpotDocument::create($donnees);
        $impot->update(['document_id' => $this->enregistrerDocument($fichier, $impot, $definition)->id]);

        return redirect()
            ->route('gestion.impots.index', ['volet' => $volet, 'annee' => $impot->annee])
            ->with('succes', ucfirst($definition['singulier']).' ajoutée.');
    }

    public function show(string $volet, ImpotDocument $impot): View
    {
        $definition = $this->verifierVolet($volet, $impot);
        $impot->load(['document', 'creePar']);

        return view('gestion.impots.show', [
            'volet' => $volet,
            'definition' => $definition,
            'impot' => $impot,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function edit(string $volet, ImpotDocument $impot): View
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'edit'), 403);

        return view('gestion.impots.form', [
            'volet' => $volet,
            'definition' => $this->verifierVolet($volet, $impot),
            'impot' => $impot,
            'tailleMaxMo' => Parametre::actuel()->taille_max_document_mo,
        ]);
    }

    public function update(Request $request, string $volet, ImpotDocument $impot): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'edit'), 403);

        $definition = $this->verifierVolet($volet, $impot);
        $impot->update($this->valider($request));

        return redirect()
            ->route('gestion.impots.show', ['volet' => $volet, 'impot' => $impot])
            ->with('succes', ucfirst($definition['singulier']).' modifiée.');
    }

    public function destroy(string $volet, ImpotDocument $impot): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete'), 403);

        $definition = $this->verifierVolet($volet, $impot);
        $impot->delete();
        $this->mettreDocumentALaCorbeille($impot);

        return redirect()->route('gestion.impots.index', ['volet' => $volet])->with('succes', ucfirst($definition['singulier']).' mise à la corbeille.');
    }

    public function restore(string $volet, int $impot): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete'), 403);

        $trouve = ImpotDocument::onlyTrashed()->duType($this->definition($volet)['type'])->findOrFail($impot);
        $trouve->restore();
        $this->restaurerDocument($trouve);

        return back()->with('succes', 'Document restauré.');
    }

    public function forceDestroy(string $volet, int $impot): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete_definitif'), 403);

        $this->supprimerDefinitivement(ImpotDocument::onlyTrashed()->duType($this->definition($volet)['type'])->findOrFail($impot));

        return redirect()->route('gestion.impots.index', ['volet' => $volet, 'corbeille' => 1])->with('succes', 'Document supprimé définitivement.');
    }

    public function viderCorbeille(string $volet): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete_definitif'), 403);

        $impots = ImpotDocument::onlyTrashed()->duType($this->definition($volet)['type'])->get();
        $impots->each(fn (ImpotDocument $impot) => $this->supprimerDefinitivement($impot));

        return redirect()
            ->route('gestion.impots.index', ['volet' => $volet, 'corbeille' => 1])
            ->with('succes', $impots->count().' document(s) supprimé(s) définitivement.');
    }

    /** Purge automatique (voir App\Console\Commands\PurgerCorbeilles) — les deux volets à la fois. */
    public function purgerAnciennes(int $jours): array
    {
        $impots = ImpotDocument::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();
        $impots->each(fn (ImpotDocument $impot) => $this->supprimerDefinitivement($impot));

        return ['supprimes' => $impots->count(), 'ignores' => 0];
    }

    public function mettreCorbeilleGroupee(Request $request, string $volet): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete'), 403);

        $impots = ImpotDocument::query()->duType($this->definition($volet)['type'])->whereIn('id', $this->idsSelection($request))->get();

        foreach ($impots as $impot) {
            $impot->delete();
            $this->mettreDocumentALaCorbeille($impot);
        }

        return back()->with('succes', $impots->count().' document(s) mis à la corbeille.');
    }

    public function restaurerGroupe(Request $request, string $volet): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete'), 403);

        $impots = ImpotDocument::onlyTrashed()->duType($this->definition($volet)['type'])->whereIn('id', $this->idsSelection($request))->get();

        foreach ($impots as $impot) {
            $impot->restore();
            $this->restaurerDocument($impot);
        }

        return back()->with('succes', $impots->count().' document(s) restauré(s).');
    }

    public function forceDestroyGroupe(Request $request, string $volet): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete_definitif'), 403);

        $impots = ImpotDocument::onlyTrashed()->duType($this->definition($volet)['type'])->whereIn('id', $this->idsSelection($request))->get();
        $impots->each(fn (ImpotDocument $impot) => $this->supprimerDefinitivement($impot));

        return back()->with('succes', $impots->count().' document(s) supprimé(s) définitivement.');
    }

    public function uploaderFichier(Request $request, string $volet, ImpotDocument $impot): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'edit'), 403);

        $definition = $this->verifierVolet($volet, $impot);

        $reponse = $this->refuserSiVerrouille($impot->document);
        if ($reponse) {
            return $reponse;
        }

        $document = $this->enregistrerDocument($this->validerFichier($request, $definition)['fichier'], $impot, $definition);
        $ancienDocumentId = $impot->document_id;
        $impot->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Fichier déposé.');
    }

    public function supprimerFichier(string $volet, ImpotDocument $impot): RedirectResponse
    {
        abort_unless(ResourceAccess::can(self::RESSOURCE, 'delete'), 403);

        $this->verifierVolet($volet, $impot);

        $reponse = $this->refuserSiVerrouille($impot->document);
        if ($reponse) {
            return $reponse;
        }

        if ($impot->document_id) {
            Document::query()->find($impot->document_id)?->delete();
            $impot->update(['document_id' => null]);
        }

        return back()->with('succes', 'Fichier retiré.');
    }

    protected function valider(Request $request, array $reglesEnPlus = []): array
    {
        return $request->validate($reglesEnPlus + [
            'annee' => ['required', 'integer', 'min:2000', 'max:'.(now()->year + 1)],
            'date_document' => ['required', 'date'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    protected function validerFichier(Request $request, array $definition): array
    {
        return $request->validate($this->reglesFichier($definition));
    }

    /** @return array<string, array<int, mixed>> */
    protected function reglesFichier(array $definition): array
    {
        abort_if(! $this->typeDocument($definition), 500, "Le type de document \"{$definition['code_document']}\" est introuvable — lancez les migrations (Administration > Mises à jour).");

        $parametres = Parametre::actuel();

        return [
            'fichier' => [
                'required',
                'file',
                'max:'.($parametres->taille_max_document_mo * 1024),
                TypesFichiers::regle($parametres->types_fichiers_autorises),
            ],
        ];
    }

    protected function enregistrerDocument(UploadedFile $fichier, ImpotDocument $impot, array $definition): Document
    {
        return Document::create([
            'description' => 'Impôts — '.ucfirst($definition['singulier']).' '.$impot->annee
                .($impot->date_document ? ' du '.$impot->date_document->format('d/m/Y') : ''),
            'type_document_id' => $this->typeDocument($definition)->id,
            'chemin' => $fichier->store('uploads', 'documents'),
            'nom_original' => $fichier->getClientOriginalName(),
            'extension' => pathinfo($fichier->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichier->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    protected function mettreDocumentALaCorbeille(ImpotDocument $impot): void
    {
        $document = $impot->document_id ? Document::query()->find($impot->document_id) : null;

        if ($document && ! $document->trashed()) {
            $document->delete();
        }
    }

    protected function restaurerDocument(ImpotDocument $impot): void
    {
        if ($impot->document_id) {
            Document::onlyTrashed()->find($impot->document_id)?->restore();
        }
    }

    protected function supprimerDefinitivement(ImpotDocument $impot): void
    {
        if ($impot->document_id) {
            Document::query()->find($impot->document_id)?->delete();
        }

        $impot->forceDelete();
    }

    /** @return array<int, int> */
    protected function idsSelection(Request $request): array
    {
        return $request->validate([
            'impots' => ['required', 'array', 'min:1'],
            'impots.*' => ['integer'],
        ])['impots'];
    }

    /** @return array{type: string, singulier: string, pluriel: string, code_document: string, icone: string} */
    protected function definition(string $volet): array
    {
        abort_unless(array_key_exists($volet, ImpotDocument::VOLETS), 404);

        return ImpotDocument::VOLETS[$volet];
    }

    /** Refuse d'ouvrir une correspondance via l'URL des attestations (et inversement). */
    protected function verifierVolet(string $volet, ImpotDocument $impot): array
    {
        $definition = $this->definition($volet);
        abort_unless($impot->type === $definition['type'], 404);

        return $definition;
    }

    protected function typeDocument(array $definition): ?TypeDocument
    {
        return TypeDocument::query()->where('code', $definition['code_document'])->first();
    }
}
