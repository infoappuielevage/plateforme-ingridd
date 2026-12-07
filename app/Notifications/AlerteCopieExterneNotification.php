<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Rappel « copie hors serveur » (refonte des sauvegardes, 07/12/2026) —
 * voir App\Support\Sauvegardes\SuiviCopiesExternes. Classe distincte de
 * AlerteSauvegardeNotification : les deux alertes vivent indépendamment
 * (une non lue n'empêche pas l'autre).
 */
class AlerteCopieExterneNotification extends Notification
{
    public function __construct(protected string $description)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'titre' => 'Copie hors serveur à faire',
            'message' => $this->description,
            'icone' => 'bi-cloud-arrow-down',
            'url' => route('gestion.sauvegardes.index'),
        ];
    }
}
