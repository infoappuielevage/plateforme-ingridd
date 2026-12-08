<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Models\TypeAutreDocument;
use App\Support\ResourceAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Référentiel des types de document divers — voir le docblock de la
 * migration 2026_10_31_000008_create_types_autres_documents_table.php pour
 * le contexte complet. MIROIR volontaire de App\Http\Controllers\
 * TypeFicheRenseignementController, à l'exception du champ `code` (absent
 * ici) et du filtre de recherche/statut ajouté à index() ci-dessous —
 * demande explicite du client ("filtres facilement") pour ce volet
 * volontairement extensible.
 */
class TypeAutreDocumentController extends Controller
{
    use ListeTriable;

    public function index(Request $request): View
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'view'), 403);

        $corbeille = $request->boolean('corbeille');

        $colonnesTriables = $this->colonnesTriables();
        $triResolu = $this->resoudreTri($request, $colonnesTriables, 'ordre', 'asc');

        $requete = TypeAutreDocument::query()
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            ->when($request->filled('recherche'), function ($q) use ($request) {
                $terme = $request->string('recherche');
                $q->where('libelle', 'like', "%{$terme}%");
            })
            ->when($request->filled('actif'), function ($q) use ($request) {
                $q->where('actif', $request->string('actif') === '1');
            });
        $this->appliquerTri($requete, $colonnesTriables, $triResolu);

        $types = $requete->paginate(\App\Support\ParPage::valeur(8))->withQueryString();

        return view('gestion.types-autres-documents.index', [
            'types' => $types,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && TypeAutreDocument::onlyTrashed()->exists(),
            'triActuel' => $triResolu[0],
            'directionActuelle' => $triResolu[1],
        ]);
    }

    /** @return array<string, string> */
    protected function colonnesTriables(): array
    {
        return [
            'libelle' => 'libelle',
            'ordre' => 'ordre',
            'actif' => 'actif',
        ];
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'create'), 403);

        return view('gestion.types-autres-documents.form', ['type' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'create'), 403);

        $type = TypeAutreDocument::create($this->valider($request, null));
        $type->synchroniserCasesRetroactives();

        return redirect()->route('gestion.types-autres-documents.index')->with('succes', 'Type de document ajouté.');
    }

    public function edit(TypeAutreDocument $typeAutreDocument): View
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'edit'), 403);

        return view('gestion.types-autres-documents.form', ['type' => $typeAutreDocument]);
    }

    public function update(Request $request, TypeAutreDocument $typeAutreDocument): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'edit'), 403);

        $typeAutreDocument->update($this->valider($request, $typeAutreDocument));
        $typeAutreDocument->synchroniserCasesRetroactives();

        return redirect()->route('gestion.types-autres-documents.index')->with('succes', 'Type de document modifié.');
    }

    public function destroy(TypeAutreDocument $typeAutreDocument): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'delete'), 403);

        if ($typeAutreDocument->autresDocuments()->whereNotNull('document_id')->exists()) {
            return back()->withErrors([
                'suppression' => 'Ce type est encore utilisé par au moins un document déposé : impossible de le mettre à la corbeille.',
            ]);
        }

        $typeAutreDocument->delete();

        return back()->with('succes', 'Type de document mis à la corbeille.');
    }

    public function restore(int $id): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'delete'), 403);

        $type = TypeAutreDocument::onlyTrashed()->findOrFail($id);
        $type->restore();
        $type->synchroniserCasesRetroactives();

        return back()->with('succes', 'Type de document restauré.');
    }

    public function forceDestroy(int $id): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'delete_definitif'), 403);

        TypeAutreDocument::onlyTrashed()->findOrFail($id)->forceDelete();

        return back()->with('succes', 'Type de document supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'delete_definitif'), 403);

        $types = TypeAutreDocument::onlyTrashed()->get();

        foreach ($types as $type) {
            $type->forceDelete();
        }

        return back()->with('succes', $types->count().' type(s) de document supprimé(s) définitivement.');
    }

    /**
     * Mise à la corbeille groupée (sélection multiple sur la liste) —
     * demande explicite du client, même modèle que App\Http\Controllers\
     * ReferentielController::mettreCorbeilleGroupee() : une ligne encore
     * utilisée (voir destroy() ci-dessus) est IGNORÉE en silence plutôt que
     * de faire échouer toute la sélection.
     */
    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypeAutreDocument::query()->whereIn('id', $donnees['ids'])->get();

        $mis = 0;
        $ignores = 0;
        foreach ($types as $type) {
            if ($type->autresDocuments()->whereNotNull('document_id')->exists()) {
                $ignores++;

                continue;
            }

            $type->delete();
            $mis++;
        }

        return back()->with('succes', $this->messageGroupe($mis, 'mis(e)(s) à la corbeille', $ignores));
    }

    /** Restauration groupée — même synchro que restore() ci-dessus (profite aux documents déjà créés). */
    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypeAutreDocument::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($types as $type) {
            $type->restore();
            $type->synchroniserCasesRetroactives();
        }

        return back()->with('succes', $this->messageGroupe($types->count(), 'restauré(e)(s)'));
    }

    /** Suppression définitive groupée — même raisonnement que forceDestroy() ci-dessus (aucun garde-fou). */
    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_autres_documents', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypeAutreDocument::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($types as $type) {
            $type->forceDelete();
        }

        return back()->with('succes', $this->messageGroupe($types->count(), 'supprimé(e)(s) définitivement'));
    }

    /** Message de retour générique des trois actions groupées ci-dessus. */
    protected function messageGroupe(int $traites, string $action, int $ignores = 0): string
    {
        $message = "{$traites} élément(s) {$action}.";

        if ($ignores > 0) {
            $message .= " {$ignores} ignoré(s) car encore utilisé(s) par au moins un document déposé.";
        }

        return $message;
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles (purge automatique) : limitée aux types mis à la
     * corbeille depuis plus de $jours jours. Appelée depuis la console
     * (aucun utilisateur authentifié) — sans abort_unless ni redirection.
     *
     * BUG CORRIGÉ ICI : cette méthode était absente, et ce référentiel était
     * donc absent de App\Console\Commands\PurgerCorbeilles — ses éléments
     * mis à la corbeille n'étaient donc jamais purgés automatiquement,
     * contrairement à tous les autres référentiels "Type de ..." du projet
     * (voir TypePieceEtudiantController::purgerAnciennes(), MÊME PRINCIPE).
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $types = TypeAutreDocument::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($types as $type) {
            $type->forceDelete();
        }

        return ['supprimes' => $types->count(), 'ignores' => 0];
    }

    protected function valider(Request $request, ?TypeAutreDocument $type): array
    {
        $donnees = $request->validate([
            'libelle' => ['required', 'string', 'max:150'],
            'ordre' => ['required', 'integer', 'min:0'],
        ]);

        $donnees['lie_a_filiere'] = $request->boolean('lie_a_filiere');
        $donnees['actif'] = $request->boolean('actif');

        if ($type) {
            // lie_a_filiere ne se modifie jamais après création — même
            // raison que App\Http\Controllers\TypeFicheRenseignementController
            // (voir son docblock).
            unset($donnees['lie_a_filiere']);
        }

        return $donnees;
    }
}
