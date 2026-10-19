<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Prévient un utilisateur que son compte vient d'être créé automatiquement
 * en même temps que sa fiche "Personnel"/"Enseignant" (module "Ressources
 * humaines", voir App\Http\Controllers\PersonnelController::store()/
 * EnseignantController::store()) — demande explicite du client, "chaque
 * personnel aura son compte sur la plateforme". MÊME PRINCIPE que
 * App\Notifications\MotDePasseReinitialiseParAdminNotification (simple
 * rappel dans la cloche de notifications, le lien de définition du mot de
 * passe partant toujours par email via Illuminate\Auth\Notifications\ResetPassword,
 * déclenché par Password::sendResetLink()), avec un message adapté à une
 * création de compte plutôt qu'à une réinitialisation.
 */
class CompteCreeNotification extends Notification
{
    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'titre' => 'Compte créé',
            'message' => 'Votre compte vient d\'être créé. Consultez votre email pour définir votre mot de passe.',
            'icone' => 'bi-person-check-fill',
            'url' => null,
        ];
    }
}
