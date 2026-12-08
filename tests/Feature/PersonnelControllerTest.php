<?php

namespace Tests\Feature;

use App\Models\Personnel;
use App\Models\Role;
use App\Models\TypePiecePersonnel;
use App\Models\User;
use App\Notifications\CompteCreeNotification;
use App\Notifications\MotDePasseReinitialiseParAdminNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * App\Http\Controllers\PersonnelController — module "Ressources humaines" >
 * Personnel (demande explicite du client). Couvre surtout la particularité
 * de ce module par rapport aux autres écrans dédiés : la création d'une
 * fiche crée AUTOMATIQUEMENT un compte de connexion avec le rôle choisi
 * (voir le docblock de la classe).
 */
class PersonnelControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function creerRoleAvecAccesPersonnel(): Role
    {
        return Role::query()->create([
            'slug' => 'rh',
            'name' => 'RH',
            'permissions' => [
                'personnel' => ['view' => true, 'create' => true, 'edit' => true, 'delete' => true, 'delete_definitif' => true],
            ],
        ]);
    }

    public function test_un_utilisateur_sans_droit_ne_peut_pas_acceder_au_personnel(): void
    {
        $utilisateur = User::factory()->create(['role' => 'consultation']);

        $this->actingAs($utilisateur)
            ->get(route('gestion.personnel.index'))
            ->assertForbidden();
    }

    /**
     * Demande explicite du client : "chaque personnel aura son compte sur la
     * plateforme auquel on va affecter un rôle" — la création de la fiche
     * crée le compte dans la même opération, avec le rôle choisi dans le
     * formulaire, et envoie un lien de définition de mot de passe (jamais un
     * mot de passe choisi par l'administrateur).
     */
    public function test_creer_une_fiche_personnel_cree_aussi_son_compte_avec_le_role_choisi(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $roleGestionnaire = Role::query()->create(['slug' => 'gestionnaire', 'name' => 'Gestionnaire', 'permissions' => []]);
        TypePiecePersonnel::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);

        $reponse = $this->actingAs($admin)->post(route('gestion.personnel.store'), [
            'nom' => 'Sawadogo',
            'prenoms' => 'Awa',
            'email' => 'awa.sawadogo@ingridd.test',
            // "aucun" est devenu le choix par défaut (demande du client) :
            // ce test vise le cas "créer un compte en même temps".
            'mode_compte' => 'nouveau',
            'role' => $roleGestionnaire->slug,
        ]);

        $personnel = Personnel::query()->where('email', 'awa.sawadogo@ingridd.test')->firstOrFail();
        $reponse->assertRedirect(route('gestion.personnel.show', $personnel));

        $this->assertNotNull($personnel->user_id);
        $compte = $personnel->utilisateur;
        $this->assertSame('gestionnaire', $compte->role);
        $this->assertSame('Awa Sawadogo', $compte->name);

        // Jamais de mot de passe en clair choisi par l'administrateur — un
        // lien standard "mot de passe oublié" part par email.
        Notification::assertSentTo($compte, ResetPassword::class);
        Notification::assertSentTo($compte, CompteCreeNotification::class);

        // La case du seul type actif (CNIB) doit avoir été pré-créée, vide.
        $this->assertSame(1, $personnel->fichiers()->count());
        $this->assertNull($personnel->fichiers()->first()->document_id);
    }

    public function test_renvoyer_linvitation_envoie_un_nouveau_lien(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $compte = User::factory()->create(['role' => 'consultation']);
        $personnel = Personnel::factory()->create(['user_id' => $compte->id]);

        $this->actingAs($admin)
            ->post(route('gestion.personnel.renvoyer-invitation', $personnel))
            ->assertRedirect();

        Notification::assertSentTo($compte, ResetPassword::class);
        Notification::assertSentTo($compte, MotDePasseReinitialiseParAdminNotification::class);
    }

    /**
     * Demande implicite (cohérence avec le reste du module) : une fiche
     * créée automatiquement AVEC son compte doit pouvoir repartir
     * entièrement avec lui à la suppression définitive — sinon un compte de
     * connexion resterait orphelin, sans aucune fiche pour le justifier.
     */
    public function test_la_suppression_definitive_supprime_aussi_le_compte_lie(): void
    {
        $admin = User::factory()->admin()->create();
        $compte = User::factory()->create(['role' => 'consultation']);
        $personnel = Personnel::factory()->create(['user_id' => $compte->id]);
        $personnel->delete();

        $this->actingAs($admin)
            ->delete(route('gestion.personnel.force-destroy', $personnel->id))
            ->assertRedirect();

        $this->assertNull(User::find($compte->id));
    }

    public function test_un_utilisateur_avec_le_droit_voir_peut_acceder_au_personnel(): void
    {
        $this->creerRoleAvecAccesPersonnel();
        $utilisateur = User::factory()->create(['role' => 'rh']);

        $this->actingAs($utilisateur)
            ->get(route('gestion.personnel.index'))
            ->assertOk();
    }

    /**
     * Demande explicite du client : "il y a des personnel qui ont d'autres
     * rôles dans le système (secrétaire, chargée de cours...), il faudrait
     * permettre à un utilisateur d'avoir un autre rôle pour les personnel" —
     * lier à un compte déjà existant ne doit JAMAIS créer de second compte,
     * ni envoyer de lien de mot de passe (la personne en a déjà un).
     */
    public function test_creer_une_fiche_personnel_avec_un_compte_existant_ne_cree_pas_de_second_compte(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $compteExistant = User::factory()->create(['role' => 'consultation', 'name' => 'Fatou Secrétariat']);
        TypePiecePersonnel::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);

        $nombreComptesAvant = User::query()->count();

        $reponse = $this->actingAs($admin)->post(route('gestion.personnel.store'), [
            'nom' => 'Secrétariat',
            'prenoms' => 'Fatou',
            'email' => 'fatou.secretariat@ingridd.test',
            'mode_compte' => 'existant',
            'compte_existant_id' => $compteExistant->id,
        ]);

        $personnel = Personnel::query()->where('email', 'fatou.secretariat@ingridd.test')->firstOrFail();
        $reponse->assertRedirect(route('gestion.personnel.show', $personnel));

        // Aucun second compte créé : même nombre de comptes qu'avant, et la
        // fiche est liée au compte PRÉEXISTANT.
        $this->assertSame($nombreComptesAvant, User::query()->count());
        $this->assertSame($compteExistant->id, $personnel->user_id);
        $this->assertFalse($personnel->compte_cree_automatiquement);

        // Jamais de lien de mot de passe pour un compte qui en a déjà un —
        // juste une notification dans sa cloche. `assertNotSentTo()` (et non
        // `assertNothingSentTo()`, qui ignore le filtre de classe et
        // vérifierait ICI à tort qu'AUCUNE notification du tout n'a été
        // envoyée — alors que DossierPersonnelDisponibleNotification, elle,
        // doit bien l'être, voir plus bas).
        Notification::assertNotSentTo($compteExistant, ResetPassword::class);
        Notification::assertNotSentTo($compteExistant, CompteCreeNotification::class);
        Notification::assertSentTo($compteExistant, \App\Notifications\DossierPersonnelDisponibleNotification::class);

        // La case du seul type actif (CNIB) doit malgré tout avoir été pré-créée, vide.
        $this->assertSame(1, $personnel->fichiers()->count());
    }

    /** Un compte déjà lié à une autre fiche (Personnel ou Enseignant) ne doit pas pouvoir être choisi deux fois. */
    public function test_on_ne_peut_pas_lier_un_compte_deja_lie_a_une_autre_fiche(): void
    {
        $admin = User::factory()->admin()->create();
        $compteDejaLie = User::factory()->create(['role' => 'consultation']);
        Personnel::factory()->create(['user_id' => $compteDejaLie->id]);

        $this->actingAs($admin)->post(route('gestion.personnel.store'), [
            'nom' => 'Test',
            'prenoms' => 'Test',
            'email' => 'nouveau.test@ingridd.test',
            'mode_compte' => 'existant',
            'compte_existant_id' => $compteDejaLie->id,
        ])->assertSessionHasErrors('compte_existant_id');

        $this->assertNull(Personnel::query()->where('email', 'nouveau.test@ingridd.test')->first());
    }

    /**
     * Régression directe sur le risque introduit par "lier à un compte
     * existant" (voir le docblock de la migration
     * 2026_10_27_000001_add_compte_cree_automatiquement_to_personnels_table.php) :
     * un compte PRÉEXISTANT, ayant un usage sur la plateforme qui dépasse
     * cette seule fiche, ne doit JAMAIS être supprimé juste parce que sa
     * fiche personnel est purgée.
     */
    public function test_la_suppression_definitive_ne_supprime_pas_un_compte_lie_deja_existant(): void
    {
        $admin = User::factory()->admin()->create();
        $compteExistant = User::factory()->create(['role' => 'consultation']);
        $personnel = Personnel::factory()->create([
            'user_id' => $compteExistant->id,
            'compte_cree_automatiquement' => false,
        ]);
        $personnel->delete();

        $this->actingAs($admin)
            ->delete(route('gestion.personnel.force-destroy', $personnel->id))
            ->assertRedirect();

        $this->assertNotNull(User::find($compteExistant->id));
    }

    /** Même garde-fou que ci-dessus, mais via "vider la corbeille" (viderCorbeille() purge TOUTES les fiches à la corbeille d'un coup). */
    public function test_vider_la_corbeille_ne_supprime_pas_un_compte_lie_deja_existant(): void
    {
        $admin = User::factory()->admin()->create();
        $compteExistant = User::factory()->create(['role' => 'consultation']);
        $personnel = Personnel::factory()->create([
            'user_id' => $compteExistant->id,
            'compte_cree_automatiquement' => false,
        ]);
        $personnel->delete();

        $this->actingAs($admin)
            ->delete(route('gestion.personnel.corbeille.vider'))
            ->assertRedirect();

        $this->assertNotNull(User::find($compteExistant->id));
        $this->assertNull(Personnel::withTrashed()->find($personnel->id));
    }

    /** Pièces libres (07/12/2026, demande du client) — MIROIR des tests de EnseignantControllerTest. */
    public function test_un_administrateur_peut_ajouter_puis_retirer_un_document_libre(): void
    {
        \Illuminate\Support\Facades\Storage::fake('documents');
        \App\Models\TypeDocument::factory()->create(['code' => 'DOSSIER_PERSONNEL', 'actif' => true]);
        $admin = User::factory()->admin()->create();
        $personnel = Personnel::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.personnel.pieces.store', $personnel->id), [
                'libelle' => 'Contrat de travail',
                'fichier' => \Illuminate\Http\UploadedFile::fake()->createWithContent('contrat.pdf', '%PDF-1.4 test'),
            ])
            ->assertSessionHasNoErrors();

        $piece = $personnel->fichiers()->where('libelle', 'Contrat de travail')->firstOrFail();
        $this->assertTrue($piece->estPieceLibre());
        $this->assertNotNull($piece->document_id);

        $this->actingAs($admin)
            ->get(route('gestion.personnel.show', $personnel->id))
            ->assertOk()
            ->assertSee('Contrat de travail');

        $this->actingAs($admin)
            ->delete(route('gestion.personnel.fichiers.destroy', ['personnel' => $personnel->id, 'fichier' => $piece->id]))
            ->assertRedirect();

        $this->assertDatabaseMissing('personnel_fichiers', ['id' => $piece->id]);
        $this->assertSoftDeleted('documents', ['id' => $piece->document_id]);
    }

    public function test_un_document_libre_du_personnel_exige_un_libelle(): void
    {
        $admin = User::factory()->admin()->create();
        $personnel = Personnel::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.personnel.pieces.store', $personnel->id), [])
            ->assertSessionHasErrors('libelle');
    }

    /**
     * Correctif du 07/12/2026 : ces notifications pointaient vers la route
     * "Mon dossier", retirée — route() levait une erreur à l'envoi réel
     * (Notification::fake() ne l'appelle jamais, d'où ce test sans fake).
     */
    public function test_les_notifications_de_dossier_ne_pointent_plus_vers_une_route_retiree(): void
    {
        $compte = User::factory()->create();
        $personnel = Personnel::factory()->create(['user_id' => $compte->id]);

        $valide = (new \App\Notifications\DossierRhValideNotification($personnel))->toArray($compte);
        $disponible = (new \App\Notifications\DossierPersonnelDisponibleNotification)->toArray($compte);

        $this->assertSame(route('gestion.dashboard'), $valide['url']);
        $this->assertSame(route('gestion.dashboard'), $disponible['url']);
    }
}
