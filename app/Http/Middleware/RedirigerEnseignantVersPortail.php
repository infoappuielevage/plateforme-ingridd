<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Empêche un compte "enseignant" (voir App\Models\User::ROLE_ENSEIGNANT)
 * d'ouvrir l'espace de gestion (`/gestion/*`) — demande explicite du client :
 * "les enseignants pourront SEULEMENT se connecter à leur compte pour
 * intégrer leur document ou pour actualiser les informations de leur
 * compte ou pour télécharger un document", jamais le reste de la
 * plateforme.
 *
 * Nécessaire en plus de la matrice App\Support\ResourceAccess (laissée
 * entièrement à "false" pour ce rôle, voir database/seeders/RoleSeeder.php) :
 * ResourceAccess ne protège QUE les écrans qui vérifient explicitement un
 * droit de ressource — tableau de bord, "Mon profil", notifications,
 * messagerie restent ouverts à N'IMPORTE QUEL utilisateur connecté, quel que
 * soit son rôle (voir leurs contrôleurs respectifs, aucun abort_unless
 * ResourceAccess). Sans ce middleware, un enseignant pourrait donc malgré
 * tout consulter ces écrans génériques — ce blocage-ci coupe l'accès à TOUT
 * le préfixe `/gestion`, sans exception, avant même d'atteindre le
 * contrôleur visé.
 *
 * Posé sur le groupe de routes `gestion.*` (voir routes/web.php), jamais sur
 * le groupe `web` global : contrairement à
 * App\Http\Middleware\RejeterUtilisateurBloque (qui doit couvrir aussi les
 * routes hors `/gestion`, comme le téléchargement d'un document), ce
 * contrôle-ci ne concerne QUE l'espace de gestion lui-même — l'espace
 * personnel de l'enseignant (`/mon-espace`, voir
 * App\Http\Controllers\Portail\PortailController et
 * App\Http\Middleware\RestreindrePortailAuxEnseignants) a ses propres routes,
 * hors de ce préfixe.
 */
class RedirigerEnseignantVersPortail
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::user()?->role === User::ROLE_ENSEIGNANT) {
            // Vers le tableau de bord (nouvelle page d'accueil de l'espace
            // enseignant, demande explicite du client, voir le docblock de
            // PortailController::tableauDeBord()), plus "Mon profil" qui
            // n'est qu'un simple formulaire.
            return redirect()->route('portail.tableau-de-bord');
        }

        return $next($request);
    }
}
