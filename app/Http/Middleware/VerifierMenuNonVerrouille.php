<?php

namespace App\Http\Middleware;

use App\Support\ResourceAccess;
use App\Support\VerrouillageMenu;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloque l'accès à un écran dont le menu a été verrouillé par un
 * administrateur (voir App\Support\VerrouillageMenu) — demande explicite du
 * client ("un menu verrouiller est visible mais innaccessible"). Posé UNE
 * SEULE FOIS sur le groupe `web` global (bootstrap/app.php), même principe
 * que App\Http\Middleware\RejeterUtilisateurBloque : il retrouve lui-même la
 * ressource concernée à partir du nom de la route courante (voir
 * VerrouillageMenu::ressourcePourRoute()), donc pas besoin de le répéter sur
 * chacun des ~50 groupes de routes gestion.* dans routes/web.php.
 *
 * Bloque TOUT LE MONDE, y compris le rôle admin qui a posé le verrou
 * lui-même (confirmé explicitement par le client via AskUserQuestion) —
 * contrairement à App\Support\ResourceAccess::can(), qui donne toujours
 * raison à l'admin : c'est précisément pour ça que ce verrou est un
 * mécanisme SÉPARÉ, jamais accroché à can() (voir le docblock de
 * VerrouillageMenu). L'écran Administration > Paramètres reste, lui,
 * TOUJOURS accessible (voir VerrouillageMenu::SEGMENTS_NON_VERROUILLABLES) :
 * l'admin peut donc toujours revenir déverrouiller ce qu'il vient de
 * verrouiller.
 *
 * 423 Locked (et non 403) : le contenu existe bel et bien, l'accès est
 * seulement temporairement bloqué — sémantique HTTP plus précise qu'un 403
 * générique, affichée via resources/views/gestion/menu-verrouille.blade.php
 * (même esprit que App\Http\Controllers\MaintenanceController pour le mode
 * maintenance global).
 */
class VerifierMenuNonVerrouille
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if (! $route) {
            return $next($request);
        }

        $ressource = VerrouillageMenu::ressourcePourRoute($route->getName(), $route->parameters());

        if ($ressource && VerrouillageMenu::estVerrouille($ressource)) {
            return response()->view('gestion.menu-verrouille', [
                'libelle' => ResourceAccess::RESSOURCES[$ressource] ?? $ressource,
            ], 423);
        }

        return $next($request);
    }
}
