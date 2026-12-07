<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CorbeillesGlobales;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Vue d'ensemble de toutes les corbeilles de l'application (Administration >
 * Corbeilles) — demande explicite du client après discussion sur les
 * insuffisances de la corbeille (voir le docblock de App\Support\
 * CorbeillesGlobales pour le détail). Réservé en dur au rôle admin, comme
 * les autres écrans de la section Administration qui ne passent pas par
 * App\Support\ResourceAccess (voir par exemple le docblock de
 * App\Http\Controllers\SauvegardeController) : cette vue rassemble des
 * compteurs venant de TOUTES les ressources, pas d'une seule, donc pas de
 * droit ResourceAccess unique qui lui corresponde — chaque LIGNE affichée
 * reste, elle, filtrée par le droit de sa propre ressource (voir
 * CorbeillesGlobales::elements()).
 *
 * viderSelection()/restaurerSelection() ci-dessous : actions groupées
 * MULTI-ÉCRANS — demande explicite du client ("la selection de tout les
 * element de cet corbeille avec l'action de tout supprimer ou de tout
 * restaurer"). Chaque case cochée correspond à une LIGNE ENTIÈRE de
 * CorbeillesGlobales::elements() (c'est-à-dire "tout ce qui est actuellement
 * à la corbeille pour cet écran"), jamais à un élément individuel : on ne
 * réinvente donc RIEN ici, on se contente d'appeler, pour chaque ligne
 * cochée, les closures vider()/restaurer() déjà construites par
 * CorbeillesGlobales::action() — qui elles-mêmes appellent directement la
 * méthode EXISTANTE (viderCorbeille()/restaurerGroupe()) du contrôleur
 * propre à cet écran, avec sa logique métier complète (fichiers physiques,
 * garde-fous "verrouillé"/"encore utilisé", historique...) inchangée.
 *
 * Sécurité : CorbeillesGlobales::trouver($cle) est RE-exécuté ici (jamais de
 * confiance dans ce que le navigateur renvoie) — il ré-applique lui-même
 * ResourceAccess::can(...) pour chaque ligne, et chaque méthode de
 * contrôleur appelée contient en plus son propre abort_unless(...) déjà
 * existant (defense in depth, à deux niveaux indépendants).
 */
class CorbeilleGlobaleController extends Controller
{
    public function index(): View
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        return view('gestion.corbeilles.index', [
            'elements' => CorbeillesGlobales::elements(),
            'total' => CorbeillesGlobales::total(),
            // Réglage de la purge automatique, affiché sur cet écran depuis
            // le 07/12/2026 (auparavant dans Paramètres).
            'parametres' => \App\Models\Parametre::actuel(),
        ]);
    }

    /**
     * "Vider la sélection" — supprime DÉFINITIVEMENT tout le contenu actuel
     * de la corbeille de chaque écran coché (équivalent à cliquer "Vider la
     * corbeille" sur chacun de ces écrans, un par un, en un seul clic ici).
     */
    public function viderSelection(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        $donnees = $request->validate([
            'cles' => ['required', 'array', 'min:1'],
            'cles.*' => ['string'],
        ]);

        $ecransTraites = 0;
        $ecransIgnores = 0;

        foreach (array_unique($donnees['cles']) as $cle) {
            $element = CorbeillesGlobales::trouver($cle);

            if (! $element || ! $element['peut_vider_groupe']) {
                $ecransIgnores++;

                continue;
            }

            if ($element['compteur'] > 0) {
                ($element['vider'])();
            }

            $ecransTraites++;
        }

        $message = $ecransTraites.' corbeille(s) vidée(s).';
        if ($ecransIgnores > 0) {
            $message .= ' '.$ecransIgnores.' écran(s) ignoré(s) (action indisponible ou droit insuffisant pour cet écran).';
        }

        return redirect()->route('gestion.corbeilles.index')->with('succes', $message);
    }

    /**
     * "Restaurer la sélection" — restaure tout le contenu actuel de la
     * corbeille de chaque écran coché. Contrairement à viderSelection()
     * ci-dessus (qui ne demande aucun id, "vider" voulant déjà dire "tout
     * ce qui est corbeillé en ce moment"), restaurerGroupe() attend une
     * liste d'ids : CorbeillesGlobales::action() fournit pour cela
     * idsCorbeille(), recalculée ICI au moment de l'action (jamais une
     * liste figée construite plus tôt côté navigateur).
     */
    public function restaurerSelection(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        $donnees = $request->validate([
            'cles' => ['required', 'array', 'min:1'],
            'cles.*' => ['string'],
        ]);

        $elementsRestaures = 0;
        $ecransIgnores = 0;

        foreach (array_unique($donnees['cles']) as $cle) {
            $element = CorbeillesGlobales::trouver($cle);

            if (! $element || ! $element['peut_restaurer_groupe']) {
                $ecransIgnores++;

                continue;
            }

            $ids = ($element['idsCorbeille'])();

            if ($ids !== []) {
                ($element['restaurer'])($ids);
                $elementsRestaures += count($ids);
            }
        }

        $message = $elementsRestaures.' élément(s) restauré(s).';
        if ($ecransIgnores > 0) {
            $message .= ' '.$ecransIgnores.' écran(s) ignoré(s) (action indisponible ou droit insuffisant pour cet écran).';
        }

        return redirect()->route('gestion.corbeilles.index')->with('succes', $message);
    }
}
