<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Depense;
use App\Models\Document;
use App\Models\Role;
use App\Models\TypeDepense;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\DepenseController — Gestion des Dépenses (voir son
 * docblock). Contrairement aux autres écrans à cases (Réunions, Contrats...),
 * aucune création manuelle ici : une ligne App\Models\Depense existe déjà
 * (catégorie × année académique, voir TypeDepenseControllerTest pour la
 * synchronisation) — ce contrôleur ne fait que déposer/retirer les deux
 * cases fixes (bordereau PDF + fichier Excel) sur une ligne existante.
 */
class DepenseControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste_dune_categorie(): void
    {
        $admin = User::factory()->admin()->create();
        $typeDepense = TypeDepense::factory()->create(['actif' => true]);

        $this->actingAs($admin)
            ->get(route('gestion.depenses.index', $typeDepense->code))
            ->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_depenses',
            'name' => 'Sans droits',
            'permissions' => ['depenses' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_depenses']);
        $typeDepense = TypeDepense::factory()->create(['actif' => true]);

        $this->actingAs($utilisateur)
            ->get(route('gestion.depenses.index', $typeDepense->code))
            ->assertForbidden();
    }

    /** Une catégorie désactivée (voir App\Models\TypeDepense::actif) n'est plus accessible, même directement par son code. */
    public function test_une_categorie_inactive_renvoie_une_404(): void
    {
        $admin = User::factory()->admin()->create();
        $typeDepense = TypeDepense::factory()->create(['actif' => false]);

        $this->actingAs($admin)
            ->get(route('gestion.depenses.index', $typeDepense->code))
            ->assertNotFound();
    }

    public function test_deposer_le_bordereau_cree_un_document_et_remplit_la_case(): void
    {
        Storage::fake('documents');

        $admin = User::factory()->admin()->create();
        $type = TypeDocument::factory()->create(['code' => 'DEPENSE']);
        $annee = AnneeAcademique::factory()->create();
        $typeDepense = TypeDepense::factory()->create();
        $depense = Depense::factory()->create(['annee_academique_id' => $annee->id, 'type_depense_id' => $typeDepense->id]);

        $this->actingAs($admin)
            ->post(route('gestion.depenses.bordereau.store', ['typeDepense' => $typeDepense->code, 'depense' => $depense->id]), [
                'fichier' => UploadedFile::fake()->create('bordereau.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $depense->refresh();
        $this->assertNotNull($depense->bordereau_document_id);

        $document = Document::query()->findOrFail($depense->bordereau_document_id);
        $this->assertSame($type->id, $document->type_document_id);
        $this->assertSame($depense->annee_academique_id, $document->annee_academique_id);
        $this->assertSame($admin->id, $document->uploaded_by);
    }

    /** Remplacer le bordereau met l'ancien document à la corbeille (jamais supprimé tout de suite). */
    public function test_remplacer_le_bordereau_met_lancien_document_a_la_corbeille(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'DEPENSE']);

        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        $typeDepense = TypeDepense::factory()->create();
        $ancienDocument = Document::factory()->create();
        $depense = Depense::factory()->create([
            'annee_academique_id' => $annee->id,
            'type_depense_id' => $typeDepense->id,
            'bordereau_document_id' => $ancienDocument->id,
        ]);

        $this->actingAs($admin)
            ->post(route('gestion.depenses.bordereau.store', ['typeDepense' => $typeDepense->code, 'depense' => $depense->id]), [
                'fichier' => UploadedFile::fake()->create('nouveau.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $depense->refresh();
        $this->assertNotSame($ancienDocument->id, $depense->bordereau_document_id);
        $this->assertNotNull(Document::onlyTrashed()->find($ancienDocument->id));
    }

    /** Retirer le bordereau vide la case sans supprimer la ligne Depense elle-même. */
    public function test_retirer_le_bordereau_vide_la_case_sans_la_supprimer(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        $typeDepense = TypeDepense::factory()->create();
        $document = Document::factory()->create();
        $depense = Depense::factory()->create([
            'annee_academique_id' => $annee->id,
            'type_depense_id' => $typeDepense->id,
            'bordereau_document_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('gestion.depenses.bordereau.destroy', ['typeDepense' => $typeDepense->code, 'depense' => $depense->id]))
            ->assertRedirect();

        $depense->refresh();
        $this->assertNull($depense->bordereau_document_id);
        $this->assertDatabaseHas('depenses', ['id' => $depense->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    public function test_deposer_le_fichier_excel_cree_un_document_et_remplit_la_case(): void
    {
        Storage::fake('documents');

        $admin = User::factory()->admin()->create();
        $type = TypeDocument::factory()->create(['code' => 'DEPENSE']);
        $annee = AnneeAcademique::factory()->create();
        $typeDepense = TypeDepense::factory()->create();
        $depense = Depense::factory()->create(['annee_academique_id' => $annee->id, 'type_depense_id' => $typeDepense->id]);

        $this->actingAs($admin)
            ->post(route('gestion.depenses.excel.store', ['typeDepense' => $typeDepense->code, 'depense' => $depense->id]), [
                'fichier' => UploadedFile::fake()->create('releve.xlsx', 100),
            ])
            ->assertRedirect();

        $depense->refresh();
        $this->assertNotNull($depense->excel_document_id);

        $document = Document::query()->findOrFail($depense->excel_document_id);
        $this->assertSame($type->id, $document->type_document_id);
    }

    public function test_retirer_le_fichier_excel_vide_la_case_sans_la_supprimer(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        $typeDepense = TypeDepense::factory()->create();
        $document = Document::factory()->create();
        $depense = Depense::factory()->create([
            'annee_academique_id' => $annee->id,
            'type_depense_id' => $typeDepense->id,
            'excel_document_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('gestion.depenses.excel.destroy', ['typeDepense' => $typeDepense->code, 'depense' => $depense->id]))
            ->assertRedirect();

        $depense->refresh();
        $this->assertNull($depense->excel_document_id);
        $this->assertDatabaseHas('depenses', ['id' => $depense->id]);
    }

    /** Une dépense n'appartenant pas à la catégorie de l'URL ne peut jamais être atteinte (lien trafiqué). */
    public function test_une_depense_dune_autre_categorie_ne_peut_pas_etre_modifiee(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        $typeA = TypeDepense::factory()->create();
        $typeB = TypeDepense::factory()->create();
        $depenseDeB = Depense::factory()->create(['annee_academique_id' => $annee->id, 'type_depense_id' => $typeB->id]);

        $this->actingAs($admin)
            ->post(route('gestion.depenses.bordereau.store', ['typeDepense' => $typeA->code, 'depense' => $depenseDeB->id]), [
                'fichier' => UploadedFile::fake()->create('bordereau.pdf', 100, 'application/pdf'),
            ])
            ->assertNotFound();
    }

    /** Un bordereau verrouillé ne peut être ni remplacé ni retiré. */
    public function test_le_bordereau_verrouille_ne_peut_pas_etre_remplace_ni_retire(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'DEPENSE']);

        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        $typeDepense = TypeDepense::factory()->create();
        $document = Document::factory()->create(['verrouille_le' => now()]);
        $depense = Depense::factory()->create([
            'annee_academique_id' => $annee->id,
            'type_depense_id' => $typeDepense->id,
            'bordereau_document_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->post(route('gestion.depenses.bordereau.store', ['typeDepense' => $typeDepense->code, 'depense' => $depense->id]), [
                'fichier' => UploadedFile::fake()->create('remplacement.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('verrouillage');

        $this->actingAs($admin)
            ->delete(route('gestion.depenses.bordereau.destroy', ['typeDepense' => $typeDepense->code, 'depense' => $depense->id]))
            ->assertRedirect()
            ->assertSessionHasErrors('verrouillage');

        $depense->refresh();
        $this->assertSame($document->id, $depense->bordereau_document_id);
    }
}
