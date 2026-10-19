<?php

namespace Tests\Feature;

use App\Models\Enseignant;
use App\Models\Personnel;
use App\Models\Role;
use App\Models\TypePieceEnseignant;
use App\Models\TypePiecePersonnel;
use App\Models\User;
use Database\Seeders\RessourcesHumainesDemoSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * database/seeders/RessourcesHumainesDemoSeeder.php — "créer des profils
 * démo pour qu'on voie" (demande explicite du client, voir le docblock de la
 * classe testée). Couvre les trois scénarios qu'elle illustre, son
 * idempotence (updateOrCreate partout), et le cas où UserSeeder n'a pas
 * encore tourné (ignoré avec un avertissement, pas une erreur).
 */
class RessourcesHumainesDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_sans_userseeder_prealable_le_scenario_de_liaison_est_ignore_sans_erreur(): void
    {
        // Référentiels requis par la classe (voir son docblock) — sans
        // UserSeeder, qui crée normalement secretariat@ingridd.local/
        // chargees.cours@ingridd.local.
        $this->seed(\Database\Seeders\TypePiecePersonnelSeeder::class);
        $this->seed(\Database\Seeders\TypePieceEnseignantSeeder::class);

        $this->seed(RessourcesHumainesDemoSeeder::class);

        // Rien ne doit planter, et aucune fiche "fantôme" (sans compte à
        // lier) ne doit être créée pour le scénario 1.
        $this->assertSame(0, Personnel::query()->where('email', 'secretariat@ingridd.local')->count());

        // Les deux autres scénarios, eux, ne dépendent pas de UserSeeder :
        // ils doivent malgré tout avoir été créés normalement.
        $this->assertNotNull(User::query()->where('email', 'agent.accueil@ingridd.local')->first());
        $this->assertNotNull(User::query()->where('email', 'enseignant.demo1@ingridd.local')->first());
    }

    /** Scénario 1 — voir le docblock de la classe. */
    public function test_lie_les_fiches_aux_comptes_deja_crees_par_userseeder(): void
    {
        $this->seed(\Database\Seeders\TypePiecePersonnelSeeder::class);
        $this->seed(\Database\Seeders\TypePieceEnseignantSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(UserSeeder::class);

        $this->seed(RessourcesHumainesDemoSeeder::class);

        $compteSecretariat = User::query()->where('email', 'secretariat@ingridd.local')->firstOrFail();
        $personnel = Personnel::query()->where('user_id', $compteSecretariat->id)->firstOrFail();

        // Compte PRÉEXISTANT, jamais créé pour cette fiche : ne doit jamais
        // être supprimé avec elle (voir le docblock de la migration
        // 2026_10_27_000001_...).
        $this->assertFalse($personnel->compte_cree_automatiquement);
        $this->assertSame('secretariat', $compteSecretariat->role);

        $compteChargeesCours = User::query()->where('email', 'chargees.cours@ingridd.local')->firstOrFail();
        $this->assertNotNull(Personnel::query()->where('user_id', $compteChargeesCours->id)->first());
    }

    /** Scénario 2 — voir le docblock de la classe. */
    public function test_cree_des_comptes_agent_sans_aucun_droit(): void
    {
        $this->seed(\Database\Seeders\TypePiecePersonnelSeeder::class);
        $this->seed(\Database\Seeders\TypePieceEnseignantSeeder::class);

        $this->seed(RessourcesHumainesDemoSeeder::class);

        $role = Role::query()->where('slug', 'personnel_agent')->firstOrFail();
        $this->assertFalse(\App\Support\ResourceAccess::roleADesDroits($role->slug));

        $compte = User::query()->where('email', 'agent.accueil@ingridd.local')->firstOrFail();
        $this->assertSame('personnel_agent', $compte->role);

        $personnel = Personnel::query()->where('user_id', $compte->id)->firstOrFail();
        // Compte créé PAR ce scénario, lui, suit la règle normale (voir
        // PersonnelController::store()) : il PEUT être supprimé avec sa fiche.
        $this->assertTrue($personnel->compte_cree_automatiquement);
    }

    /** Scénario 3 — voir le docblock de la classe. */
    public function test_cree_des_comptes_enseignant_demo(): void
    {
        $this->seed(\Database\Seeders\TypePiecePersonnelSeeder::class);
        $this->seed(\Database\Seeders\TypePieceEnseignantSeeder::class);

        $this->seed(RessourcesHumainesDemoSeeder::class);

        $compte = User::query()->where('email', 'enseignant.demo1@ingridd.local')->firstOrFail();
        $this->assertSame(User::ROLE_ENSEIGNANT, $compte->role);

        $this->assertNotNull(Enseignant::query()->where('user_id', $compte->id)->first());
    }

    /**
     * Les cases de pièces (voir TypePiecePersonnel/TypePieceEnseignant::
     * synchroniserCasesRetroactives()) doivent être pré-créées, vides, sur
     * TOUTES les fiches — nouvelles ET liées à un compte existant.
     */
    public function test_les_cases_de_pieces_sont_pre_creees_sur_toutes_les_fiches(): void
    {
        TypePiecePersonnel::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);
        TypePieceEnseignant::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);
        $this->seed(RoleSeeder::class);
        $this->seed(UserSeeder::class);

        $this->seed(RessourcesHumainesDemoSeeder::class);

        $compteSecretariat = User::query()->where('email', 'secretariat@ingridd.local')->firstOrFail();
        $personnelLie = Personnel::query()->where('user_id', $compteSecretariat->id)->firstOrFail();
        $this->assertSame(1, $personnelLie->fichiers()->count());
        $this->assertNull($personnelLie->fichiers()->first()->document_id);

        $compteAgent = User::query()->where('email', 'agent.accueil@ingridd.local')->firstOrFail();
        $personnelAgent = Personnel::query()->where('user_id', $compteAgent->id)->firstOrFail();
        $this->assertSame(1, $personnelAgent->fichiers()->count());

        $compteEnseignant = User::query()->where('email', 'enseignant.demo1@ingridd.local')->firstOrFail();
        $enseignant = Enseignant::query()->where('user_id', $compteEnseignant->id)->firstOrFail();
        $this->assertSame(1, $enseignant->fichiers()->count());
    }

    /** Idempotence — demande implicite (cohérence avec UserSeeder/RoleSeeder, voir leurs docblocks) : rejouer ce seeder ne doit jamais créer de doublon. */
    public function test_rejouer_le_seeder_ne_cree_pas_de_doublon(): void
    {
        $this->seed(\Database\Seeders\TypePiecePersonnelSeeder::class);
        $this->seed(\Database\Seeders\TypePieceEnseignantSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(UserSeeder::class);

        $this->seed(RessourcesHumainesDemoSeeder::class);
        $nombreUtilisateursApres1erPassage = User::query()->count();
        $nombrePersonnelsApres1erPassage = Personnel::query()->count();
        $nombreEnseignantsApres1erPassage = Enseignant::query()->count();

        $this->seed(RessourcesHumainesDemoSeeder::class);

        $this->assertSame($nombreUtilisateursApres1erPassage, User::query()->count());
        $this->assertSame($nombrePersonnelsApres1erPassage, Personnel::query()->count());
        $this->assertSame($nombreEnseignantsApres1erPassage, Enseignant::query()->count());
    }
}
