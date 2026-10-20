<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\CahierPedagogique;
use App\Models\Document;
use App\Models\Filiere;
use App\Models\Niveau;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\CahierPedagogiqueController — "Document INGRIDD",
 * nouveau volet : le Cahier pédagogique (année académique + niveau +
 * filière, demande explicite du client). EXACT MIROIR de
 * ProgrammeControllerTest, voir son docblock.
 */
class CahierPedagogiqueControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.cahiers-pedagogiques.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_cahiers_pedagogiques',
            'name' => 'Sans droits',
            'permissions' => ['cahiers_pedagogiques' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_cahiers_pedagogiques']);

        $this->actingAs($utilisateur)->get(route('gestion.cahiers-pedagogiques.index'))->assertForbidden();
    }

    public function test_la_creation_dun_cahier(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        $niveau = Niveau::factory()->create();
        $filiere = Filiere::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.cahiers-pedagogiques.store'), [
                'annee_academique_id' => $annee->id,
                'niveau_id' => $niveau->id,
                'filiere_id' => $filiere->id,
                'ordre' => 1,
                'actif' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('cahiers_pedagogiques', [
            'annee_academique_id' => $annee->id,
            'niveau_id' => $niveau->id,
            'filiere_id' => $filiere->id,
            'created_by' => $admin->id,
        ]);
    }

    /** Unicité de la combinaison année/niveau/filière. */
    public function test_une_meme_combinaison_ne_peut_etre_creee_deux_fois(): void
    {
        $admin = User::factory()->admin()->create();
        $cahier = CahierPedagogique::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.cahiers-pedagogiques.store'), [
                'annee_academique_id' => $cahier->annee_academique_id,
                'niveau_id' => $cahier->niveau_id,
                'filiere_id' => $cahier->filiere_id,
                'ordre' => 0,
                'actif' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('annee_academique_id');

        $this->assertSame(1, CahierPedagogique::query()
            ->where('annee_academique_id', $cahier->annee_academique_id)
            ->where('niveau_id', $cahier->niveau_id)
            ->where('filiere_id', $cahier->filiere_id)
            ->count());
    }

    /** annee_academique_id/niveau_id/filiere_id ne sont plus modifiables après création. */
    public function test_la_combinaison_nest_pas_modifiable(): void
    {
        $admin = User::factory()->admin()->create();
        $cahier = CahierPedagogique::factory()->create();
        $autreNiveau = Niveau::factory()->create();

        $this->actingAs($admin)
            ->put(route('gestion.cahiers-pedagogiques.update', $cahier->id), [
                'niveau_id' => $autreNiveau->id,
                'libelle' => 'Nouveau libellé',
                'ordre' => 5,
                'actif' => '1',
            ])
            ->assertRedirect();

        $cahier->refresh();
        $this->assertNotEquals($autreNiveau->id, $cahier->niveau_id);
        $this->assertSame('Nouveau libellé', $cahier->libelle);
    }

    public function test_libelle_affiche_retombe_sur_annee_niveau_filiere_si_vide(): void
    {
        $annee = AnneeAcademique::factory()->create(['libelle' => '2025-2026']);
        $niveau = Niveau::factory()->create(['libelle' => 'Licence 1']);
        $filiere = Filiere::factory()->create(['libelle' => 'EGEO']);
        $cahier = CahierPedagogique::factory()->create([
            'annee_academique_id' => $annee->id,
            'niveau_id' => $niveau->id,
            'filiere_id' => $filiere->id,
            'libelle' => null,
        ]);

        $this->assertSame('2025-2026 — Licence 1 — EGEO', $cahier->libelleAffiche());
    }

    public function test_deposer_le_fichier_du_cahier(): void
    {
        Storage::fake('documents');
        $type = TypeDocument::factory()->create(['code' => 'CAHIER_PEDAGOGIQUE']);
        $cahier = CahierPedagogique::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.cahiers-pedagogiques.fichier.store', $cahier->id), [
                'fichier' => UploadedFile::fake()->create('cahier.pdf', 100),
            ])
            ->assertRedirect();

        $cahier->refresh();
        $this->assertNotNull($cahier->document_id);
        $this->assertSame($type->id, $cahier->document->type_document_id);
    }

    public function test_mise_a_la_corbeille_puis_restauration_avec_document(): void
    {
        $document = Document::factory()->create();
        $cahier = CahierPedagogique::factory()->create(['document_id' => $document->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete(route('gestion.cahiers-pedagogiques.destroy', $cahier->id))->assertRedirect();
        $this->assertNotNull($cahier->fresh()->deleted_at);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));

        $this->actingAs($admin)->post(route('gestion.cahiers-pedagogiques.restore', $cahier->id))->assertRedirect();
        $this->assertNull($cahier->fresh()->deleted_at);
        $this->assertNull(Document::query()->find($document->id)->deleted_at);
    }

    public function test_suppression_definitive_met_le_document_a_la_corbeille(): void
    {
        $document = Document::factory()->create();
        $cahier = CahierPedagogique::factory()->create(['document_id' => $document->id]);
        $cahier->delete();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.cahiers-pedagogiques.force-destroy', $cahier->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('cahiers_pedagogiques', ['id' => $cahier->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }
}
