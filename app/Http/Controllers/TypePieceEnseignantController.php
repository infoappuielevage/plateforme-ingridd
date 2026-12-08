<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Models\TypePieceEnseignant;
use App\Support\ResourceAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Référentiel des pièces attendues dans un dossier "Enseignant" — MIROIR
 * volontaire de App\Http\Controllers\TypePiecePersonnelController (voir son
 * docblock pour le détail des choix communs). Contrôleur séparé (demande
 * explicite du client, deux modules distincts).
 */
class TypePieceEnseignantController extends Controller
{
    use ListeTriable;

    public function index(Request $request): View
    {
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'view'), 403);

        $corbeille = $request->boolean('corbeille');

        $colonnesTriables = $this->colonnesTriables();
        $triResolu = $this->resoudreTri($request, $colonnesTriables, 'ordre', 'asc');

        $requete = TypePieceEnseignant::query()->when($corbeille, fn ($q) => $q->onlyTrashed());
        $this->appliquerTri($requete, $colonnesTriables, $triResolu);

        $types = $requete->paginate(\App\Support\ParPage::valeur(8))->withQueryString();

        return view('gestion.types-pieces-enseignant.index', [
            'types' => $types,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && TypePieceEnseignant::onlyTrashed()->exists(),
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
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'create'), 403);

        return view('gestion.types-pieces-enseignant.form', ['type' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'create'), 403);

        $type = TypePieceEnseignant::create($this->valider($request, null));
        $type->synchroniserCasesRetroactives();

        return redirect()->route('gestion.types-pieces-enseignant.index')->with('succes', 'Type de pièce ajouté.');
    }

    public function edit(TypePieceEnseignant $typePieceEnseignant): View
    {
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'edit'), 403);

        return view('gestion.types-pieces-enseignant.form', ['type' => $typePieceEnseignant]);
    }

    public function update(Request $request, TypePieceEnseignant $typePieceEnseignant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'edit'), 403);

        $typePieceEnseignant->update($this->valider($request, $typePieceEnseignant));
        $typePieceEnseignant->synchroniserCasesRetroactives();

        return redirect()->route('gestion.types-pieces-enseignant.index')->with('succes', 'Type de pièce modifié.');
    }

    public function destroy(TypePieceEnseignant $typePieceEnseignant): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'delete'), 403);

        if ($typePieceEnseignant->fichiers()->whereNotNull('document_id')->exists()) {
            return back()->withErrors([
                'suppression' => 'Ce type est encore utilisé par au moins un document déposé : impossible de le mettre à la corbeille.',
            ]);
        }

        $typePieceEnseignant->delete();

        return back()->with('succes', 'Type de pièce mis à la corbeille.');
    }

    public function restore(int $id): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'delete'), 403);

        $type = TypePieceEnseignant::onlyTrashed()->findOrFail($id);
        $type->restore();
        $type->synchroniserCasesRetroactives();

        return back()->with('succes', 'Type de pièce restauré.');
    }

    public function forceDestroy(int $id): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'delete_definitif'), 403);

        TypePieceEnseignant::onlyTrashed()->findOrFail($id)->forceDelete();

        return back()->with('succes', 'Type de pièce supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'delete_definitif'), 403);

        $types = TypePieceEnseignant::onlyTrashed()->get();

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
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypePieceEnseignant::query()->whereIn('id', $donnees['ids'])->get();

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
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypePieceEnseignant::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($types as $type) {
            $type->restore();
            $type->synchroniserCasesRetroactives();
        }

        return back()->with('succes', $this->messageGroupe($types->count(), 'restauré(e)(s)'));
    }

    /** Suppression définitive groupée — même raisonnement que forceDestroy() ci-dessus (aucun garde-fou). */
    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_pieces_enseignant', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypePieceEnseignant::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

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
        $types = TypePieceEnseignant::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($types as $type) {
            $type->forceDelete();
        }

        return ['supprimes' => $types->count(), 'ignores' => 0];
    }

    protected function valider(Request $request, ?TypePieceEnseignant $type): array
    {
        $donnees = $request->validate([
            'code' => [
                $type ? 'nullable' : 'required', 'string', 'max:50',
                Rule::unique('types_pieces_enseignant', 'code')->ignore($type?->id),
            ],
            'libelle' => ['required', 'string', 'max:150'],
            'ordre' => ['required', 'integer', 'min:0'],
        ]);

        $donnees['actif'] = $request->boolean('actif');

        if ($type) {
            unset($donnees['code']);
        }

        return $donnees;
    }
}
