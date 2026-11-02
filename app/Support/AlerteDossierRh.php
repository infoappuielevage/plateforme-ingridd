<?php

namespace App\Support;

use App\Models\Enseignant;
use App\Models\Personnel;
use App\Models\Role;
use App\Models\User;
use App\Notifications\DossierRhIncompletNotification;
use Illuminate\Support\Collection;

/**
 * Alerte "dossier RH incomplet" (demande explicite du client : "envoyer une
 * alerte à l'utilisateur si son dossier n'est pas complet") — déclenchée à
 * la CONNEXION (choix explicite du client, "Affichage à la connexion
 * (recommandé)"), voir App\Listeners\JournaliserActiviteConnexion, plutôt
 * que par une tâche planifiée (évite toute dépendance à un Planificateur de
 * tâches Windows/`php artisan schedule:run` tournant en continu, non garanti
 * sur le poste du client — même limite déjà documentée dans
 * routes/console.php pour les autres commandes planifiées de ce projet).
 */
class AlerteDossierRh
{
    /**
     * Appelée à chaque connexion réussie. Si l'utilisateur connecté a un
     * dossier Personnel lié (voir Personnel::$user_id) et que celui-ci est
     * incomplet, notifie la personne concernée ET les administrateurs/rôles
     * habilités (ressource "alertes_rh", voir
     * App\Support\ResourceAccess::RESSOURCES) — demande explicite du client :
     * "La personne concernée" + "L'administrateur (RH)" +
     * "intégrer également dans les rôles et permissions".
     *
     * PLUS de recherche côté Enseignant ici (contrairement à l'origine) :
     * un enseignant n'a plus aucun compte de connexion (voir le docblock de
     * App\Models\Enseignant et la migration
     * 2026_10_31_000011_retirer_comptes_enseignants.php qui a retiré
     * `enseignants.user_id`) — cette méthode n'est donc appelée qu'à la
     * connexion d'un compte Personnel, jamais Enseignant. Les AUTRES
     * méthodes de cette classe (apresModificationDossier(), notamment)
     * restent, elles, utilisables pour un Enseignant : elles reçoivent déjà
     * une instance résolue en paramètre, indépendamment de tout compte — voir
     * EnseignantController::uploaderFichier()/supprimerFichier().
     *
     * Dédoublonnage : ne renvoie PAS l'alerte à quelqu'un qui en a déjà une
     * NON LUE pour ce même dossier précis — même principe que la commande
     * App\Console\Commands\VerifierAlertes ("renotifie après que l'alerte
     * précédente a été lue"), pour ne pas spammer à chaque connexion.
     */
    public static function verifierEtNotifier(User $utilisateur): void
    {
        $dossier = Personnel::where('user_id', $utilisateur->id)->first();

        if (! $dossier || $dossier->estComplet()) {
            return;
        }

        if (! self::dejaAlerte($utilisateur, $dossier)) {
            $utilisateur->notify(new DossierRhIncompletNotification($dossier, pourProprietaire: true));
        }

        foreach (self::destinatairesAlertesRh($utilisateur) as $destinataire) {
            if (! self::dejaAlerte($destinataire, $dossier)) {
                $destinataire->notify(new DossierRhIncompletNotification($dossier, pourProprietaire: false));
            }
        }
    }

    /**
     * Les administrateurs reçoivent TOUJOURS ces alertes (même principe que
     * ResourceAccess::can(), "le rôle admin a toujours tous les droits"),
     * plus tout rôle personnalisé auquel un administrateur a explicitement
     * coché "Voir" sur la ressource "alertes_rh" dans Paramètres -> Rôles &
     * permissions.
     *
     * @return Collection<int, User>
     */
    public static function destinatairesAlertesRh(User $exclure): Collection
    {
        $slugs = Role::query()->pluck('slug')
            ->filter(fn (string $slug) => ResourceAccess::roleAUnDroit($slug, 'alertes_rh', 'view'))
            ->push(User::ROLE_ADMIN)
            ->unique();

        return User::query()
            ->whereIn('role', $slugs)
            ->where('id', '!=', $exclure->id)
            ->get();
    }

    /**
     * Marque comme lues toutes les alertes "dossier incomplet" NON LUES
     * concernant précisément `$dossier` (owner ET admins confondus) —
     * appelée dès que le dossier redevient complet (voir
     * apresModificationDossier() ci-dessous), pour que la cloche ne
     * continue pas d'afficher une alerte qui n'a plus lieu d'être.
     */
    public static function marquerAlertesCommeLues(Personnel|Enseignant $dossier): void
    {
        $type = $dossier instanceof Personnel ? 'personnel' : 'enseignant';

        \Illuminate\Notifications\DatabaseNotification::query()
            ->where('type', DossierRhIncompletNotification::class)
            ->whereNull('read_at')
            ->where('data->dossier_type', $type)
            ->where('data->dossier_id', $dossier->id)
            ->update(['read_at' => now()]);
    }

    /**
     * À appeler après tout dépôt/retrait de pièce sur un dossier (voir les 8
     * méthodes uploaderFichier()/supprimerFichier() concernées, dans
     * PersonnelController, EnseignantController, MonDossierPersonnelController
     * et Portail\PortailController) :
     *
     * - si le dossier était validé, la validation est AUTOMATIQUEMENT levée
     *   (demande implicite : une validation ne doit pas survivre à une
     *   modification du contenu du dossier qu'elle couvrait) ;
     * - si le dossier est maintenant complet, les alertes "incomplet" en
     *   cours pour ce dossier sont marquées comme lues.
     */
    public static function apresModificationDossier(Personnel|Enseignant $dossier): void
    {
        $dossier->refresh();

        if ($dossier->estValide()) {
            $dossier->forceFill([
                'valide_le' => null,
                'valide_par_id' => null,
            ])->save();
        }

        if ($dossier->estComplet()) {
            self::marquerAlertesCommeLues($dossier);
        }
    }

    protected static function dejaAlerte(User $destinataire, Personnel|Enseignant $dossier): bool
    {
        $type = $dossier instanceof Personnel ? 'personnel' : 'enseignant';

        return $destinataire->unreadNotifications()
            ->where('type', DossierRhIncompletNotification::class)
            ->where('data->dossier_type', $type)
            ->where('data->dossier_id', $dossier->id)
            ->exists();
    }
}
