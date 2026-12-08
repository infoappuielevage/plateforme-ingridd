<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Fin d'un import du suivi des étudiants (voir App\Support\Etudiants\ImportSuivi) — bilan dans la cloche. */
class ImportSuiviTermineNotification extends Notification
{
    public function __construct(protected string $message, protected bool $avecErreurs)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'titre' => $this->avecErreurs ? 'Import du suivi terminé (lignes ignorées)' : 'Import du suivi terminé',
            'message' => $this->message,
            'icone' => 'bi-file-earmark-arrow-up',
            'url' => route('gestion.etudiants.import.formulaire').'#rapport-suivi',
        ];
    }
}
