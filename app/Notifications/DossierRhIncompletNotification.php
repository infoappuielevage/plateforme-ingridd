<?php

namespace App\Notifications;

use App\Models\Enseignant;
use App\Models\Personnel;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Notifications\Notification;

/**
 * Alerte "dossier incomplet" (demande explicite du client : "envoyer une
 * alerte à l'utilisateur si son dossier n'est pas complet") — voir
 * App\Support\AlerteDossierRh pour la logique d'envoi/dédoublonnage.
 *
 * DOUBLE AUDIENCE avec un contenu DIFFÉRENT selon le destinataire (demande
 * explicite : "La personne concernée" ET "L'administrateur (RH)") :
 * `$pourProprietaire` distingue les deux cas plutôt que de créer deux
 * classes de notification quasi identiques.
 *
 * `dossier_type`/`dossier_id` dans toArray() : PAS pour l'affichage, mais
 * pour que App\Support\AlerteDossierRh::marquerAlertesCommeLues() puisse
 * retrouver et marquer comme lues les alertes concernant UN dossier précis
 * (requête JSON sur la colonne `data`) quand celui-ci redevient complet.
 */
class DossierRhIncompletNotification extends Notification
{
    public function __construct(
        private readonly Personnel|Enseignant $dossier,
        private readonly bool $pourProprietaire = false,
    ) {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $type = $this->dossier instanceof Personnel ? 'personnel' : 'enseignant';
        $nom = $this->dossier->nomComplet();

        if ($this->pourProprietaire) {
            $titre = 'Votre dossier est incomplet';
            $message = 'Certaines pièces de votre dossier RH sont encore manquantes — complétez-le dès que possible.';
            // Ni `gestion.mon-dossier-personnel.show` (self-service "Mon
            // dossier" entièrement retiré — demande explicite du client :
            // "retirer Mon dossier : les RH gèrent tout", voir le docblock
            // de Tests\Feature\MonDossierPersonnelControllerTest) ni
            // `portail.tableau-de-bord` (App\Http\Controllers\Portail\
            // PortailController orphelin, voir le docblock de
            // App\Models\User::ROLE_ENSEIGNANT) n'existent plus comme
            // routes : route() lève RouteNotFoundException dès qu'on tente
            // réellement d'envoyer la notification (hors Notification::fake(),
            // qui n'appelle jamais toArray()), ce qui empêchait AUSSI la
            // notification des destinataires alertes_rh censée suivre dans
            // App\Support\AlerteDossierRh::verifierEtNotifier() (l'exception
            // interrompt la méthode avant la boucle `foreach`). On renvoie
            // donc simplement vers le tableau de bord, toujours accessible
            // à tout utilisateur connecté quel que soit son rôle.
            $url = route('gestion.dashboard');
        } else {
            $titre = 'Dossier RH incomplet';
            $message = "Le dossier de {$nom} ({$type}) est incomplet — des pièces manquent encore.";
            $url = $type === 'personnel'
                ? route('gestion.personnel.show', $this->dossier)
                : route('gestion.enseignants.show', $this->dossier);
        }

        return [
            'titre' => $titre,
            'message' => $message,
            'icone' => 'bi-exclamation-diamond-fill',
            'url' => $url,
            'dossier_type' => $type,
            'dossier_id' => $this->dossier->id,
        ];
    }

    /** @return array<string, mixed> */
    public function toWebPush(object $notifiable): array
    {
        $donnees = $this->toArray($notifiable);

        return [
            'title' => $donnees['titre'],
            'body' => $donnees['message'],
            'url' => $donnees['url'],
        ];
    }
}
