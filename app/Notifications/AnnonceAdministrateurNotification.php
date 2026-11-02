<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * À l'origine, le message envoyé par un administrateur depuis
 * Administration > Messagerie > Nouveau message (App\Http\Controllers\
 * MessagerieController::envoyerNouveau(), retiré — voir le docblock de la
 * migration 2026_10_31_000010_supprimer_messagerie.php, "supprime la
 * messagerie de façon générale") à un utilisateur précis, à tous les
 * utilisateurs d'un rôle, ou à tout le monde.
 *
 * Conservée malgré la suppression de la messagerie : simple notification
 * "database" générique (titre + message + icône + url facultative), encore
 * utilisée telle quelle par tests/Feature/NotificationControllerTest.php
 * comme exemple pour vérifier l'affichage de la cloche de notifications —
 * son nom reste celui d'origine plutôt que d'être réétiqueté après coup.
 * Réutilisable sans changement pour une future annonce administrateur qui ne
 * passerait pas par une conversation.
 */
class AnnonceAdministrateurNotification extends Notification
{
    public function __construct(protected string $titre, protected string $message, protected ?string $url = null)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'titre' => $this->titre,
            'message' => $this->message,
            'icone' => 'bi-megaphone-fill',
            'url' => $this->url,
        ];
    }
}
