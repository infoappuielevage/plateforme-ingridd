<?php

namespace Database\Seeders;

use App\Models\Enseignant;
use App\Models\Personnel;
use App\Models\Role;
use App\Models\TypePieceEnseignant;
use App\Models\TypePiecePersonnel;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Données de démonstration du module "Ressources humaines" — demande
 * explicite du client : "créer des profils démo pour qu'on voie" (voir le
 * docblock de App\Http\Controllers\PersonnelController/
 * EnseignantController/MonDossierPersonnelController). MÊME PRINCIPE que
 * UserSeeder/DocumentSeeder (voir leurs docblocks) : comptes de test, pas un
 * point de départ à garder en production — VOLONTAIREMENT PAS appelé depuis
 * DatabaseSeeder, à lancer à la demande :
 *
 *     php artisan db:seed --class=RessourcesHumainesDemoSeeder
 *
 * Trois scénarios, pour voir les trois cas que ce module distingue :
 *
 * 1. Fiches Personnel LIÉES À DES COMPTES DÉJÀ EXISTANTS (secrétariat,
 *    chargées de cours — créés par UserSeeder, doit donc tourner APRÈS lui,
 *    simplement ignoré avec un avertissement sinon) : illustre "il y a des
 *    personnel qui ont d'autres rôles dans le système" — tableau de bord
 *    COMPLET, PLUS la carte/le lien "Mon dossier".
 * 2. Nouveaux comptes "agent" SANS AUCUN autre droit (nouveau rôle
 *    'personnel_agent', toutes permissions à `false`, créé ici) : illustre
 *    le tableau de bord SIMPLIFIÉ (voir App\Http\Controllers\
 *    DashboardController::index(), ResourceAccess::roleADesDroits()).
 * 3. Fiches Enseignant démo, SANS AUCUN compte de connexion (demande
 *    explicite du client, voir le docblock de App\Models\Enseignant/
 *    EnseignantController) : illustre aussi la distinction "en poste" /
 *    "candidat à une vacation" (voir App\Models\Enseignant::STATUTS) — une
 *    fiche de chaque statut.
 *
 * Les référentiels de pièces (Référentiels > Types de pièces personnel/
 * enseignant) doivent déjà être seedés (TypePiecePersonnelSeeder/
 * TypePieceEnseignantSeeder, lancés par défaut via DatabaseSeeder) : les
 * cases sont pré-créées via synchroniserCasesRetroactives(), idempotent,
 * plutôt que dupliquer ici la pré-création — voir le docblock de
 * TypePiecePersonnel::synchroniserCasesRetroactives().
 *
 * Mot de passe identique pour les comptes créés ici (voir self::MOT_DE_PASSE,
 * même convention que UserSeeder::MOT_DE_PASSE) : seulement pour la
 * démonstration, jamais en production.
 */
class RessourcesHumainesDemoSeeder extends Seeder
{
    protected const MOT_DE_PASSE = 'password';

    /** Comptes UserSeeder existants à lier (email => [nom, fonction]) — voir UserSeeder::COMPTES. */
    protected const COMPTES_EXISTANTS_A_LIER = [
        'secretariat@ingridd.local' => ['Démo Secrétariat', 'Secrétaire'],
        'chargees.cours@ingridd.local' => ['Démo Chargées de cours', 'Chargée de cours'],
    ];

    /** email => nom — nouveaux comptes "agent dossier uniquement" (scénario 2, voir le docblock de la classe). */
    protected const AGENTS_SANS_AUTRE_DROIT = [
        'agent.accueil@ingridd.local' => ['Démo Agent accueil', 'Agent d\'accueil'],
        'agent.courrier@ingridd.local' => ['Démo Agent courrier', 'Agent courrier'],
    ];

    /**
     * email => [nom, spécialité, statut] — fiches Enseignant démo (scénario
     * 3), SANS AUCUN compte de connexion. `email` sert ici uniquement de clé
     * de démonstration (identifiant lisible), PAS d'identifiant de connexion
     * — contrairement aux scénarios 1/2 ci-dessus, voir le docblock de la
     * classe. Une fiche de chaque statut (voir App\Models\Enseignant::STATUTS)
     * pour illustrer le filtre de EnseignantController::index().
     */
    protected const ENSEIGNANTS_DEMO = [
        'enseignant.demo1@ingridd.local' => ['Démo Enseignant Un', 'Mathématiques', Enseignant::STATUT_EN_POSTE],
        'enseignant.demo2@ingridd.local' => ['Démo Enseignant Deux', 'Informatique', Enseignant::STATUT_CANDIDAT_VACATION],
    ];

    public function run(): void
    {
        $this->lierComptesExistants();
        $this->creerAgentsSansAutreDroit();
        $this->creerEnseignantsDemo();

        // Synchronise les cases de TOUTES les fiches (nouvelles et liées)
        // d'un coup — idempotent, voir le docblock de la classe.
        TypePiecePersonnel::query()->where('actif', true)->get()->each->synchroniserCasesRetroactives();
        TypePieceEnseignant::query()->where('actif', true)->get()->each->synchroniserCasesRetroactives();

        $this->command?->info('Données de démonstration "Ressources humaines" créées/mises à jour (mot de passe des nouveaux comptes : "'.self::MOT_DE_PASSE.'").');
    }

    /** Scénario 1 — voir le docblock de la classe. */
    protected function lierComptesExistants(): void
    {
        foreach (self::COMPTES_EXISTANTS_A_LIER as $email => [$nom, $fonction]) {
            $compte = User::query()->where('email', $email)->first();

            if (! $compte) {
                $this->command?->warn("Compte \"{$email}\" introuvable — lancez d'abord UserSeeder (php artisan db:seed --class=UserSeeder). Ignoré.");

                continue;
            }

            [$prenoms, $nomFamille] = $this->decouperNom($nom);

            Personnel::query()->updateOrCreate(
                ['user_id' => $compte->id],
                [
                    'nom' => $nomFamille,
                    'prenoms' => $prenoms,
                    'email' => $compte->email,
                    'fonction' => $fonction,
                    // Compte PRÉEXISTANT, jamais créé pour cette fiche : ne
                    // doit JAMAIS être supprimé avec elle (voir le docblock
                    // de la migration 2026_10_27_000001_...).
                    'compte_cree_automatiquement' => false,
                ]
            );
        }
    }

    /** Scénario 2 — voir le docblock de la classe. */
    protected function creerAgentsSansAutreDroit(): void
    {
        $role = Role::query()->updateOrCreate(
            ['slug' => 'personnel_agent'],
            [
                'name' => 'Agent (dossier personnel uniquement)',
                // Toutes les actions à `false`, sur TOUTES les ressources —
                // MÊME PRINCIPE que le rôle "enseignant" (voir RoleSeeder) :
                // ce rôle ne sert qu'à se connecter et gérer SON PROPRE
                // dossier (voir MonDossierPersonnelController, qui ne passe
                // jamais par ResourceAccess) — jamais un droit de gestion
                // sur les fiches des AUTRES.
                'permissions' => array_fill_keys(
                    array_keys(\App\Support\ResourceAccess::RESSOURCES),
                    array_fill_keys(array_keys(\App\Support\ResourceAccess::ACTIONS), false)
                ),
            ]
        );

        foreach (self::AGENTS_SANS_AUTRE_DROIT as $email => [$nom, $fonction]) {
            $compte = User::query()->updateOrCreate(
                ['email' => $email],
                ['name' => $nom, 'password' => bcrypt(self::MOT_DE_PASSE), 'role' => $role->slug]
            );

            [$prenoms, $nomFamille] = $this->decouperNom($nom);

            Personnel::query()->updateOrCreate(
                ['user_id' => $compte->id],
                [
                    'nom' => $nomFamille,
                    'prenoms' => $prenoms,
                    'email' => $compte->email,
                    'fonction' => $fonction,
                    'compte_cree_automatiquement' => true,
                ]
            );
        }
    }

    /** Scénario 3 — voir le docblock de la classe. */
    protected function creerEnseignantsDemo(): void
    {
        foreach (self::ENSEIGNANTS_DEMO as $email => [$nom, $specialite, $statut]) {
            [$prenoms, $nomFamille] = $this->decouperNom($nom);

            Enseignant::query()->updateOrCreate(
                ['email' => $email],
                [
                    'nom' => $nomFamille,
                    'prenoms' => $prenoms,
                    'specialite' => $specialite,
                    'statut' => $statut,
                ]
            );
        }
    }

    /**
     * "Démo Agent accueil" -> ["Démo Agent", "accueil"] — fractionnement
     * volontairement simpliste (dernier mot = nom, reste = prénoms) : les
     * noms ci-dessus sont choisis pour rester cohérents ainsi, pas de cas
     * réel à couvrir ici.
     *
     * @return array{0: string, 1: string}
     */
    protected function decouperNom(string $nomComplet): array
    {
        $mots = explode(' ', trim($nomComplet));
        $nom = array_pop($mots);
        $prenoms = implode(' ', $mots) ?: $nom;

        return [$prenoms, $nom];
    }
}
