<?php

namespace App\Support;

use App\Models\Parametre;
use App\Models\Role;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Password;

/**
 * E-mails « choisir / réinitialiser son mot de passe » (08/12/2026).
 *
 * Un seul mécanisme sûr pour tous les cas — création d'un compte (écran
 * Utilisateurs, fiche Personnel, comptes des seeders), réinitialisation par
 * un administrateur, « mot de passe oublié » : un lien personnel à usage
 * unique (Password::sendResetLink), jamais de mot de passe envoyé en clair.
 *
 * Le contenu de l'e-mail (en français, à l'enseigne de la plateforme)
 * s'adapte : « Bienvenue, choisissez votre mot de passe » pour un compte qui
 * ne s'est encore jamais connecté, « Réinitialisation » sinon — voir
 * message(), branché sur ResetPassword::toMailUsing() dans AppServiceProvider.
 */
class LienMotDePasse
{
    /**
     * Envoie le lien. Ne lève JAMAIS d'exception : une configuration mail
     * absente ou erronée ne doit pas faire échouer la création d'un compte.
     *
     * @return string|null message d'erreur lisible, ou null si l'e-mail est parti
     */
    public static function envoyer(string $email): ?string
    {
        try {
            $statut = Password::sendResetLink(['email' => $email]);
        } catch (\Throwable $exception) {
            report($exception);

            return "l'e-mail n'a pas pu partir (".self::raison($exception).'). Vérifiez Paramètres > Messagerie, puis utilisez « Réinitialiser le mot de passe » dans Utilisateurs.';
        }

        return match ($statut) {
            Password::RESET_LINK_SENT => null,
            Password::RESET_THROTTLED => 'un lien vient déjà d\'être envoyé à cette adresse il y a moins d\'une minute.',
            default => 'aucun compte ne correspond à cette adresse.',
        };
    }

    public static function message(User $utilisateur, string $url): MailMessage
    {
        $plateforme = self::nomPlateforme();
        $validite = self::duree((int) config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.expire', 60));
        $premiereFois = $utilisateur->derniere_connexion_at === null;

        $message = (new MailMessage)->greeting('Bonjour '.$utilisateur->name.',');

        if ($premiereFois) {
            $role = Role::query()->where('slug', $utilisateur->role)->value('name');

            $message->subject("Votre compte {$plateforme} est prêt")
                ->line("Un compte vient d'être créé pour vous sur **{$plateforme}**, la plateforme de gestion des archives et documents d'INGRIDD.")
                ->line('Identifiant de connexion : **'.$utilisateur->email.'**'.($role ? ' — profil : **'.$role.'**' : '').'.')
                ->line('Pour activer votre compte, choisissez votre mot de passe :')
                ->action('Choisir mon mot de passe', $url)
                ->line("Ce lien est personnel et valable {$validite}. Passé ce délai, utilisez « Mot de passe oublié » sur la page de connexion.");
        } else {
            $message->subject("Réinitialisation de votre mot de passe {$plateforme}")
                ->line("Une demande de réinitialisation du mot de passe de votre compte **{$plateforme}** a été faite (par vous ou par un administrateur).")
                ->action('Choisir un nouveau mot de passe', $url)
                ->line("Ce lien est valable {$validite} et ne fonctionne qu'une fois.")
                ->line("Si vous n'êtes pas à l'origine de cette demande, ignorez cet e-mail : votre mot de passe actuel reste valable.");
        }

        return $message->salutation("Cordialement,\nL'équipe INGRIDD");
    }

    protected static function nomPlateforme(): string
    {
        try {
            return Parametre::actuel()->nom_application ?: config('app.name');
        } catch (\Throwable) {
            return (string) config('app.name');
        }
    }

    protected static function duree(int $minutes): string
    {
        return match (true) {
            $minutes >= 1440 && $minutes % 1440 === 0 => ($minutes / 1440).' jour'.($minutes / 1440 > 1 ? 's' : ''),
            $minutes >= 60 && $minutes % 60 === 0 => ($minutes / 60).' heure'.($minutes / 60 > 1 ? 's' : ''),
            default => $minutes.' minutes',
        };
    }

    protected static function raison(\Throwable $exception): string
    {
        $texte = $exception->getMessage();

        return match (true) {
            str_contains($texte, 'Connection could not be established'), str_contains($texte, 'Connection refused') => 'serveur d\'envoi injoignable',
            str_contains(strtolower($texte), 'authenticat') => 'identifiant ou mot de passe de la messagerie refusé',
            default => \Illuminate\Support\Str::limit($texte, 120),
        };
    }
}
