<?php

namespace Tests\Feature;

use App\Models\FicheRenseignement;
use App\Models\Filiere;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\TypeFicheRenseignement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\FicheRenseignementController — dépôt des fiches de
 * renseignement elles-mêmes (le référentiel des types est testé séparément,
 * voir TypeFicheRenseignementControllerTest).
 */
class FicheRenseignementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.fiches-renseignement.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_fiches',
            'name' => 'Sans droits',
            'permissions' => ['fiches_renseignement' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_fiches']);

        $this->actingAs($utilisateur)->get(route('gestion.fiches-renseignement.index'))->assertForbidden();
    }

    public function test_deposer_un_fichier_sur_une_case(): void
    {
        Storage::fake('documents');
        $type = TypeDocument::factory()->create(['code' => 'FICHE_RENSEIGNEMENT']);
        $filiere = Filiere::factory()->create();
        $typeFiche = TypeFicheRenseignement::factory()->create(['lie_a_filiere' => true]);
        $fiche = FicheRenseignement::factory()->create([
            'type_fiche_renseignement_id' => $typeFiche->id,
            'filiere_id' => $filiere->id,
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.fiches-renseignement.fichier.store', $fiche->id), [
                'fichier' => UploadedFile::fake()->create('fiche.pdf', 100),
            ])
            ->assertRedirect();

        $fiche->refresh();
        $this->assertNotNull($fiche->document_id);
        $this->assertSame($type->id, $fiche->document->type_document_id);
        $this->assertSame($admin->id, $fiche->created_by);
    }

    public function test_retirer_le_fichier_dune_case(): void
    {
        $fiche = FicheRenseignement::factory()->create();
        $document = \App\Models\Document::factory()->create();
        $fiche->update(['document_id' => $document->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.fiches-renseignement.fichier.destroy', $fiche->id))
            ->assertRedirect();

        $this->assertNull($fiche->fresh()->document_id);
    }
}
