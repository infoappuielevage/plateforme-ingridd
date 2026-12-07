<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Mode maintenance (Administration > Mode maintenance) — demande explicite
 * du client ("également une option maintenance"), à activer AVANT une mise
 * à jour de l'application (voir App\Http\Controllers\MiseAJourController)
 * ou toute autre intervention technique sur le serveur, pour que les
 * utilisateurs voient une page d'attente plutôt qu'une erreur ou des
 * données à moitié mises à jour pendant l'opération. Réservé en dur au rôle
 * admin, comme Sauvegardes/Corbeilles (voir leurs contrôleurs).
 *
 * S'appuie entièrement sur le mécanisme NATIF de Laravel (commandes
 * `down`/`up`, déjà middleware par défaut — voir
 * \Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance,
 * présent globalement sans configuration supplémentaire dans bootstrap/
 * app.php) plutôt que de réinventer un mécanisme maison : aucune nouvelle
 * table, aucun nouveau fichier de config, juste un écran pour piloter ce que
 * `php artisan down`/`php artisan up` font déjà très bien en ligne de
 * commande (demande implicite du client : le faire SANS avoir à ouvrir une
 * invite de commandes sur le serveur).
 *
 * Lien de contournement (`--secret`) : la maintenance Laravel bloque TOUTES
 * les requêtes, y compris celles d'un administrateur déjà connecté (le
 * middleware ci-dessus s'exécute avant même la vérification de session) —
 * sans ce lien, l'administrateur qui vient d'activer la maintenance
 * resterait lui-même bloqué dehors. activer() en génère un automatiquement
 * et redirige IMMÉDIATEMENT le navigateur dessus : Laravel reconnaît cette
 * URL précise même en maintenance (voir PreventRequestsDuringMaintenance::
 * handle()), y dépose un cookie de contournement, puis renvoie vers l'accueil
 * — l'administrateur qui vient de cliquer "Activer" ne voit donc JAMAIS la
 * page de maintenance lui-même. index() relit ensuite ce même secret
 * directement depuis storage/framework/down (où Laravel le stocke déjà) pour
 * l'afficher en permanence tant que la maintenance reste active : la
 * personne peut revenir sur cet écran, copier le lien et le transmettre à un
 * autre administrateur si besoin, sans jamais avoir à le noter sur le
 * moment.
 */
class MaintenanceController extends Controller
{
    public function index(): View
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        $actif = app()->isDownForMaintenance();
        $lienContournement = null;
        $activeDepuis = null;

        if ($actif) {
            // Lu directement depuis le fichier que la commande `down` a déjà
            // écrit (format JSON natif de Laravel) — jamais recalculé/stocké
            // ailleurs par ce contrôleur, pour ne jamais désynchroniser
            // l'affichage de la VRAIE valeur en vigueur.
            $cheminDown = storage_path('framework/down');
            $donnees = is_file($cheminDown)
                ? (json_decode((string) file_get_contents($cheminDown), true) ?? [])
                : [];

            if (! empty($donnees['secret'])) {
                $lienContournement = url($donnees['secret']);
            }

            if (! empty($donnees['time'])) {
                $activeDepuis = Carbon::createFromTimestamp($donnees['time']);
            }
        }

        return view('gestion.maintenance.index', [
            'actif' => $actif,
            'lienContournement' => $lienContournement,
            'activeDepuis' => $activeDepuis,
        ]);
    }

    public function activer(): RedirectResponse
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        // Généré ici (jamais choisi par l'administrateur) : une valeur
        // longue et imprévisible, comme Laravel le recommande pour ce
        // paramètre (sinon n'importe qui pourrait deviner l'URL de
        // contournement et accéder à la plateforme pendant la maintenance).
        $secret = Str::random(40);

        try {
            Artisan::call('down', [
                '--secret' => $secret,
                // Indique aux navigateurs/robots de revenir dans 60 secondes
                // (en-tête Retry-After de la réponse 503) — purement
                // informatif, ne ferme/rouvre rien automatiquement :
                // l'administrateur garde la main via désactiver() ci-dessous.
                '--retry' => 60,
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors([
                'maintenance' => 'Erreur inattendue : '.$exception->getMessage(),
            ]);
        }

        // Voir le docblock de la classe : redirige l'administrateur lui-même
        // tout de suite vers son propre lien de contournement, pour qu'il ne
        // se retrouve jamais bloqué dehors par la maintenance qu'il vient
        // d'activer. Laravel dépose le cookie de contournement puis renvoie
        // vers "/", qui redirige à son tour vers le tableau de bord pour un
        // utilisateur déjà connecté (voir routes/web.php).
        return redirect($secret);
    }

    public function desactiver(): RedirectResponse
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);

        try {
            Artisan::call('up');
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors([
                'maintenance' => 'Erreur inattendue : '.$exception->getMessage(),
            ]);
        }

        return redirect()->route('gestion.maintenance.index')->with('succes', 'Mode maintenance désactivé — la plateforme est de nouveau accessible à tous.');
    }
}
