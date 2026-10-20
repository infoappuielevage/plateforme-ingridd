<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DossierIngriddPiece;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\DossierIngriddController — "Document INGRIDD",
 * nouveau volet : le Dossier INGRIDD (pièces administratives de
 * l'institution, demande explicite du client). Table unique, sans
 * référentiel/case séparés — voir le docblock de la migration
 * 2026_10_31_000001_create_dossier_ingridd_pieces_table.php.
 */
class DossierIngriddControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.dossier-ingridd.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_dossier_ingridd',
            'name' => 'Sans droits',
            'permissions' => ['dossier_ingridd' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_dossier_ingridd']);

        $this->actingAs($utilisateur)->get(route('gestion.dossier-ingridd.index'))->assertForbidden();
    }

    public function test_la_creation_dune_piece(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.dossier-ingridd.store'), [
                'libelle' => 'Récépissé de dépôt',
                'ordre' => 5,
                'actif' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('dossier_ingridd_pieces', [
            'libelle' => 'Récépissé de dépôt',
            'created_by' => $admin->id,
        ]);
    }

    public function test_deposer_un_fichier_sur_une_piece(): void
    {
        Storage::fake('documents');
        $type = TypeDocument::factory()->create(['code' => 'DOSSIER_INGRIDD']);
        $piece = DossierIngriddPiece::factory()->create(['libelle' => 'Statuts de INGRIDD']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.dossier-ingridd.fichier.store', $piece->id), [
                'fichier' => UploadedFile::fake()->create('statuts.pdf', 100),
            ])
            ->assertRedirect();

        $piece->refresh();
        $this->assertNotNull($piece->document_id);
        $this->assertSame($type->id, $piece->document->type_document_id);
        $this->assertSame('Statuts de INGRIDD', $piece->document->description);
    }

    public function test_suppression_bloquee_si_un_fichier_est_deja_depose(): void
    {
        $document = Document::factory()->create();
        $piece = DossierIngriddPiece::factory()->create(['document_id' => $document->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.dossier-ingridd.destroy', $piece->id))
            ->assertRedirect()
            ->assertSessionHasErrors('suppression');

        $this->assertNull($piece->fresh()->deleted_at);
    }

    public function test_mise_a_la_corbeille_puis_restauration(): void
    {
        $piece = DossierIngriddPiece::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete(route('gestion.dossier-ingridd.destroy', $piece->id))->assertRedirect();
        $this->assertNotNull($piece->fresh()->deleted_at);

        $this->actingAs($admin)->post(route('gestion.dossier-ingridd.restore', $piece->id))->assertRedirect();
        $this->assertNull($piece->fresh()->deleted_at);
    }

    public function test_suppression_definitive(): void
    {
        $piece = DossierIngriddPiece::factory()->create();
        $piece->delete();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.dossier-ingridd.force-destroy', $piece->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('dossier_ingridd_pieces', ['id' => $piece->id]);
    }
}
