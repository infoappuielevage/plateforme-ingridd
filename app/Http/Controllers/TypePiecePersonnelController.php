<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Models\TypePiecePersonnel;
use App\Support\ResourceAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Référentiel des pièces attendues dans un dossier "Personnel" (module
 * "Ressources humaines") — voir le docblock de la migration
 * 2026_10_15_000001_create_types_pieces_personnel_table.php. MÊME PRINCIPE
 * que App\Http\Controllers\TypePieceEtudiantController (contrôleur dédié
 * plutôt que rattaché à ReferentielController, pour la même synchronisation
 * rétroactive sur les fiches déjà existantes qu'aucun des référentiels
 * "simples" ne fait), en version simplifiée : pas de notion `recurrente` à
 * valider ici (voir le docblock de App\Models\TypePiecePersonnel).
 */
class TypePiecePersonnelController extends Controller
{
    use ListeTriable;

    public function index(Request $request): View
    {
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'view'), 403);

        $corbeille = $request->boolean('corbeille');

        $colonnesTriables = $this->colonnesTriables();
        $triResolu = $this->resoudreTri($request, $colonnesTriables, 'ordre', 'asc');

        $requete = TypePiecePersonnel::query()->when($corbeille, fn ($q) => $q->onlyTrashed());
        $this->appliquerTri($requete, $colonnesTriables, $triResolu);

        $types = $requete->paginate(\App\Support\ParPage::valeur(8))->withQueryString();

        return view('gestion.types-pieces-personnel.index', [
            'types' => $types,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && TypePiecePersonnel::onlyTrashed()->exists(),
            'triActuel' => $triResolu[0],
            'directionActuelle' => $triResolu[1],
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

    public function create(): View
    {
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'create'), 403);

        return view('gestion.types-pieces-personnel.form', ['type' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'create'), 403);

        $type = TypePiecePersonnel::create($this->valider($request, null));

        // Demande explicite du client (même principe que TypePieceEtudiant) :
        // un type ajouté doit aussi profiter aux fiches déjà créées.
        $type->synchroniserCasesRetroactives();

        return redirect()->route('gestion.types-pieces-personnel.index')->with('succes', 'Type de pièce ajouté.');
    }

    public function edit(TypePiecePersonnel $typePiecePersonnel): View
    {
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'edit'), 403);

        return view('gestion.types-pieces-personnel.form', ['type' => $typePiecePersonnel]);
    }

    public function update(Request $request, TypePiecePersonnel $typePiecePersonnel): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'edit'), 403);

        $typePiecePersonnel->update($this->valider($request, $typePiecePersonnel));

        $typePiecePersonnel->synchroniserCasesRetroactives();

        return redirect()->route('gestion.types-pieces-personnel.index')->with('succes', 'Type de pièce modifié.');
    }

    /** Mise à la corbeille — jamais si ce type est encore utilisé par au moins une case ayant un document déposé. */
    public function destroy(TypePiecePersonnel $typePiecePersonnel): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'delete'), 403);

        if ($typePiecePersonnel->fichiers()->whereNotNull('document_id')->exists()) {
            return back()->withErrors([
                'suppression' => 'Ce type est encore utilisé par au moins un document déposé : impossible de le mettre à la corbeille.',
            ]);
        }

        $typePiecePersonnel->delete();

        return back()->with('succes', 'Type de pièce mis à la corbeille.');
    }

    public function restore(int $id): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'delete'), 403);

        $type = TypePiecePersonnel::onlyTrashed()->findOrFail($id);
        $type->restore();

        $type->synchroniserCasesRetroactives();

        return back()->with('succes', 'Type de pièce restauré.');
    }

    public function forceDestroy(int $id): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'delete_definitif'), 403);

        TypePiecePersonnel::onlyTrashed()->findOrFail($id)->forceDelete();

        return back()->with('succes', 'Type de pièce supprimé définitivement.');
    }

    /** "Vider la corbeille" — même principe que DocumentController::viderCorbeille(). */
    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'delete_definitif'), 403);

        $types = TypePiecePersonnel::onlyTrashed()->get();

        foreach ($types as $type) {
            $type->forceDelete();
        }

        return back()->with('succes', $types->count().' type(s) de pièce supprimé(s) définitivement.');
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
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypePiecePersonnel::query()->whereIn('id', $donnees['ids'])->get();

        $mis = 0;
        $ignores = 0;
        foreach ($types as $type) {
            if ($type->fichiers()->whereNotNull('document_id')->exists()) {
                $ignores++;

                continue;
            }

            $type->delete();
            $mis++;
        }

        return back()->with('succes', $this->messageGroupe($mis, 'mis(e)(s) à la corbeille', $ignores));
    }

    /** Restauration groupée — même synchro que restore() ci-dessus (profite aux fiches déjà créées). */
    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypePiecePersonnel::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($types as $type) {
            $type->restore();
            $type->synchroniserCasesRetroactives();
        }

        return back()->with('succes', $this->messageGroupe($types->count(), 'restauré(e)(s)'));
    }

    /** Suppression définitive groupée — même raisonnement que forceDestroy() ci-dessus (aucun garde-fou). */
    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_personnel', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypePiecePersonnel::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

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
     * donc absent (sans raison documentée) de App\Console\Commands\
     * PurgerCorbeilles — ses éléments mis à la corbeille n'étaient donc
     * jamais purgés automatiquement, contrairement à tous les autres
     * référentiels "Type de ..." du projet (voir TypePieceEtudiantController::
     * purgerAnciennes(), MÊME PRINCIPE).
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $types = TypePiecePersonnel::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($types as $type) {
            $type->forceDelete();
        }

        return ['supprimes' => $types->count(), 'ignores' => 0];
    }

    protected function valider(Request $request, ?TypePiecePersonnel $type): array
    {
        $donnees = $request->validate([
            'code' => [
                $type ? 'nullable' : 'required', 'string', 'max:50',
                Rule::unique('types_pieces_personnel', 'code')->ignore($type?->id),
            ],
            'libelle' => ['required', 'string', 'max:150'],
            'ordre' => ['required', 'integer', 'min:0'],
        ]);

        $donnees['actif'] = $request->boolean('actif');

        if ($type) {
            // `code` ne se modifie jamais après création — même principe que
            // TypePieceEtudiantController::valider().
            unset($donnees['code']);
        }

        return $donnees;
    }
}
