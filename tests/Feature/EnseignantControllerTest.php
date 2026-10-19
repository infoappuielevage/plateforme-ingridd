<?php

namespace Tests\Feature;

use App\Models\Enseignant;
use App\Models\Grade;
use App\Models\Role;
use App\Models\TypePieceEnseignant;
use App\Models\User;
use App\Notifications\CompteCreeNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * App\Http\Controllers\EnseignantController — module "Ressources humaines" >
 * Enseignant. MIROIR de tests/Feature/PersonnelControllerTest.php, avec la
 * différence de fond entre les deux modules : le compte créé ici a TOUJOURS
 * le rôle App\Models\User::ROLE_ENSEIGNANT, jamais de choix.
 */
class EnseignantControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_utilisateur_sans_droit_ne_peut_pas_acceder_aux_enseignants(): void
    {
        $utilisateur = User::factory()->create(['role' => 'consultation']);

        $this->actingAs($utilisateur)
            ->get(route('gestion.enseignants.index'))
            ->assertForbidden();
    }

    public function test_creer_une_fiche_enseignant_cree_un_compte_restreint(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        TypePieceEnseignant::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);

        $reponse = $this->actingAs($admin)->post(route('gestion.enseignants.store'), [
            'nom' => 'Kaboré',
            'prenoms' => 'Issa',
            'email' => 'issa.kabore@ingridd.test',
        ]);

        $enseignant = Enseignant::query()->where('email', 'issa.kabore@ingridd.test')->firstOrFail();
        $reponse->assertRedirect(route('gestion.enseignants.show', $enseignant));

        $compte = $enseignant->utilisateur;
        $this->assertNotNull($compte);
        // Jamais de choix de rôle pour un enseignant — toujours restreint.
        $this->assertSame(User::ROLE_ENSEIGNANT, $compte->role);

        Notification::assertSentTo($compte, ResetPassword::class);
        Notification::assertSentTo($compte, CompteCreeNotification::class);

        $this->assertSame(1, $enseignant->fichiers()->count());
    }

    public function test_un_compte_enseignant_est_redirige_vers_son_espace_apres_connexion(): void
    {
        $compte = User::factory()->enseignant()->create(['password' => bcrypt('MotDePasse123')]);
        Enseignant::factory()->create(['user_id' => $compte->id]);

        $this->post(route('gestion.connexion.soumettre'), [
            'email' => $compte->email,
            'password' => 'MotDePasse123',
        ])->assertRedirect(route('portail.tableau-de-bord'));
    }

    /**
     * Demande explicite du client : un enseignant ne doit JAMAIS accéder à
     * l'espace de gestion, quelle que soit la route — voir le docblock de
     * App\Http\Middleware\RedirigerEnseignantVersPortail.
     */
    public function test_un_compte_enseignant_ne_peut_pas_ouvrir_lespace_de_gestion(): void
    {
        $compte = User::factory()->enseignant()->create();
        Enseignant::factory()->create(['user_id' => $compte->id]);

        $this->actingAs($compte)
            ->get(route('gestion.dashboard'))
            ->assertRedirect(route('portail.tableau-de-bord'));
    }

    /**
     * Demande explicite du client : "ajouter un document suivant laquelle on
     * peut avoir le grade de l'enseignant" + "renseigner une liste de
     * modules" — `grade_id` (référentiel App\Models\Grade, voir
     * 2026_10_30_000002_remplacer_grade_texte_par_grade_id_sur_enseignants.php)
     * et `modules_enseignables` (JSON, voir
     * 2026_10_30_000004_convertir_modules_enseignables_en_json_sur_enseignants.php)
     * restent modifiables par l'administration, en plus de pouvoir
     * désormais l'être aussi par l'enseignant lui-même (voir
     * PortailControllerTest).
     */
    public function test_un_administrateur_peut_renseigner_le_grade_et_les_modules_dune_fiche_enseignant(): void
    {
        $admin = User::factory()->admin()->create();
        $compte = User::factory()->enseignant()->create();
        $enseignant = Enseignant::factory()->create(['user_id' => $compte->id]);
        $grade = Grade::factory()->create(['libelle' => 'Maître de conférences']);

        $this->actingAs($admin)
            ->put(route('gestion.enseignants.update', $enseignant), [
                'nom' => $enseignant->nom,
                'prenoms' => $enseignant->prenoms,
                'email' => $enseignant->email,
                'grade_id' => $grade->id,
                'modules_enseignables' => ['Algorithmique', 'Analyse'],
            ])
            ->assertRedirect(route('gestion.enseignants.show', $enseignant));

        $enseignant->refresh();
        $this->assertSame($grade->id, $enseignant->grade_id);
        $this->assertSame('Maître de conférences', $enseignant->gradeLibelle());
        $this->assertSame(['Algorithmique', 'Analyse'], $enseignant->modulesEnseignablesListe());
    }

    /**
     * Demande explicite du client : "renseigner plusieurs adresses mail et
     * plusieurs contacts" (en plus de l'email de connexion/téléphone
     * principal, qui restent uniques) — voir le docblock de la migration
     * 2026_10_30_000003_add_contacts_multiples_to_enseignants_table.php.
     */
    public function test_un_administrateur_peut_renseigner_les_emails_et_contacts_secondaires_dune_fiche_enseignant(): void
    {
        $admin = User::factory()->admin()->create();
        $compte = User::factory()->enseignant()->create();
        $enseignant = Enseignant::factory()->create(['user_id' => $compte->id]);

        $this->actingAs($admin)
            ->put(route('gestion.enseignants.update', $enseignant), [
                'nom' => $enseignant->nom,
                'prenoms' => $enseignant->prenoms,
                'email' => $enseignant->email,
                'emails_secondaires' => ['', 'autre@exemple.com', '  '],
                'contacts_secondaires' => ['70000000', ''],
            ])
            ->assertRedirect(route('gestion.enseignants.show', $enseignant));

        $enseignant->refresh();
        // Les entrées vides du répéteur (voir x-repeteur-texte) sont
        // retirées par Enseignant::nettoyerListeTextuelle() avant écriture.
        $this->assertSame(['autre@exemple.com'], $enseignant->emailsSecondairesListe());
        $this->assertSame(['70000000'], $enseignant->contactsSecondairesListe());
    }

    public function test_un_utilisateur_avec_le_droit_voir_peut_acceder_aux_enseignants(): void
    {
        $role = Role::query()->create([
            'slug' => 'rh',
            'name' => 'RH',
            'permissions' => ['enseignants' => ['view' => true]],
        ]);
        $utilisateur = User::factory()->create(['role' => $role->slug]);

        $this->actingAs($utilisateur)
            ->get(route('gestion.enseignants.index'))
            ->assertOk();
    }
}
