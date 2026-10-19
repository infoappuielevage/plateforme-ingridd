<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\EtatFinancier;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\EtatFinancierController — Gestion des États
 * financiers (voir son docblock). MÊME PRINCIPE général que
 * tests/Feature/ReunionControllerTest.php pour la structure (corbeille,
 * permissions, actions groupées, fichier qui devient un vrai
 * App\Models\Document), mais structure minimale : UN SEUL fichier par
 * enregistrement (`document_id` directement sur la ligne), pas de table de
 * "cases" séparée.
 */
class EtatFinancierControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.etats-financiers.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_etats_financiers',
            'name' => 'Sans droits',
            'permissions' => ['etats_financiers' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_etats_financiers']);

        $this->actingAs($utilisateur)->get(route('gestion.etats-financiers.index'))->assertForbidden();
    }

    public function test_la_creation_dun_etat_financier(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.etats-financiers.store'), [
                'annee' => 2024,
                'observation' => 'Exercice clos',
            ])
            ->assertRedirect();

        $etatFinancier = EtatFinancier::query()->firstOrFail();
        $this->assertSame(2024, $etatFinancier->annee);
        $this->assertSame('Exercice clos', $etatFinancier->observation);
        $this->assertSame($admin->id, $etatFinancier->created_by);
    }

    public function test_la_validation_exige_lannee(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.etats-financiers.store'), [])
            ->assertRedirect()
            ->assertSessionHasErrors('annee');

        $this->assertSame(0, EtatFinancier::query()->count());
    }

    /** L'année doit être unique parmi les états financiers déjà créés. */
    public function test_lannee_doit_etre_unique(): void
    {
        $admin = User::factory()->admin()->create();
        EtatFinancier::factory()->create(['annee' => 2023]);

        $this->actingAs($admin)
            ->post(route('gestion.etats-financiers.store'), ['annee' => 2023])
            ->assertRedirect()
            ->assertSessionHasErrors('annee');

        $this->assertSame(1, EtatFinancier::query()->where('annee', 2023)->count());
    }

    public function test_la_modification_fonctionne(): void
    {
        $admin = User::factory()->admin()->create();
        $etatFinancier = EtatFinancier::factory()->create(['annee' => 2022, 'observation' => 'Ancienne note']);

        $this->actingAs($admin)
            ->put(route('gestion.etats-financiers.update', $etatFinancier), [
                'annee' => 2022,
                'observation' => 'Note mise à jour',
            ])
            ->assertRedirect();

        $this->assertSame('Note mise à jour', $etatFinancier->fresh()->observation);
    }

    public function test_mise_a_la_corbeille_et_restauration(): void
    {
        $admin = User::factory()->admin()->create();
        $etatFinancier = EtatFinancier::factory()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.etats-financiers.destroy', $etatFinancier))
            ->assertRedirect();

        $this->assertNotNull($etatFinancier->fresh()->deleted_at);

        $this->actingAs($admin)
            ->post(route('gestion.etats-financiers.restore', $etatFinancier->id))
            ->assertRedirect();

        $this->assertNull($etatFinancier->fresh()->deleted_at);
    }

    /** Mise à la corbeille de l'état financier met aussi son document attaché à la corbeille (cascade). */
    public function test_mise_a_la_corbeille_met_aussi_le_document_a_la_corbeille(): void
    {
        $document = Document::factory()->create();
        $etatFinancier = EtatFinancier::factory()->create(['document_id' => $document->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.etats-financiers.destroy', $etatFinancier))
            ->assertRedirect();

        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    public function test_suppression_definitive_met_le_document_encore_attache_a_la_corbeille(): void
    {
        $document = Document::factory()->create();
        $etatFinancier = EtatFinancier::factory()->create(['document_id' => $document->id]);
        $etatFinancier->delete();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.etats-financiers.force-destroy', $etatFinancier->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('etats_financiers', ['id' => $etatFinancier->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    public function test_vider_la_corbeille_supprime_tout_definitivement(): void
    {
        $admin = User::factory()->admin()->create();
        $etatFinancier = EtatFinancier::factory()->create();
        $etatFinancier->delete();
        $autreActif = EtatFinancier::factory()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.etats-financiers.corbeille.vider'))
            ->assertRedirect();

        $this->assertDatabaseMissing('etats_financiers', ['id' => $etatFinancier->id]);
        $this->assertDatabaseHas('etats_financiers', ['id' => $autreActif->id]);
    }

    public function test_mise_a_la_corbeille_groupee(): void
    {
        $admin = User::factory()->admin()->create();
        $a = EtatFinancier::factory()->create();
        $b = EtatFinancier::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.etats-financiers.corbeille-groupee'), ['etats_financiers' => [$a->id, $b->id]])
            ->assertRedirect();

        $this->assertNotNull($a->fresh()->deleted_at);
        $this->assertNotNull($b->fresh()->deleted_at);
    }

    public function test_restauration_groupee(): void
    {
        $admin = User::factory()->admin()->create();
        $a = EtatFinancier::factory()->create();
        $a->delete();
        $b = EtatFinancier::factory()->create();
        $b->delete();

        $this->actingAs($admin)
            ->post(route('gestion.etats-financiers.corbeille.restaurer-groupe'), ['etats_financiers' => [$a->id, $b->id]])
            ->assertRedirect();

        $this->assertNull($a->fresh()->deleted_at);
        $this->assertNull($b->fresh()->deleted_at);
    }

    public function test_suppression_definitive_groupee(): void
    {
        $admin = User::factory()->admin()->create();
        $a = EtatFinancier::factory()->create();
        $a->delete();
        $b = EtatFinancier::factory()->create();
        $b->delete();

        $this->actingAs($admin)
            ->post(route('gestion.etats-financiers.corbeille.force-destroy-groupe'), ['etats_financiers' => [$a->id, $b->id]])
            ->assertRedirect();

        $this->assertDatabaseMissing('etats_financiers', ['id' => $a->id]);
        $this->assertDatabaseMissing('etats_financiers', ['id' => $b->id]);
    }

    public function test_deposer_le_fichier_cree_un_document_et_remplit_la_case(): void
    {
        Storage::fake('documents');

        $admin = User::factory()->admin()->create();
        $type = TypeDocument::factory()->create(['code' => 'ETAT_FINANCIER']);
        $etatFinancier = EtatFinancier::factory()->create(['annee' => 2024]);

        $this->actingAs($admin)
            ->post(route('gestion.etats-financiers.fichier.store', $etatFinancier), [
                'fichier' => UploadedFile::fake()->create('etat.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $etatFinancier->refresh();
        $this->assertNotNull($etatFinancier->document_id);

        $document = Document::query()->findOrFail($etatFinancier->document_id);
        $this->assertSame($type->id, $document->type_document_id);
        $this->assertSame($admin->id, $document->uploaded_by);
    }

    public function test_remplacer_le_fichier_met_lancien_document_a_la_corbeille(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'ETAT_FINANCIER']);

        $admin = User::factory()->admin()->create();
        $ancienDocument = Document::factory()->create();
        $etatFinancier = EtatFinancier::factory()->create(['document_id' => $ancienDocument->id]);

        $this->actingAs($admin)
            ->post(route('gestion.etats-financiers.fichier.store', $etatFinancier), [
                'fichier' => UploadedFile::fake()->create('nouveau.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $etatFinancier->refresh();
        $this->assertNotSame($ancienDocument->id, $etatFinancier->document_id);
        $this->assertNotNull(Document::onlyTrashed()->find($ancienDocument->id));
    }

    public function test_retirer_le_fichier_vide_la_case_sans_la_supprimer(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create();
        $etatFinancier = EtatFinancier::factory()->create(['document_id' => $document->id]);

        $this->actingAs($admin)
            ->delete(route('gestion.etats-financiers.fichier.destroy', $etatFinancier))
            ->assertRedirect();

        $etatFinancier->refresh();
        $this->assertNull($etatFinancier->document_id);
        $this->assertDatabaseHas('etats_financiers', ['id' => $etatFinancier->id]);
    }

    /** Un fichier verrouillé ne peut être ni remplacé ni retiré. */
    public function test_le_fichier_verrouille_ne_peut_pas_etre_remplace_ni_retire(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'ETAT_FINANCIER']);

        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create(['verrouille_le' => now()]);
        $etatFinancier = EtatFinancier::factory()->create(['document_id' => $document->id]);

        $this->actingAs($admin)
            ->post(route('gestion.etats-financiers.fichier.store', $etatFinancier), [
                'fichier' => UploadedFile::fake()->create('remplacement.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('verrouillage');

        $this->actingAs($admin)
            ->delete(route('gestion.etats-financiers.fichier.destroy', $etatFinancier))
            ->assertRedirect()
            ->assertSessionHasErrors('verrouillage');

        $this->assertSame($document->id, $etatFinancier->fresh()->document_id);
    }

    public function test_les_actions_groupees_exigent_le_droit_de_suppression(): void
    {
        Role::query()->create([
            'slug' => 'sans_droit_suppr_etats_financiers',
            'name' => 'Sans droit suppr',
            'permissions' => ['etats_financiers' => ['view' => true, 'delete' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droit_suppr_etats_financiers']);
        $etatFinancier = EtatFinancier::factory()->create();

        $this->actingAs($utilisateur)
            ->post(route('gestion.etats-financiers.corbeille-groupee'), ['etats_financiers' => [$etatFinancier->id]])
            ->assertForbidden();
    }
}
