<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Abonnement/désabonnement "Web Push" du navigateur (demande explicite du
 * client, "intégrer des notifications push") — appelée en JavaScript par
 * resources/views/partials/notifications-push.blade.php (bouton de bascule
 * inclus dans layouts/gestion.blade.php ET layouts/portail.blade.php, voir
 * routes/web.php : ce contrôleur vit dans un groupe de routes à part, HORS
 * des préfixes `gestion.`/`portail.`, pour rester joignable par les DEUX
 * types de comptes — même principe que la route partagée
 * `/documents/{document}/telecharger`).
 *
 * Aucun ResourceAccess ici : n'importe quel compte connecté peut
 * s'abonner/se désabonner à SES PROPRES notifications, aucune ressource
 * d'un autre utilisateur n'est jamais lue ni modifiée.
 */
class PushSubscriptionController extends Controller
{
    public function abonner(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'endpoint' => ['required', 'string'],
            'keys.p256dh' => ['required', 'string'],
            'keys.auth' => ['required', 'string'],
            'navigateur' => ['nullable', 'string', 'max:255'],
        ]);

        PushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $donnees['endpoint'])],
            [
                'user_id' => $request->user()->id,
                'endpoint' => $donnees['endpoint'],
                'cle_publique' => $donnees['keys']['p256dh'],
                'jeton_auth' => $donnees['keys']['auth'],
                'navigateur' => $donnees['navigateur'] ?? null,
            ]
        );

        return response()->json(['statut' => 'abonne']);
    }

    public function desabonner(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'endpoint' => ['required', 'string'],
        ]);

        PushSubscription::where('user_id', $request->user()->id)
            ->where('endpoint_hash', hash('sha256', $donnees['endpoint']))
            ->delete();

        return response()->json(['statut' => 'desabonne']);
    }
}
