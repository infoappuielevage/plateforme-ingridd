<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Depense;
use App\Models\Document;
use App\Models\Role;
use App\Models\TypeDepense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App\Http\Controllers\TypeDepenseController — référentiel des catégories de
 * dépenses, MÊME PRINCIPE que tests/Feature/TypePieceEtudiantControllerTest.php
 * pour la structure générale (corbeille, permissions, code figé, synchro
 * rétroactive — voir App\Models\TypeDepense::synchroniserCasesRetroactives()),
 * MAIS SANS distinction récurrente/non récurrente : une catégorie active
 * synchronise TOUJOURS une ligne App\Models\Depense (vide) sur CHAQUE année
 * académique déjà existante, jamais sur un étudiant. Le garde-fou propre
 * testé ici est celui de TypeDepenseController::destroy() : une catégorie
 * dont au moins une ligne a un document déposé (bordereau OU excel) ne peut
 * être ni corbeillée ni supprimée définitivement.
 */
class TypeDepenseControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.types-depenses.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_types_depenses',
            'name' => 'Sans droits',
            'permissions' => ['types_depenses' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_types_depenses']);

        $this->actingAs($utilisateur)->get(route('gestion.types-depenses.index'))->assertForbidden();
    }

    public function test_creation_dune_categorie(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.types-depenses.store'), [
                'code' => 'BANCAIRE',
                'libelle' => 'Bancaire',
                'ordre' => 1,
                'actif' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('types_depenses', [
            'code' => 'BANCAIRE',
            'libelle' => 'Bancaire',
            'ordre' => 1,
            'actif' => 1,
        ]);
    }

    public function test_la_validation_exige_les_champs_obligatoires(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.types-depenses.store'), [])
            ->assertRedirect()
            ->assertSessionHasErrors(['code', 'libelle', 'ordre']);

        $this->assertSame(0, TypeDepense::query()->count());
    }

    /** Le code doit être unique parmi les catégories (actives ou à la corbeille). */
    public function test_le_code_doit_etre_unique(): void
    {
        $admin = User::factory()->admin()->create();
        TypeDepense::factory()->create(['code' => 'VACATAIRE']);

        $this->actingAs($admin)
            ->post(route('gestion.types-depenses.store'), [
                'code' => 'VACATAIRE',
                'libelle' => 'Vacataire (doublon)',
                'ordre' => 2,
                'actif' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('code');

        $this->assertSame(1, TypeDepense::query()->where('code', 'VACATAIRE')->count());
    }

    /** Le code ne se modifie plus après création — seuls libellé/ordre/actif restent modifiables. */
    public function test_le_code_reste_fige_a_la_modification(): void
    {
        $admin = User::factory()->admin()->create();
        $type = TypeDepense::factory()->create(['code' => 'BANCAIRE', 'libelle' => 'Bancaire', 'ordre' => 1]);

        $this->actingAs($admin)
            ->put(route('gestion.types-depenses.update', $type->id), [
                'code' => 'AUTRE_CODE',
                'libelle' => 'Bancaire (mis à jour)',
                'ordre' => 5,
                'actif' => '0',
            ])
            ->assertRedirect();

        $type->refresh();
        $this->assertSame('BANCAIRE', $type->code);
        $this->assertSame('Bancaire (mis à jour)', $type->libelle);
        $this->assertSame(5, $type->ordre);
        $this->assertFalse($type->actif);
    }

    /** Une catégorie active créée synchronise une ligne Depense vide sur chaque année académique déjà existante. */
    public function test_la_creation_synchronise_les_annees_academiques_existantes(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.types-depenses.store'), [
                'code' => 'SALAIRES',
                'libelle' => 'Salaires',
                'ordre' => 1,
                'actif' => '1',
            ])
            ->assertRedirect();

        $type = TypeDepense::query()->firstOrFail();

        $this->assertDatabaseHas('depenses', [
            'annee_academique_id' => $annee->id,
            'type_depense_id' => $type->id,
            'bordereau_document_id' => null,
            'excel_document_id' => null,
        ]);
    }

    /** Une catégorie inactive à la création ne synchronise rien. */
    public function test_une_categorie_inactive_a_la_creation_ne_synchronise_rien(): void
    {
        $admin = User::factory()->admin()->create();
        AnneeAcademique::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.types-depenses.store'), [
                'code' => 'ACHATS',
                'libelle' => 'Achats',
                'ordre' => 1,
                'actif' => '0',
            ])
            ->assertRedirect();

        $type = TypeDepense::query()->firstOrFail();

        $this->assertSame(0, Depense::query()->where('type_depense_id', $type->id)->count());
    }

    /** Réactiver une catégorie (restore()) resynchronise, comme à la création. */
    public function test_restaurer_une_categorie_resynchronise_les_annees_existantes(): void
    {
        $admin = User::factory()->admin()->create();
        $type = TypeDepense::factory()->create();
        $type->delete();
        $annee = AnneeAcademique::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.types-depenses.restore', $type->id))
            ->assertRedirect();

        $this->assertDatabaseHas('depenses', [
            'annee_academique_id' => $annee->id,
            'type_depense_id' => $type->id,
        ]);
    }

    /** Une nouvelle année académique créée APRÈS la catégorie reçoit directement sa ligne, sans synchronisation manuelle (voir AnneeAcademique::booted()). */
    public function test_une_nouvelle_annee_academique_recoit_automatiquement_les_lignes_des_categories_actives(): void
    {
        $type = TypeDepense::factory()->create(['actif' => true]);

        $annee = AnneeAcademique::factory()->create();

        $this->assertDatabaseHas('depenses', [
            'annee_academique_id' => $annee->id,
            'type_depense_id' => $type->id,
        ]);
    }

    /** Mise à la corbeille bloquée tant qu'au moins une ligne a un bordereau OU un fichier Excel déposé. */
    public function test_suppression_bloquee_si_la_categorie_est_encore_utilisee(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        $type = TypeDepense::factory()->create();
        $document = Document::factory()->create();
        Depense::factory()->create(['annee_academique_id' => $annee->id, 'type_depense_id' => $type->id, 'bordereau_document_id' => $document->id]);

        $this->actingAs($admin)
            ->delete(route('gestion.types-depenses.destroy', $type->id))
            ->assertRedirect()
            ->assertSessionHasErrors('suppression');

        $this->assertNull($type->fresh()->deleted_at);
    }

    public function test_mise_a_la_corbeille_et_restauration_dune_categorie_non_utilisee(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        $type = TypeDepense::factory()->create();
        Depense::factory()->create(['annee_academique_id' => $annee->id, 'type_depense_id' => $type->id]);

        $this->actingAs($admin)
            ->delete(route('gestion.types-depenses.destroy', $type->id))
            ->assertRedirect();

        $this->assertNotNull($type->fresh()->deleted_at);

        $this->actingAs($admin)
            ->post(route('gestion.types-depenses.restore', $type->id))
            ->assertRedirect();

        $this->assertNull($type->fresh()->deleted_at);
    }

    /** Suppression définitive : les lignes Depense (forcément vides, voir le docblock de TypeDepenseController::forceDestroy()) sont aussi supprimées. */
    public function test_suppression_definitive_dune_categorie_supprime_aussi_ses_lignes_depenses(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        $type = TypeDepense::factory()->create();
        $depense = Depense::factory()->create(['annee_academique_id' => $annee->id, 'type_depense_id' => $type->id]);
        $type->delete();

        $this->actingAs($admin)
            ->delete(route('gestion.types-depenses.force-destroy', $type->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('types_depenses', ['id' => $type->id]);
        $this->assertDatabaseMissing('depenses', ['id' => $depense->id]);
    }

    /** "Vider la corbeille" : purge toutes les catégories corbeillées (et leurs lignes vides) en un clic. */
    public function test_vider_la_corbeille_supprime_toutes_les_categories_corbeillees(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();

        $typeA = TypeDepense::factory()->create();
        $depenseA = Depense::factory()->create(['annee_academique_id' => $annee->id, 'type_depense_id' => $typeA->id]);
        $typeA->delete();

        $typeB = TypeDepense::factory()->create();
        $typeB->delete();

        $this->actingAs($admin)
            ->delete(route('gestion.types-depenses.corbeille.vider'))
            ->assertRedirect();

        $this->assertDatabaseMissing('types_depenses', ['id' => $typeA->id]);
        $this->assertDatabaseMissing('types_depenses', ['id' => $typeB->id]);
        $this->assertDatabaseMissing('depenses', ['id' => $depenseA->id]);
    }
}
