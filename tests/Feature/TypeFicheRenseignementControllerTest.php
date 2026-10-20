<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\FicheRenseignement;
use App\Models\Filiere;
use App\Models\Role;
use App\Models\TypeFicheRenseignement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App\Http\Controllers\TypeFicheRenseignementController — référentiel des
 * fiches de renseignement (module "Document INGRIDD"). MÊME PRINCIPE que
 * TypePiecePersonnelControllerTest : le point central testé ici est la
 * synchronisation RÉTROACTIVE des cases, dans ses DEUX branches
 * (lie_a_filiere false/true — voir le docblock de la migration
 * 2026_10_31_000004_create_types_fiche_renseignement_table.php).
 */
class TypeFicheRenseignementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.types-fiche-renseignement.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_types_fiches',
            'name' => 'Sans droits',
            'permissions' => ['types_fiches_renseignement' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_types_fiches']);

        $this->actingAs($utilisateur)->get(route('gestion.types-fiche-renseignement.index'))->assertForbidden();
    }

    /** Un type SANS lien avec les filières reçoit UNE SEULE case générique (filiere_id null). */
    public function test_la_creation_dun_type_sans_filiere_cree_une_seule_case(): void
    {
        $admin = User::factory()->admin()->create();
        Filiere::factory()->count(3)->create(['actif' => true]);

        $this->actingAs($admin)
            ->post(route('gestion.types-fiche-renseignement.store'), [
                'code' => 'FICHE_GENERIQUE',
                'libelle' => 'Fiche générique',
                'ordre' => 1,
                'lie_a_filiere' => '0',
                'actif' => '1',
            ])
            ->assertRedirect();

        $type = TypeFicheRenseignement::query()->firstOrFail();

        $this->assertSame(1, FicheRenseignement::query()->where('type_fiche_renseignement_id', $type->id)->count());
        $this->assertDatabaseHas('fiches_renseignement', [
            'type_fiche_renseignement_id' => $type->id,
            'filiere_id' => null,
        ]);
    }

    /** Un type LIÉ aux filières reçoit une case PAR FILIÈRE ACTIVE — demande explicite du client ("Oui, génération automatique"). */
    public function test_la_creation_dun_type_lie_a_filiere_cree_une_case_par_filiere_active(): void
    {
        $admin = User::factory()->admin()->create();
        $filiereActive1 = Filiere::factory()->create(['actif' => true]);
        $filiereActive2 = Filiere::factory()->create(['actif' => true]);
        $filiereInactive = Filiere::factory()->create(['actif' => false]);

        $this->actingAs($admin)
            ->post(route('gestion.types-fiche-renseignement.store'), [
                'code' => 'FICHE_PAR_FILIERE',
                'libelle' => 'Fiche par filière',
                'ordre' => 1,
                'lie_a_filiere' => '1',
                'actif' => '1',
            ])
            ->assertRedirect();

        $type = TypeFicheRenseignement::query()->firstOrFail();

        $this->assertSame(2, FicheRenseignement::query()->where('type_fiche_renseignement_id', $type->id)->count());
        $this->assertDatabaseHas('fiches_renseignement', ['type_fiche_renseignement_id' => $type->id, 'filiere_id' => $filiereActive1->id]);
        $this->assertDatabaseHas('fiches_renseignement', ['type_fiche_renseignement_id' => $type->id, 'filiere_id' => $filiereActive2->id]);
        $this->assertDatabaseMissing('fiches_renseignement', ['type_fiche_renseignement_id' => $type->id, 'filiere_id' => $filiereInactive->id]);
    }

    public function test_un_type_inactif_a_la_creation_ne_synchronise_rien(): void
    {
        $admin = User::factory()->admin()->create();
        Filiere::factory()->create(['actif' => true]);

        $this->actingAs($admin)
            ->post(route('gestion.types-fiche-renseignement.store'), [
                'code' => 'FICHE_INACTIVE',
                'libelle' => 'Fiche inactive',
                'ordre' => 1,
                'lie_a_filiere' => '1',
                'actif' => '0',
            ])
            ->assertRedirect();

        $type = TypeFicheRenseignement::query()->firstOrFail();

        $this->assertSame(0, FicheRenseignement::query()->where('type_fiche_renseignement_id', $type->id)->count());
    }

    /** Pendant de App\Models\Filiere::booted() : une NOUVELLE filière reçoit une case pour chaque type déjà actif lié aux filières. */
    public function test_une_nouvelle_filiere_recoit_automatiquement_les_cases_des_types_lies(): void
    {
        $typeLie = TypeFicheRenseignement::factory()->create(['lie_a_filiere' => true, 'actif' => true]);
        $typeNonLie = TypeFicheRenseignement::factory()->create(['lie_a_filiere' => false, 'actif' => true]);

        $nouvelleFiliere = Filiere::factory()->create(['actif' => true]);

        $this->assertDatabaseHas('fiches_renseignement', [
            'type_fiche_renseignement_id' => $typeLie->id,
            'filiere_id' => $nouvelleFiliere->id,
        ]);
        $this->assertDatabaseMissing('fiches_renseignement', [
            'type_fiche_renseignement_id' => $typeNonLie->id,
            'filiere_id' => $nouvelleFiliere->id,
        ]);
    }

    public function test_suppression_bloquee_si_le_type_est_encore_utilise(): void
    {
        $admin = User::factory()->admin()->create();
        $type = TypeFicheRenseignement::factory()->create();
        $document = Document::factory()->create();
        FicheRenseignement::factory()->create([
            'type_fiche_renseignement_id' => $type->id,
            'document_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('gestion.types-fiche-renseignement.destroy', $type->id))
            ->assertRedirect()
            ->assertSessionHasErrors('suppression');

        $this->assertNull($type->fresh()->deleted_at);
    }
}
