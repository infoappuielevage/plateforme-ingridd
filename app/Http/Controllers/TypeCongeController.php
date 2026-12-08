<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Models\TypeConge;
use App\Support\ResourceAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Référentiel des catégories de congés — voir le docblock de la migration
 * 2026_11_10_000008_create_types_conges_table.php. EXACT MIROIR
 * d'App\Http\Controllers\TypeDepenseController (contrôleur dédié plutôt que
 * rattaché à ReferentielController : une synchronisation rétroactive sur les
 * années académiques déjà existantes qu'aucun des référentiels "simples" ne
 * fait) — voir App\Models\TypeConge::synchroniserCasesRetroactives(),
 * appelée ci-dessous.
 */
class TypeCongeController extends Controller
{
    use ListeTriable;

    public function index(Request $request): View
    {
        abort_unless(ResourceAccess::can('types_conges', 'view'), 403);

        $corbeille = $request->boolean('corbeille');

        $colonnesTriables = $this->colonnesTriables();
        $triResolu = $this->resoudreTri($request, $colonnesTriables, 'ordre', 'asc');

        $requete = TypeConge::query()->when($corbeille, fn ($q) => $q->onlyTrashed());
        $this->appliquerTri($requete, $colonnesTriables, $triResolu);

        $types = $requete->paginate(\App\Support\ParPage::valeur(8))->withQueryString();

        return view('gestion.types-conges.index', [
            'types' => $types,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && TypeConge::onlyTrashed()->exists(),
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
        abort_unless(ResourceAccess::can('types_conges', 'create'), 403);

        return view('gestion.types-conges.form', ['type' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_conges', 'create'), 403);

        $type = TypeConge::create($this->valider($request, null));

        // Demande explicite du client : une catégorie ajoutée doit aussi
        // profiter aux années académiques déjà créées, pas seulement aux
        // nouvelles.
        $type->synchroniserCasesRetroactives();

        return redirect()->route('gestion.types-conges.index')->with('succes', 'Catégorie de congé ajoutée.');
    }

    public function edit(TypeConge $typeConge): View
    {
        abort_unless(ResourceAccess::can('types_conges', 'edit'), 403);

        return view('gestion.types-conges.form', ['type' => $typeConge]);
    }

    public function update(Request $request, TypeConge $typeConge): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_conges', 'edit'), 403);

        $typeConge->update($this->valider($request, $typeConge));

        // Même synchro qu'à la création : réactiver une catégorie doit lui
        // aussi profiter aux années académiques déjà créées.
        $typeConge->synchroniserCasesRetroactives();

        return redirect()->route('gestion.types-conges.index')->with('succes', 'Catégorie de congé modifiée.');
    }

    /** Mise à la corbeille — jamais si cette catégorie a encore au moins une autorisation/reprise déposée. */
    public function destroy(TypeConge $typeConge): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_conges', 'delete'), 403);

        $utilisee = $typeConge->conges()
            ->where(fn ($q) => $q->whereNotNull('autorisation_document_id')->orWhereNotNull('reprise_document_id'))
            ->exists();

        if ($utilisee) {
            return back()->withErrors([
                'suppression' => 'Cette catégorie a encore au moins un document déposé : impossible de la mettre à la corbeille.',
            ]);
        }

        $typeConge->delete();

        return back()->with('succes', 'Catégorie de congé mise à la corbeille.');
    }

    public function restore(int $id): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_conges', 'delete'), 403);

        $type = TypeConge::onlyTrashed()->findOrFail($id);
        $type->restore();

        $type->synchroniserCasesRetroactives();

        return back()->with('succes', 'Catégorie de congé restaurée.');
    }

    /**
     * `conges.type_conge_id` est en `restrictOnDelete()` (voir le docblock de
     * 2026_11_10_000009_create_conges_table.php) — même garde-fou
     * qu'App\Http\Controllers\TypeDepenseController::forceDestroy() (voir son
     * docblock) : les lignes App\Models\Conge de cette catégorie sont
     * forcément VIDES à ce stade (destroy() ci-dessus bloque déjà la mise à
     * la corbeille tant qu'un document est déposé), donc les supprimer
     * directement ici est sans perte de donnée.
     */
    public function forceDestroy(int $id): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_conges', 'delete_definitif'), 403);

        $type = TypeConge::onlyTrashed()->findOrFail($id);

        foreach ($type->conges as $conge) {
            $conge->forceDelete();
        }

        $type->forceDelete();

        return back()->with('succes', 'Catégorie de congé supprimée définitivement.');
    }

    /**
     * "Vider la corbeille" : supprime définitivement TOUTES les catégories
     * de congés corbeillées en un clic — même raisonnement que
     * forceDestroy() ci-dessus.
     */
    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_conges', 'delete_definitif'), 403);

        $types = TypeConge::onlyTrashed()->with('conges')->get();

        foreach ($types as $type) {
            foreach ($type->conges as $conge) {
                $conge->forceDelete();
            }

            $type->forceDelete();
        }

        return back()->with('succes', $types->count().' catégorie(s) de congé supprimée(s) définitivement.');
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles (purge automatique) : MÊME cascade (congés rattachés),
     * limitée aux catégories mises à la corbeille depuis plus de $jours
     * jours. Appelée depuis la console (aucun utilisateur authentifié) —
     * sans abort_unless ni redirection.
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $types = TypeConge::onlyTrashed()->with('conges')->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($types as $type) {
            foreach ($type->conges as $conge) {
                $conge->forceDelete();
            }

            $type->forceDelete();
        }

        return ['supprimes' => $types->count(), 'ignores' => 0];
    }

    /** @return array<string, mixed> */
    protected function valider(Request $request, ?TypeConge $type): array
    {
        $donnees = $request->validate([
            'code' => [
                $type ? 'nullable' : 'required', 'string', 'max:50',
                Rule::unique('types_conges', 'code')->ignore($type?->id),
            ],
            'libelle' => ['required', 'string', 'max:150'],
            'ordre' => ['required', 'integer', 'min:0'],
        ]);

        $donnees['actif'] = $request->boolean('actif');

        // `code` ne se modifie jamais après création — sert de clé stable
        // pour l'URL de chaque onglet (voir routes/web.php, `{typeConge:code}`).
        if ($type) {
            unset($donnees['code']);
        }

        return $donnees;
    }
}
