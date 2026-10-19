<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Personnel;
use App\Models\PersonnelFichier;
use App\Models\TypePiecePersonnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App\Http\Controllers\TypePiecePersonnelController — référentiel des pièces
 * attendues dans un dossier "Personnel" (module Ressources humaines). MÊME
 * PRINCIPE que TypePieceEtudiantControllerTest : le point central testé ici
 * est la synchronisation RÉTROACTIVE sur les fiches déjà existantes.
 */
class TypePiecePersonnelControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_creation_dun_type_synchronise_les_fiches_existantes(): void
    {
        $admin = User::factory()->admin()->create();
        $personnel = Personnel::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.types-pieces-personnel.store'), [
                'code' => 'CNIB',
                'libelle' => 'CNIB',
                'ordre' => 1,
                'actif' => '1',
            ])
            ->assertRedirect();

        $type = TypePiecePersonnel::query()->firstOrFail();

        $this->assertDatabaseHas('personnel_fichiers', [
            'personnel_id' => $personnel->id,
            'type_piece_personnel_id' => $type->id,
            'document_id' => null,
        ]);
    }

    public function test_un_type_inactif_a_la_creation_ne_synchronise_rien(): void
    {
        $admin = User::factory()->admin()->create();
        $personnel = Personnel::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.types-pieces-personnel.store'), [
                'code' => 'CV',
                'libelle' => 'CV',
                'ordre' => 1,
                'actif' => '0',
            ])
            ->assertRedirect();

        $type = TypePiecePersonnel::query()->firstOrFail();

        $this->assertDatabaseMissing('personnel_fichiers', [
            'personnel_id' => $personnel->id,
            'type_piece_personnel_id' => $type->id,
        ]);
    }

    /** Mise à la corbeille bloquée tant qu'un document a été déposé sur au moins une case de ce type. */
    public function test_suppression_bloquee_si_le_type_est_encore_utilise(): void
    {
        $admin = User::factory()->admin()->create();
        $type = TypePiecePersonnel::factory()->create();
        $document = Document::factory()->create();
        PersonnelFichier::factory()->create([
            'type_piece_personnel_id' => $type->id,
            'document_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('gestion.types-pieces-personnel.destroy', $type->id))
            ->assertRedirect()
            ->assertSessionHasErrors('suppression');

        $this->assertNull($type->fresh()->deleted_at);
    }

    /**
     * Une fois à la corbeille (donc sans case remplie, voir le test
     * ci-dessus), la suppression définitive réussit même si des cases VIDES
     * existent encore pour ce type — voir le docblock de la migration
     * 2026_10_15_000003_create_personnel_fichiers_table.php : `nullOnDelete()`
     * plutôt que `restrictOnDelete()`, précisément pour ce cas.
     */
    public function test_suppression_definitive_reussit_malgre_des_cases_vides_restantes(): void
    {
        $admin = User::factory()->admin()->create();
        $type = TypePiecePersonnel::factory()->create();
        PersonnelFichier::factory()->create(['type_piece_personnel_id' => $type->id, 'document_id' => null]);
        $type->delete();

        $this->actingAs($admin)
            ->delete(route('gestion.types-pieces-personnel.force-destroy', $type->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('types_pieces_personnel', ['id' => $type->id]);
    }

    public function test_un_nouveau_personnel_recoit_automatiquement_les_cases_des_types_actifs(): void
    {
        TypePiecePersonnel::factory()->create(['actif' => true]);
        $admin = User::factory()->admin()->create();
        $roleGestionnaire = \App\Models\Role::query()->create(['slug' => 'gestionnaire', 'name' => 'Gestionnaire', 'permissions' => []]);

        $this->actingAs($admin)
            ->post(route('gestion.personnel.store'), [
                'nom' => 'Ouédraogo',
                'prenoms' => 'Ali',
                'email' => 'ali.ouedraogo@ingridd.test',
                'role' => $roleGestionnaire->slug,
            ])
            ->assertRedirect();

        $personnel = Personnel::query()->where('email', 'ali.ouedraogo@ingridd.test')->firstOrFail();

        $this->assertSame(1, $personnel->fichiers()->count());
    }
}
