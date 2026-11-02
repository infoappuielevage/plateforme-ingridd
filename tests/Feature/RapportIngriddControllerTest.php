<?php

namespace Tests\Feature;

use App\Http\Controllers\RapportIngriddController;
use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\RapportIngridd;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\RapportIngriddController — "Document INGRIDD",
 * deuxième volet (voir son docblock) : DEUX fichiers par année académique
 * (rentrée/fin d'année), chacun sa propre paire de routes.
 */
class RapportIngriddControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.rapports-ingridd.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_rapports_ingridd',
            'name' => 'Sans droits',
            'permissions' => ['rapports_ingridd' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_rapports_ingridd']);

        $this->actingAs($utilisateur)->get(route('gestion.rapports-ingridd.index'))->assertForbidden();
    }

    public function test_une_nouvelle_annee_academique_recoit_automatiquement_sa_case(): void
    {
        $annee = AnneeAcademique::factory()->create();

        $this->assertDatabaseHas('rapports_ingridd', [
            'annee_academique_id' => $annee->id,
            'rapport_rentree_document_id' => null,
            'rapport_fin_annee_document_id' => null,
        ]);
    }

    public function test_deposer_le_rapport_de_rentree(): void
    {
        Storage::fake('documents');
        $type = TypeDocument::factory()->create(['code' => 'RAPPORT_RENTREE']);
        $annee = AnneeAcademique::factory()->create();
        $rapport = RapportIngridd::query()->where('annee_academique_id', $annee->id)->firstOrFail();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.rapports-ingridd.fichier-rentree.store', $rapport->id), [
                'fichier' => UploadedFile::fake()->create('rentree.pdf', 100),
            ])
            ->assertRedirect();

        $rapport->refresh();
        $this->assertNotNull($rapport->rapport_rentree_document_id);
        $this->assertNull($rapport->rapport_fin_annee_document_id);
        $this->assertSame($type->id, $rapport->rapportRentree->type_document_id);
    }

    public function test_deposer_le_rapport_de_fin_annee(): void
    {
        Storage::fake('documents');
        $type = TypeDocument::factory()->create(['code' => 'RAPPORT_FIN_ANNEE']);
        $annee = AnneeAcademique::factory()->create();
        $rapport = RapportIngridd::query()->where('annee_academique_id', $annee->id)->firstOrFail();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.rapports-ingridd.fichier-fin-annee.store', $rapport->id), [
                'fichier' => UploadedFile::fake()->create('fin-annee.pdf', 100),
            ])
            ->assertRedirect();

        $rapport->refresh();
        $this->assertNotNull($rapport->rapport_fin_annee_document_id);
        $this->assertNull($rapport->rapport_rentree_document_id);
        $this->assertSame($type->id, $rapport->rapportFinAnnee->type_document_id);
    }

    /** Les deux volets sont bien indépendants : déposer l'un ne touche pas l'autre. */
    public function test_les_deux_volets_sont_independants(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'RAPPORT_RENTREE']);
        TypeDocument::factory()->create(['code' => 'RAPPORT_FIN_ANNEE']);
        $annee = AnneeAcademique::factory()->create();
        $rapport = RapportIngridd::query()->where('annee_academique_id', $annee->id)->firstOrFail();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('gestion.rapports-ingridd.fichier-rentree.store', $rapport->id), [
            'fichier' => UploadedFile::fake()->create('rentree.pdf', 50),
        ])->assertRedirect();
        $this->actingAs($admin)->post(route('gestion.rapports-ingridd.fichier-fin-annee.store', $rapport->id), [
            'fichier' => UploadedFile::fake()->create('fin.pdf', 50),
        ])->assertRedirect();

        $rapport->refresh();
        $this->assertNotNull($rapport->rapport_rentree_document_id);
        $this->assertNotNull($rapport->rapport_fin_annee_document_id);
        $this->assertNotEquals($rapport->rapport_rentree_document_id, $rapport->rapport_fin_annee_document_id);

        $this->actingAs($admin)->delete(route('gestion.rapports-ingridd.fichier-rentree.destroy', $rapport->id))->assertRedirect();

        $rapport->refresh();
        $this->assertNull($rapport->rapport_rentree_document_id);
        $this->assertNotNull($rapport->rapport_fin_annee_document_id);
    }

    public function test_un_fichier_verrouille_ne_peut_pas_etre_retire(): void
    {
        $document = Document::factory()->create(['verrouille_le' => now()]);
        $annee = AnneeAcademique::factory()->create();
        $rapport = RapportIngridd::query()->where('annee_academique_id', $annee->id)->firstOrFail();
        $rapport->update(['rapport_rentree_document_id' => $document->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.rapports-ingridd.fichier-rentree.destroy', $rapport->id))
            ->assertRedirect()
            ->assertSessionHasErrors('verrouillage');

        $this->assertNotNull($rapport->fresh()->rapport_rentree_document_id);
    }

    /** Même repli par défaut que StatistiqueIngriddControllerTest équivalent — voir son docblock. */
    public function test_les_annees_au_dela_du_seuil_sont_repliees_par_defaut(): void
    {
        $admin = User::factory()->admin()->create();
        AnneeAcademique::factory()->count(RapportIngriddController::NOMBRE_ANNEES_VISIBLES + 2)->create();

        $this->actingAs($admin)
            ->get(route('gestion.rapports-ingridd.index'))
            ->assertOk()
            ->assertSee('data-lignes-repliees', false)
            ->assertSee('Voir les 2 année(s) précédente(s)');
    }

    /**
     * Une seule assertion (pas de `data-lignes-repliees`) — voir le docblock
     * du test équivalent dans StatistiqueIngriddControllerTest : la classe
     * `.lignes-repliees-basculer` est toujours présente dans le script
     * délégué partagé du layout, bouton affiché ou non.
     */
    public function test_le_pied_voir_plus_est_absent_sous_le_seuil(): void
    {
        $admin = User::factory()->admin()->create();
        AnneeAcademique::factory()->count(3)->create();

        $this->actingAs($admin)
            ->get(route('gestion.rapports-ingridd.index'))
            ->assertOk()
            ->assertDontSee('data-lignes-repliees', false);
    }
}
