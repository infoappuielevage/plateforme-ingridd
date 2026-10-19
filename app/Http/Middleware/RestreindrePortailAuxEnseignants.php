<?php

namespace App\Http\Middleware;

use App\Models\Enseignant;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pendant de App\Http\Middleware\RedirigerEnseignantVersPortail : réserve
 * l'espace personnel (`/mon-espace`, voir
 * App\Http\Controllers\Portail\PortailController) aux seuls comptes
 * "enseignant" — un administrateur/gestionnaire qui taperait directement
 * l'URL est renvoyé vers son tableau de bord habituel plutôt que de voir un
 * espace qui ne le concerne pas.
 *
 * Résout aussi la fiche App\Models\Enseignant liée (via `user_id`, voir son
 * docblock) et la dépose sur la requête (voir Enseignant::class) pour que
 * App\Http\Controllers\Portail\PortailController n'ait jamais à refaire
 * cette résolution lui-même — abort(403) dans le cas théorique d'un compte
 * "enseignant" sans fiche liée (ne devrait jamais arriver : la fiche et le
 * compte sont toujours créés ensemble, voir EnseignantController::store()).
 */
class RestreindrePortailAuxEnseignants
{
    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = Auth::user();

        if ($utilisateur?->role !== User::ROLE_ENSEIGNANT) {
            return redirect()->route('gestion.dashboard');
        }

        $enseignant = Enseignant::query()->where('user_id', $utilisateur->id)->first();

        abort_unless($enseignant, 403, 'Aucun dossier enseignant n\'est rattaché à ce compte — contactez l\'administrateur.');

        $request->attributes->set('enseignantConnecte', $enseignant);

        return $next($request);
    }
}
