<?php

namespace App\Notifications;

use App\Models\Enseignant;
use App\Models\Personnel;
use App\Notifications\Channels\WebPushChannel;
use Illuminate\Notifications\Notification;

/**
 * Prévient le PROPRIÉTAIRE du dossier que l'administrateur vient de le
 * valider (demande explicite du client : "permettre à l'administrateur de
 * valider le dossier d'un agent ou d'un enseignant si le dossier est
 * complet") — voir PersonnelController::valider()/EnseignantController::valider().
 * Contrairement à DossierRhIncompletNotification, une seule audience ici :
 * seul le propriétaire du dossier est concerné.
 */
class DossierRhValideNotification extends Notification
{
    public function __construct(private readonly Personnel|Enseignant $dossier)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        // Corrigé le 07/12/2026 : les routes "Mon dossier" et "portail"
        // n'existent plus (même cas que DossierRhIncompletNotification) —
        // route() levait une erreur et la validation d'un dossier dont
        // l'agent a un compte échouait. Lien vers le tableau de bord,
        // accessible à tout compte connecté.
        $url = route('gestion.dashboard');

        return [
            'titre' => 'Dossier validé',
            'message' => 'Votre dossier RH a été vérifié et validé par un administrateur.',
            'icone' => 'bi-patch-check-fill',
            'url' => $url,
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
