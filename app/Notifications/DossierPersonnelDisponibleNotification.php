<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Prévient un utilisateur qu'une fiche "Personnel" (module "Ressources
 * humaines") vient d'être LIÉE à son compte EXISTANT — cas distinct de
 * App\Notifications\CompteCreeNotification (compte créé EN MÊME TEMPS que
 * la fiche) : ici, la personne avait déjà un compte pour un autre usage de
 * la plateforme (secrétariat, chargée de cours...), voir le docblock de
 * App\Http\Controllers\PersonnelController::store() et de la migration
 * 2026_10_27_000001_add_compte_cree_automatiquement_to_personnels_table.php.
 * Jamais de lien "mot de passe" ici (contrairement à CompteCreeNotification)
 * : la personne a déjà un mot de passe, elle n'en a pas besoin d'un nouveau.
 */
class DossierPersonnelDisponibleNotification extends Notification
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
            'titre' => 'Dossier personnel disponible',
            // Corrigé le 07/12/2026 : "Mon dossier" a été retiré (les RH
            // gèrent tout) et sa route n'existe plus — route() levait une
            // erreur à l'envoi. Lien vers le tableau de bord.
            'message' => 'Un dossier personnel RH a été créé et associé à votre compte. Les Ressources humaines le gèrent pour vous.',
            'icone' => 'bi-folder2-open',
            'url' => route('gestion.dashboard'),
        ];
    }
}
