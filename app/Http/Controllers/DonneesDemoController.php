<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\DonneesDemo;
use App\Support\Sauvegardes\ServiceSauvegarde;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Administration > Système > Données de démonstration (07/12/2026) —
 * repère et nettoie ce que les seeders de démonstration ont laissé (voir
 * App\Support\DonneesDemo), pour une plateforme de production propre.
 * Réservé en dur à l'administrateur.
 *
 * Toute suppression est précédée d'une sauvegarde de la base (« sauvegarde-
 * base-avant-nettoyage-demo-... ») : une erreur reste réparable depuis
 * Administration > Sauvegardes.
 */
class DonneesDemoController extends Controller
{
    public function __construct(protected DonneesDemo $donneesDemo)
    {
    }

    public function index(): View
    {
        $this->autoriser();

        return view('gestion.donnees-demo.index', [
            'inventaire' => $this->donneesDemo->inventaire(),
            'adminsParDefaut' => DonneesDemo::administrateursAvecMotDePasseParDefaut(),
        ]);
    }

    public function supprimerContenus(): RedirectResponse
    {
        $this->autoriser();

        if ($erreur = $this->sauvegarderAvant()) {
            return back()->withErrors(['demo' => $erreur]);
        }

        $resultat = $this->donneesDemo->supprimerContenus();

        if ($resultat === []) {
            return back()->with('succes', 'Aucun contenu de démonstration à supprimer.');
        }

        $detail = collect($resultat)->map(fn (int $n, string $table) => str_replace('_', ' ', $table)." : {$n}")->implode(', ');

        return back()->with('succes', "Contenus de démonstration supprimés ({$detail}).");
    }

    public function neutraliserComptes(Request $request): RedirectResponse
    {
        $this->autoriser();

        $ids = array_map('intval', (array) $request->input('comptes', []));

        if ($ids === []) {
            return back()->withErrors(['demo' => 'Cochez au moins un compte.']);
        }

        if ($erreur = $this->sauvegarderAvant()) {
            return back()->withErrors(['demo' => $erreur]);
        }

        $nombre = $this->donneesDemo->neutraliserComptes($ids);

        return back()->with('succes', "{$nombre} compte(s) de démonstration bloqué(s), avec un nouveau mot de passe aléatoire. Les fiches RH de démonstration ont été supprimées.");
    }

    public function supprimerSauvegardes(): RedirectResponse
    {
        $this->autoriser();

        $fichiers = $this->donneesDemo->supprimerSauvegardesFactices();

        return back()->with('succes', count($fichiers).' fausse(s) sauvegarde(s) de démonstration supprimée(s).');
    }

    /** Sauvegarde de la base juste avant un nettoyage ; message d'erreur ou null. */
    protected function sauvegarderAvant(): ?string
    {
        @set_time_limit(0);

        $service = app(ServiceSauvegarde::class);

        try {
            $etat = $service->etat();
            $etat->demarrer('sauvegarde', 'Sauvegarde avant nettoyage des données de démonstration', Auth::user()?->name);
        } catch (\Throwable $exception) {
            return $exception->getMessage();
        }

        $reussie = $service->executerEnArrierePlan($etat, function ($suivi) use ($service) {
            $resultat = $service->creer('base', $suivi, 'avant-nettoyage-demo');

            return ["Sauvegarde créée : {$resultat['fichier']}.", $resultat['fichier']];
        });

        return $reussie ? null : 'Nettoyage annulé : la sauvegarde préalable de la base a échoué. '.($etat->etat()['message'] ?? '');
    }

    protected function autoriser(): void
    {
        abort_unless(Auth::user()?->role === User::ROLE_ADMIN, 403);
    }
}
