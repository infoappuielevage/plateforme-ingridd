<?php

namespace Tests\Feature;

use App\Models\Document;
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
 * App\Http\Controllers\SyllabusController — "Document INGRIDD", cinquième
 * volet (voir son docblock) : droit 'syllabus' SÉPARÉ de 'curricula'
 * (décision explicite du client), pour qu'un rôle "chargé de cours" puisse
 * gérer la liste des modules/syllabus SANS pouvoir créer/modifier un
 * programme lui-même.
 */
class SyllabusControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste_des_programmes(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.syllabus.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_syllabus',
            'name' => 'Sans droits',
            'permissions' => ['syllabus' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_syllabus']);

        $this->actingAs($utilisateur)->get(route('gestion.syllabus.index'))->assertForbidden();
    }

    /** Un rôle "chargé de cours" avec UNIQUEMENT le droit 'syllabus' peut gérer les modules, mais pas les programmes (droit 'curricula' séparé). */
    public function test_un_role_charge_de_cours_a_acces_au_syllabus_sans_les_curricula(): void
    {
        Role::query()->create([
            'slug' => 'charge_de_cours',
            'name' => 'Chargé de cours',
            'permissions' => [
                'syllabus' => ['view' => true, 'create' => true, 'edit' => true, 'delete' => true],
                'curricula' => ['view' => false],
            ],
        ]);
        $chargeDeCours = User::factory()->create(['role' => 'charge_de_cours']);
        $programme = Programme::factory()->create();

        $this->actingAs($chargeDeCours)->get(route('gestion.syllabus.show', $programme->id))->assertOk();
        $this->actingAs($chargeDeCours)->get(route('gestion.curricula.index'))->assertForbidden();
    }

    public function test_ajouter_un_module(): void
    {
        $admin = User::factory()->admin()->create();
        $programme = Programme::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.syllabus.modules.store', $programme->id), [
                'libelle' => 'Algorithmique',
                'ordre' => 1,
                'actif' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('programme_modules', [
            'programme_id' => $programme->id,
            'libelle' => 'Algorithmique',
            'created_by' => $admin->id,
        ]);
    }

    /** Unicité du libellé PAR programme — un même libellé est accepté sur deux programmes différents. */
    public function test_le_libelle_du_module_est_unique_par_programme(): void
    {
        $admin = User::factory()->admin()->create();
        $programme = Programme::factory()->create();
        ProgrammeModule::factory()->create(['programme_id' => $programme->id, 'libelle' => 'Algorithmique']);

        $this->actingAs($admin)
            ->post(route('gestion.syllabus.modules.store', $programme->id), [
                'libelle' => 'Algorithmique',
                'ordre' => 0,
                'actif' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('libelle');

        $autreProgramme = Programme::factory()->create();
        $this->actingAs($admin)
            ->post(route('gestion.syllabus.modules.store', $autreProgramme->id), [
                'libelle' => 'Algorithmique',
                'ordre' => 0,
                'actif' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ProgrammeModule::query()->where('programme_id', $autreProgramme->id)->where('libelle', 'Algorithmique')->count());
    }

    public function test_deposer_le_syllabus_dun_module(): void
    {
        Storage::fake('documents');
        $type = TypeDocument::factory()->create(['code' => 'SYLLABUS_FILIERES']);
        $programme = Programme::factory()->create();
        $module = ProgrammeModule::factory()->create(['programme_id' => $programme->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.syllabus.modules.fichier.store', ['programme' => $programme->id, 'module' => $module->id]), [
                'fichier' => UploadedFile::fake()->create('syllabus.pdf', 100),
            ])
            ->assertRedirect();

        $module->refresh();
        $this->assertNotNull($module->syllabus_document_id);
        $this->assertSame($type->id, $module->syllabus->type_document_id);
    }

    /** Un module d'un autre programme ne peut pas être ciblé (lien trafiqué). */
    public function test_un_module_dun_autre_programme_est_introuvable(): void
    {
        $admin = User::factory()->admin()->create();
        $programmeA = Programme::factory()->create();
        $programmeB = Programme::factory()->create();
        $moduleDeB = ProgrammeModule::factory()->create(['programme_id' => $programmeB->id]);

        $this->actingAs($admin)
            ->delete(route('gestion.syllabus.modules.destroy', ['programme' => $programmeA->id, 'module' => $moduleDeB->id]))
            ->assertNotFound();
    }

    public function test_mise_a_la_corbeille_dun_module_cascade_sur_son_syllabus(): void
    {
        $document = Document::factory()->create();
        $programme = Programme::factory()->create();
        $module = ProgrammeModule::factory()->create(['programme_id' => $programme->id, 'syllabus_document_id' => $document->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.syllabus.modules.destroy', ['programme' => $programme->id, 'module' => $module->id]))
            ->assertRedirect();

        $this->assertNotNull($module->fresh()->deleted_at);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    public function test_restauration_dun_module(): void
    {
        $document = Document::factory()->create();
        $programme = Programme::factory()->create();
        $module = ProgrammeModule::factory()->create(['programme_id' => $programme->id, 'syllabus_document_id' => $document->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete(route('gestion.syllabus.modules.destroy', ['programme' => $programme->id, 'module' => $module->id]))->assertRedirect();
        $this->actingAs($admin)->post(route('gestion.syllabus.modules.restore', ['programme' => $programme->id, 'module' => $module->id]))->assertRedirect();

        $this->assertNull($module->fresh()->deleted_at);
        $this->assertNull(Document::query()->find($document->id)->deleted_at);
    }

    public function test_vider_la_corbeille_dun_programme_ne_touche_pas_les_autres(): void
    {
        $admin = User::factory()->admin()->create();
        $programmeA = Programme::factory()->create();
        $moduleA = ProgrammeModule::factory()->create(['programme_id' => $programmeA->id]);
        $moduleA->delete();

        $programmeB = Programme::factory()->create();
        $moduleB = ProgrammeModule::factory()->create(['programme_id' => $programmeB->id]);
        $moduleB->delete();

        $this->actingAs($admin)
            ->delete(route('gestion.syllabus.corbeille.vider', $programmeA->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('programme_modules', ['id' => $moduleA->id]);
        $this->assertDatabaseHas('programme_modules', ['id' => $moduleB->id]);
    }
}
