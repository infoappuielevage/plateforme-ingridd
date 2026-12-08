<?php

namespace Database\Seeders;

use App\Models\Filiere;
use App\Models\Parametre;
use App\Models\Role;
use App\Models\TypeConge;
use App\Models\User;
use Illuminate\Support\Str;
use App\Support\ResourceAccess;
use Illuminate\Database\Seeder;

/**
 * Valeurs de référence RÉELLES d'INGRIDD (08/12/2026) — voir
 * database/seeders/donnees/ingridd.php : filières (dont ACHAT-LOG, CE,
 * SOCIO-ECO), types de congés, droits des rôles Secrétariat / Comptabilité /
 * Chargées de cours, paramètres de l'établissement.
 *
 * Lancé EN PREMIER par DatabaseSeeder : une installation neuve démarre
 * directement avec la configuration d'INGRIDD (les seeders suivants voient
 * alors ces lignes existantes et ne les remplacent pas).
 *
 * Règle : ne JAMAIS écraser ce qui existe déjà. Rejouer ce seeder sur la
 * base en service ne change rien à ce que le client a modifié depuis les
 * écrans (libellé d'une filière, droits d'un rôle, paramètres) ; il ajoute
 * seulement ce qui manque.
 */
class ReferentielsIngriddSeeder extends Seeder
{
    public function run(): void
    {
        $donnees = require __DIR__.'/donnees/ingridd.php';

        foreach ($donnees['filieres'] as $filiere) {
            Filiere::withTrashed()->firstOrCreate(['code' => $filiere['code']], $filiere + ['actif' => true]);
        }

        foreach ($donnees['types_conges'] as $type) {
            TypeConge::withTrashed()->firstOrCreate(['libelle' => $type['libelle']], $type + ['actif' => true]);
        }

        foreach ($donnees['roles'] as $slug => $role) {
            $existant = Role::query()->where('slug', $slug)->first();
            $permissions = $this->matrice($role['droits']);

            if (! $existant) {
                Role::query()->create(['slug' => $slug, 'name' => $role['nom'], 'permissions' => $permissions]);
            } elseif ($existant->permissions === [] || $existant->permissions === null) {
                // Jamais configuré (voir RoleSeeder) : on applique les droits réels.
                $existant->update(['permissions' => $permissions]);
            }
        }

        foreach ($donnees['administrateurs'] as $compte) {
            if (User::query()->where('email', $compte['email'])->exists()) {
                continue;
            }

            $motDePasse = Str::password(16, symbols: false);
            User::query()->create($compte + ['password' => bcrypt($motDePasse), 'role' => User::ROLE_ADMIN]);

            // E-mail « choisissez votre mot de passe » (si la messagerie est
            // configurée) ; sinon, le mot de passe provisoire affiché sert.
            $erreur = \App\Support\LienMotDePasse::envoyer($compte['email']);
            $this->command?->warn("Compte administrateur créé : {$compte['email']} — mot de passe provisoire : {$motDePasse}");
            $this->command?->line($erreur === null
                ? '  E-mail d\'invitation envoyé à '.$compte['email'].' pour choisir son mot de passe.'
                : '  E-mail non envoyé : '.$erreur.' Notez le mot de passe provisoire (il ne sera plus affiché).');
        }

        // Paramètres : créés s'il n'y en a pas, ou appliqués si la ligne
        // existante n'a jamais été réglée (encore le nom par défaut).
        $parametre = Parametre::query()->first();
        if (! $parametre) {
            Parametre::query()->create($donnees['parametres']);
        } elseif ($parametre->updated_at == $parametre->created_at && $parametre->nom_application !== $donnees['parametres']['nom_application']) {
            $parametre->update($donnees['parametres']);
        }
    }

    /**
     * Matrice complète (toutes ressources × toutes actions, `false` par
     * défaut) à partir de la liste des droits accordés.
     *
     * @param  array<string, array<int, string>>  $droits
     * @return array<string, array<string, bool>>
     */
    protected function matrice(array $droits): array
    {
        $matrice = [];

        foreach (array_keys(ResourceAccess::RESSOURCES) as $ressource) {
            foreach (array_keys(ResourceAccess::ACTIONS) as $action) {
                $matrice[$ressource][$action] = in_array($action, $droits[$ressource] ?? [], true);
            }
        }

        return $matrice;
    }
}
