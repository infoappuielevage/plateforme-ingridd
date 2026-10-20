<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Models\TypeFicheRenseignement;
use App\Support\ResourceAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Référentiel des types de fiche de renseignement — voir le docblock de la
 * migration 2026_10_31_000004_create_types_fiche_renseignement_table.php
 * pour le contexte complet. MIROIR volontaire de App\Http\Controllers\
 * TypePieceEnseignantController.
 */
class TypeFicheRenseignementController extends Controller
{
    use ListeTriable;

    public function index(Request $request): View
    {
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'view'), 403);

        $corbeille = $request->boolean('corbeille');

        $colonnesTriables = $this->colonnesTriables();
        $triResolu = $this->resoudreTri($request, $colonnesTriables, 'ordre', 'asc');

        $requete = TypeFicheRenseignement::query()->when($corbeille, fn ($q) => $q->onlyTrashed());
        $this->appliquerTri($requete, $colonnesTriables, $triResolu);

        $types = $requete->paginate(8)->withQueryString();

        return view('gestion.types-fiche-renseignement.index', [
            'types' => $types,
            'corbeille' => $corbeille,
            'corbeillePeutEtreVidee' => $corbeille && TypeFicheRenseignement::onlyTrashed()->exists(),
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
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'create'), 403);

        return view('gestion.types-fiche-renseignement.form', ['type' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'create'), 403);

        $type = TypeFicheRenseignement::create($this->valider($request, null));
        $type->synchroniserCasesRetroactives();

        return redirect()->route('gestion.types-fiche-renseignement.index')->with('succes', 'Type de fiche ajouté.');
    }

    public function edit(TypeFicheRenseignement $typeFicheRenseignement): View
    {
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'edit'), 403);

        return view('gestion.types-fiche-renseignement.form', ['type' => $typeFicheRenseignement]);
    }

    public function update(Request $request, TypeFicheRenseignement $typeFicheRenseignement): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'edit'), 403);

        $typeFicheRenseignement->update($this->valider($request, $typeFicheRenseignement));
        $typeFicheRenseignement->synchroniserCasesRetroactives();

        return redirect()->route('gestion.types-fiche-renseignement.index')->with('succes', 'Type de fiche modifié.');
    }

    public function destroy(TypeFicheRenseignement $typeFicheRenseignement): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'delete'), 403);

        if ($typeFicheRenseignement->fiches()->whereNotNull('document_id')->exists()) {
            return back()->withErrors([
                'suppression' => 'Ce type est encore utilisé par au moins un document déposé : impossible de le mettre à la corbeille.',
            ]);
        }

        $typeFicheRenseignement->delete();

        return back()->with('succes', 'Type de fiche mis à la corbeille.');
    }

    public function restore(int $id): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'delete'), 403);

        $type = TypeFicheRenseignement::onlyTrashed()->findOrFail($id);
        $type->restore();
        $type->synchroniserCasesRetroactives();

        return back()->with('succes', 'Type de fiche restauré.');
    }

    public function forceDestroy(int $id): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'delete_definitif'), 403);

        TypeFicheRenseignement::onlyTrashed()->findOrFail($id)->forceDelete();

        return back()->with('succes', 'Type de fiche supprimé définitivement.');
    }

    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'delete_definitif'), 403);

        $types = TypeFicheRenseignement::onlyTrashed()->get();

        foreach ($types as $type) {
            $type->forceDelete();
        }

        return back()->with('succes', $types->count().' type(s) de fiche supprimé(s) définitivement.');
    }

    protected function valider(Request $request, ?TypeFicheRenseignement $type): array
    {
        $donnees = $request->validate([
            'code' => [
                $type ? 'nullable' : 'required', 'string', 'max:50',
                Rule::unique('types_fiche_renseignement', 'code')->ignore($type?->id),
            ],
            'libelle' => ['required', 'string', 'max:150'],
            'ordre' => ['required', 'integer', 'min:0'],
        ]);

        $donnees['lie_a_filiere'] = $request->boolean('lie_a_filiere');
        $donnees['actif'] = $request->boolean('actif');

        if ($type) {
            unset($donnees['code']);

            // lie_a_filiere ne se modifie jamais après création : changer ce
            // drapeau sur un type qui a déjà des cases rendrait la liste de
            // cases existante incohérente avec les filières actuelles (voir
            // le docblock de la migration 2026_10_31_000004_...) — même
            // principe que niveau_id/filiere_id figés sur App\Models\Programme.
            unset($donnees['lie_a_filiere']);
        }

        return $donnees;
    }
}
