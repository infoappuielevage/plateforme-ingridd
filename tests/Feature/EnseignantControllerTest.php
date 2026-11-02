<?php

namespace Tests\Feature;

use App\Models\Enseignant;
use App\Models\Grade;
use App\Models\Role;
use App\Models\TypePieceEnseignant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App\Http\Controllers\EnseignantController — module "Ressources humaines" >
 * Enseignant. MIROIR de tests/Feature/PersonnelControllerTest.php, avec la
 * différence de fond entre les deux modules : un enseignant n'a JAMAIS de
 * compte de connexion (voir le docblock de la classe testée) — demande
 * explicite du client, "ça reste en interne... les ressources humaines
 * gèrent ces documents".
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

    public function test_creer_une_fiche_enseignant_ne_cree_aucun_compte(): void
    {
        $admin = User::factory()->admin()->create();
        TypePieceEnseignant::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);

        $nombreUtilisateursAvant = User::query()->count();

        $reponse = $this->actingAs($admin)->post(route('gestion.enseignants.store'), [
            'nom' => 'Kaboré',
            'prenoms' => 'Issa',
            'email' => 'issa.kabore@ingridd.test',
            'statut' => Enseignant::STATUT_EN_POSTE,
        ]);

        $enseignant = Enseignant::query()->where('email', 'issa.kabore@ingridd.test')->firstOrFail();
        $reponse->assertRedirect(route('gestion.enseignants.show', $enseignant));

        // Aucun compte créé — demande explicite du client, voir le docblock
        // de la classe testée.
        $this->assertSame($nombreUtilisateursAvant, User::query()->count());

        $this->assertSame(1, $enseignant->fichiers()->count());
    }

    /**
     * Demande explicite du client : "pour les enseignants, j'aimerais qu'on
     * puisse distinguer les enseignants qui enseignent actuellement et les
     * enseignants ayant postulé pour des vacations" — voir
     * App\Models\Enseignant::STATUTS et le filtre de
     * EnseignantController::index().
     */
    public function test_le_statut_distingue_les_enseignants_en_poste_des_candidats_a_une_vacation(): void
    {
        $admin = User::factory()->admin()->create();
        Enseignant::factory()->create(['nom' => 'EnPoste', 'statut' => Enseignant::STATUT_EN_POSTE]);
        Enseignant::factory()->create(['nom' => 'Candidat', 'statut' => Enseignant::STATUT_CANDIDAT_VACATION]);

        $reponse = $this->actingAs($admin)
            ->get(route('gestion.enseignants.index', ['statut' => Enseignant::STATUT_CANDIDAT_VACATION]));

        $reponse->assertOk();
        $enseignants = $reponse->viewData('enseignants');
        $this->assertCount(1, $enseignants);
        $this->assertSame('Candidat', $enseignants->first()->nom);
    }

    /**
     * Demande explicite du client : "ajouter un document suivant laquelle on
     * peut avoir le grade de l'enseignant" + "renseigner une liste de
     * modules" — `grade_id` (référentiel App\Models\Grade, voir
     * 2026_10_30_000002_remplacer_grade_texte_par_grade_id_sur_enseignants.php)
     * et `modules_enseignables` (JSON, voir
     * 2026_10_30_000004_convertir_modules_enseignables_en_json_sur_enseignants.php)
     * restent modifiables par l'administration.
     */
    public function test_un_administrateur_peut_renseigner_le_grade_et_les_modules_dune_fiche_enseignant(): void
    {
        $admin = User::factory()->admin()->create();
        $enseignant = Enseignant::factory()->create();
        $grade = Grade::factory()->create(['libelle' => 'Maître de conférences']);

        $this->actingAs($admin)
            ->put(route('gestion.enseignants.update', $enseignant), [
                'nom' => $enseignant->nom,
                'prenoms' => $enseignant->prenoms,
                'email' => $enseignant->email,
                'statut' => $enseignant->statut,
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
     * plusieurs contacts" (en plus de l'email/téléphone principal, qui
     * restent uniques) — voir le docblock de la migration
     * 2026_10_30_000003_add_contacts_multiples_to_enseignants_table.php.
     */
    public function test_un_administrateur_peut_renseigner_les_emails_et_contacts_secondaires_dune_fiche_enseignant(): void
    {
        $admin = User::factory()->admin()->create();
        $enseignant = Enseignant::factory()->create();

        $this->actingAs($admin)
            ->put(route('gestion.enseignants.update', $enseignant), [
                'nom' => $enseignant->nom,
                'prenoms' => $enseignant->prenoms,
                'email' => $enseignant->email,
                'statut' => $enseignant->statut,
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
