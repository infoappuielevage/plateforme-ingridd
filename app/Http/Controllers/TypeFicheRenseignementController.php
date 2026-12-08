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

        $types = $requete->paginate(\App\Support\ParPage::valeur(8))->withQueryString();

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

    /**
     * Mise à la corbeille groupée (sélection multiple sur la liste) —
     * demande explicite du client, même modèle que App\Http\Controllers\
     * ReferentielController::mettreCorbeilleGroupee() : une ligne encore
     * utilisée (voir destroy() ci-dessus) est IGNORÉE en silence plutôt que
     * de faire échouer toute la sélection.
     */
    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypeFicheRenseignement::query()->whereIn('id', $donnees['ids'])->get();

        $mis = 0;
        $ignores = 0;
        foreach ($types as $type) {
            if ($type->fiches()->whereNotNull('document_id')->exists()) {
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
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'delete'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypeFicheRenseignement::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

        foreach ($types as $type) {
            $type->restore();
            $type->synchroniserCasesRetroactives();
        }

        return back()->with('succes', $this->messageGroupe($types->count(), 'restauré(e)(s)'));
    }

    /** Suppression définitive groupée — même raisonnement que forceDestroy() ci-dessus (aucun garde-fou). */
    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('types_fiches_renseignement', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $types = TypeFicheRenseignement::onlyTrashed()->whereIn('id', $donnees['ids'])->get();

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
        $types = TypeFicheRenseignement::onlyTrashed()->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($types as $type) {
            $type->forceDelete();
        }

        return ['supprimes' => $types->count(), 'ignores' => 0];
    }

    protected function valider(Request $request, ?TypeFicheRenseignement $type): array
    {
        $donnees = $request->validate([
            // BUG CORRIGÉ ICI : l'unicité ignorait les lignes à la corbeille,
            // alors que la table n'a plus de contrainte unique brute en base
            // (voir le docblock de la migration create_types_fiche_renseignement_table) —
            // sans ce ->whereNull('deleted_at'), impossible de recréer un
            // type dont l'ancien est seulement à la corbeille.
            'code' => [
                $type ? 'nullable' : 'required', 'string', 'max:50',
                Rule::unique('types_fiche_renseignement', 'code')
                    ->where(fn ($q) => $q->whereNull('deleted_at'))
                    ->ignore($type?->id),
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
