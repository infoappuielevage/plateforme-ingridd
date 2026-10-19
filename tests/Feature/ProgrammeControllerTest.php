<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Filiere;
use App\Models\Niveau;
use App\Models\Programme;
use App\Models\ProgrammeModule;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\ProgrammeController — "Document INGRIDD", quatrième
 * volet : Curricula (voir son docblock). Un "programme" = niveau + filière,
 * créé explicitement par l'administration (décision confirmée par le
 * client).
 */
class ProgrammeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.curricula.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_curricula',
            'name' => 'Sans droits',
            'permissions' => ['curricula' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_curricula']);

        $this->actingAs($utilisateur)->get(route('gestion.curricula.index'))->assertForbidden();
    }

    public function test_la_creation_dun_programme(): void
    {
        $admin = User::factory()->admin()->create();
        $niveau = Niveau::factory()->create();
        $filiere = Filiere::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.curricula.store'), [
                'niveau_id' => $niveau->id,
                'filiere_id' => $filiere->id,
                'ordre' => 1,
                'actif' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('programmes', [
            'niveau_id' => $niveau->id,
            'filiere_id' => $filiere->id,
            'created_by' => $admin->id,
        ]);
    }

    /** Unicité de la combinaison niveau/filière — demande explicite du client, exemple "Licence 1, filière EGEO". */
    public function test_un_meme_couple_niveau_filiere_ne_peut_etre_cree_deux_fois(): void
    {
        $admin = User::factory()->admin()->create();
        $programme = Programme::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.curricula.store'), [
                'niveau_id' => $programme->niveau_id,
                'filiere_id' => $programme->filiere_id,
                'ordre' => 0,
                'actif' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('niveau_id');

        $this->assertSame(1, Programme::query()
            ->where('niveau_id', $programme->niveau_id)
            ->where('filiere_id', $programme->filiere_id)
            ->count());
    }

    /** niveau_id/filiere_id ne sont plus modifiables après création. */
    public function test_le_niveau_et_la_filiere_ne_sont_pas_modifiables(): void
    {
        $admin = User::factory()->admin()->create();
        $programme = Programme::factory()->create();
        $autreNiveau = Niveau::factory()->create();

        $this->actingAs($admin)
            ->put(route('gestion.curricula.update', $programme->id), [
                'niveau_id' => $autreNiveau->id,
                'libelle' => 'Nouveau libellé',
                'ordre' => 5,
                'actif' => '1',
            ])
            ->assertRedirect();

        $programme->refresh();
        $this->assertNotEquals($autreNiveau->id, $programme->niveau_id);
        $this->assertSame('Nouveau libellé', $programme->libelle);
    }

    public function test_libelle_affiche_retombe_sur_niveau_filiere_si_vide(): void
    {
        $niveau = Niveau::factory()->create(['libelle' => 'Licence 1']);
        $filiere = Filiere::factory()->create(['libelle' => 'EGEO']);
        $programme = Programme::factory()->create(['niveau_id' => $niveau->id, 'filiere_id' => $filiere->id, 'libelle' => null]);

        $this->assertSame('Licence 1 — EGEO', $programme->libelleAffiche());
    }

    public function test_deposer_le_curriculum(): void
    {
        Storage::fake('documents');
        $type = TypeDocument::factory()->create(['code' => 'CURRICULUM']);
        $programme = Programme::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.curricula.curriculum.store', $programme->id), [
                'fichier' => UploadedFile::fake()->create('curriculum.pdf', 100),
            ])
            ->assertRedirect();

        $programme->refresh();
        $this->assertNotNull($programme->curriculum_document_id);
        $this->assertSame($type->id, $programme->curriculum->type_document_id);
        $this->assertSame($programme->filiere_id, $programme->curriculum->filiere_id);
        $this->assertSame($programme->niveau_id, $programme->curriculum->niveau_id);
    }

    /** Mise à la corbeille d'un programme : CASCADE sur le curriculum ET sur tous ses modules/syllabus (demande explicite du client, "cascade incohérente" déjà corrigée ailleurs). */
    public function test_mise_a_la_corbeille_cascade_sur_le_curriculum_et_les_modules(): void
    {
        $curriculum = Document::factory()->create();
        $programme = Programme::factory()->create(['curriculum_document_id' => $curriculum->id]);
        $syllabus = Document::factory()->create();
        $module = ProgrammeModule::factory()->create(['programme_id' => $programme->id, 'syllabus_document_id' => $syllabus->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.curricula.destroy', $programme->id))
            ->assertRedirect();

        $this->assertNotNull($programme->fresh()->deleted_at);
        $this->assertNotNull($module->fresh()->deleted_at);
        $this->assertNotNull(Document::onlyTrashed()->find($curriculum->id));
        $this->assertNotNull(Document::onlyTrashed()->find($syllabus->id));
    }

    public function test_restauration_cascade_restaure_aussi_les_modules_et_documents(): void
    {
        $curriculum = Document::factory()->create();
        $programme = Programme::factory()->create(['curriculum_document_id' => $curriculum->id]);
        $syllabus = Document::factory()->create();
        $module = ProgrammeModule::factory()->create(['programme_id' => $programme->id, 'syllabus_document_id' => $syllabus->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete(route('gestion.curricula.destroy', $programme->id))->assertRedirect();
        $this->actingAs($admin)->post(route('gestion.curricula.restore', $programme->id))->assertRedirect();

        $this->assertNull($programme->fresh()->deleted_at);
        $this->assertNull($module->fresh()->deleted_at);
        $this->assertNull(Document::query()->find($curriculum->id)->deleted_at);
        $this->assertNull(Document::query()->find($syllabus->id)->deleted_at);
    }

    public function test_suppression_definitive_met_les_documents_a_la_corbeille(): void
    {
        $curriculum = Document::factory()->create();
        $programme = Programme::factory()->create(['curriculum_document_id' => $curriculum->id]);
        $programme->delete();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.curricula.force-destroy', $programme->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('programmes', ['id' => $programme->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($curriculum->id));
    }

    public function test_vider_la_corbeille_supprime_tout_definitivement(): void
    {
        $admin = User::factory()->admin()->create();
        $programme = Programme::factory()->create();
        $programme->delete();
        $autreActif = Programme::factory()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.curricula.corbeille.vider'))
            ->assertRedirect();

        $this->assertDatabaseMissing('programmes', ['id' => $programme->id]);
        $this->assertDatabaseHas('programmes', ['id' => $autreActif->id]);
    }
}
