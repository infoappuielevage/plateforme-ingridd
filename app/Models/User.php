<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Repris du projet ingridd-platform, adapté à 3 rôles au lieu de 4 (plus de
 * distinction direction/scolarité/secrétariat — hors périmètre ici) :
 *
 * - admin        : tous les droits, toujours (voir App\Support\ResourceAccess::can()).
 * - gestionnaire : gère les documents/catégories/types au quotidien.
 * - consultation : lecture seule (droits exacts définis via Rôles & permissions).
 *
 * `role` est une simple chaîne (le "slug" de App\Models\Role) — pas de clé
 * étrangère, pour permettre à ResourceAccess de fonctionner même si la table
 * `roles` est momentanément vide ou mal configurée (voir ROLE_ADMIN, jamais
 * bloqué par les permissions stockées en base).
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_GESTIONNAIRE = 'gestionnaire';

    public const ROLE_CONSULTATION = 'consultation';

    /**
     * Rôle réservé aux comptes créés automatiquement par
     * App\Http\Controllers\EnseignantController::store() (module "Ressources
     * humaines" > Enseignant, demande explicite du client) — contrairement
     * aux autres rôles, celui-ci n'ouvre JAMAIS l'espace de gestion
     * (`/gestion/*`, voir App\Http\Middleware\RedirigerEnseignantVersPortail)
     * : un enseignant n'accède qu'à son propre espace restreint
     * (`/mon-espace`, voir App\Http\Controllers\Portail\PortailController),
     * quelle que soit la matrice de permissions de son rôle en base (laissée
     * entièrement à "false" par App\Database\Seeders\RoleSeeder — elle ne
     * sert donc à rien ici, le blocage se fait AVANT toute vérification
     * ResourceAccess).
     */
    public const ROLE_ENSEIGNANT = 'enseignant';

    /**
     * `avatar`, `derniere_connexion_at`, `derniere_connexion_ip` et
     * `bloque_at` sont volontairement absents : ils ne doivent jamais être
     * modifiables via un simple ->update() de masse (voir ModifierProfil et
     * JournaliserActiviteConnexion, qui utilisent forceFill(), ainsi que
     * UserController::basculerBlocage() pour `bloque_at`).
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'derniere_connexion_at' => 'datetime',
            'bloque_at' => 'datetime',
        ];
    }

    /**
     * Compte bloqué par un administrateur (voir UserController::
     * basculerBlocage()) — un compte bloqué ne peut plus se connecter
     * (App\Http\Controllers\Auth\AuthController::connexion()) et est
     * immédiatement déconnecté s'il a encore une session active
     * (App\Http\Middleware\RejeterUtilisateurBloque).
     */
    public function estBloque(): bool
    {
        return ! is_null($this->bloque_at);
    }

    /**
     * Sa conversation unique avec l'institution dans la messagerie (voir
     * App\Models\Conversation et App\Http\Controllers\MessagerieController)
     * — null tant qu'aucun administrateur ne lui a jamais écrit.
     */
    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class, 'utilisateur_id');
    }

    /**
     * Libellés affichés (ex. badge de rôle dans la topbar, voir
     * resources/views/layouts/gestion.blade.php) pour les rôles connus du
     * code. Les cinq rôles "organisation" (Direction, Secrétariat,
     * Comptabilité, Patrimoine, Chargées de cours — voir
     * database/seeders/RoleSeeder.php) n'ont pas de constante ROLE_* dédiée
     * ici : contrairement à ROLE_ADMIN (seul rôle avec un traitement à part
     * dans le code, voir App\Support\ResourceAccess/RoleController/
     * UserController), ce sont de simples lignes de App\Models\Role, comme
     * n'importe quel rôle qu'un administrateur créerait lui-même depuis
     * Rôles & permissions — ils restent listés ici uniquement pour un
     * affichage plus lisible que leur slug brut.
     */
    public static function libellesRoles(): array
    {
        return [
            self::ROLE_ADMIN => 'Administrateur',
            self::ROLE_GESTIONNAIRE => 'Gestionnaire',
            self::ROLE_CONSULTATION => 'Consultation',
            self::ROLE_ENSEIGNANT => 'Enseignant',
            'direction' => 'Direction',
            'secretariat' => 'Secrétariat',
            'comptabilite' => 'Comptabilité',
            'patrimoine' => 'Patrimoine',
            'chargees_cours' => 'Chargées de cours',
        ];
    }
}
