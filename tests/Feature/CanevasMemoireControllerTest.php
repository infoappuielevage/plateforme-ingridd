<?php

namespace Tests\Feature;

use App\Models\CanevasMemoire;
use App\Models\Document;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\CanevasMemoireController — "Document INGRIDD",
 * troisième volet (voir son docblock) : un fichier UNIQUE pour toute la
 * plateforme, EXACT MIROIR du principe de App\Models\Parametre::actuel().
 */
class CanevasMemoireControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_lecran(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.canevas-memoire.show'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_lecran(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_canevas_memoires',
            'name' => 'Sans droits',
            'permissions' => ['canevas_memoires' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_canevas_memoires']);

        $this->actingAs($utilisateur)->get(route('gestion.canevas-memoire.show'))->assertForbidden();
    }

    /** La ligne unique (id=1) est créée au premier accès si elle n'existe pas encore. */
    public function test_la_ligne_unique_est_creee_automatiquement(): void
    {
        $this->assertSame(0, CanevasMemoire::query()->count());
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.canevas-memoire.show'))->assertOk();

        $this->assertDatabaseHas('canevas_memoire', ['id' => 1]);
    }

    public function test_deposer_le_canevas(): void
    {
        Storage::fake('documents');
        $type = TypeDocument::factory()->create(['code' => 'CANEVAS_MEMOIRE']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.canevas-memoire.fichier.store'), [
                'fichier' => UploadedFile::fake()->create('canevas.docx', 100),
            ])
            ->assertRedirect();

        $canevas = CanevasMemoire::actuel();
        $this->assertNotNull($canevas->document_id);
        $this->assertSame($type->id, $canevas->document->type_document_id);
        $this->assertNull($canevas->document->annee_academique_id);
    }

    public function test_remplacer_le_canevas_met_lancien_a_la_corbeille(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'CANEVAS_MEMOIRE']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('gestion.canevas-memoire.fichier.store'), [
            'fichier' => UploadedFile::fake()->create('v1.docx', 50),
        ])->assertRedirect();
        $ancienId = CanevasMemoire::actuel()->document_id;

        $this->actingAs($admin)->post(route('gestion.canevas-memoire.fichier.store'), [
            'fichier' => UploadedFile::fake()->create('v2.docx', 50),
        ])->assertRedirect();

        $this->assertNotEquals($ancienId, CanevasMemoire::actuel()->document_id);
        $this->assertNotNull(Document::onlyTrashed()->find($ancienId));
    }

    public function test_retirer_le_canevas(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'CANEVAS_MEMOIRE']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('gestion.canevas-memoire.fichier.store'), [
            'fichier' => UploadedFile::fake()->create('v1.docx', 50),
        ])->assertRedirect();

        $this->actingAs($admin)->delete(route('gestion.canevas-memoire.fichier.destroy'))->assertRedirect();

        $this->assertNull(CanevasMemoire::actuel()->document_id);
    }
}
