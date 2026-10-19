<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\RecetteDossier;
use App\Models\RecetteDossierFichier;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\RecetteDossierController — Gestion des Recettes >
 * Retrait diplôme / Frais de soutenance (voir son docblock). UN SEUL
 * contrôleur pour les deux volets, distingués par le segment d'URL `{type}`
 * ("retrait-diplome"|"frais-soutenance", voir RecetteDossierController::
 * TYPES_URL) — le point testé en plus par rapport à
 * tests/Feature/ListeFinanceEtudiantControllerTest.php (structure par
 * ailleurs identique) est justement cette distinction par type : un dossier
 * d'un volet ne doit jamais être atteignable depuis l'URL de l'autre, et
 * l'unicité par année académique est scopée à chaque volet indépendamment.
 */
class RecetteDossierControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste_des_deux_volets(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.recettes.dossiers.index', 'retrait-diplome'))->assertOk();
        $this->actingAs($admin)->get(route('gestion.recettes.dossiers.index', 'frais-soutenance'))->assertOk();
    }

    public function test_un_segment_de_type_inconnu_renvoie_une_404(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('gestion.recettes.dossiers.index', 'type-qui-nexiste-pas'))
            ->assertNotFound();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_recettes',
            'name' => 'Sans droits',
            'permissions' => ['recettes' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_recettes']);

        $this->actingAs($utilisateur)
            ->get(route('gestion.recettes.dossiers.index', 'retrait-diplome'))
            ->assertForbidden();
    }

    public function test_la_creation_dun_dossier(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.recettes.dossiers.store', 'retrait-diplome'), ['annee_academique_id' => $annee->id])
            ->assertRedirect();

        $this->assertDatabaseHas('recette_dossiers', [
            'annee_academique_id' => $annee->id,
            'type' => RecetteDossier::TYPE_RETRAIT_DIPLOME,
            'created_by' => $admin->id,
        ]);
    }

    public function test_la_validation_exige_lannee_academique(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.recettes.dossiers.store', 'retrait-diplome'), [])
            ->assertRedirect()
            ->assertSessionHasErrors('annee_academique_id');

        $this->assertSame(0, RecetteDossier::query()->count());
    }

    /** Un seul dossier par année académique ET par volet — mais le même volet seulement : la même année reste libre pour l'AUTRE volet. */
    public function test_lunicite_est_scopee_par_volet(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        RecetteDossier::factory()->create(['annee_academique_id' => $annee->id, 'type' => RecetteDossier::TYPE_RETRAIT_DIPLOME]);

        $this->actingAs($admin)
            ->post(route('gestion.recettes.dossiers.store', 'retrait-diplome'), ['annee_academique_id' => $annee->id])
            ->assertRedirect()
            ->assertSessionHasErrors('annee_academique_id');

        $this->actingAs($admin)
            ->post(route('gestion.recettes.dossiers.store', 'frais-soutenance'), ['annee_academique_id' => $annee->id])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, RecetteDossier::query()->where('type', RecetteDossier::TYPE_RETRAIT_DIPLOME)->count());
        $this->assertSame(1, RecetteDossier::query()->where('type', RecetteDossier::TYPE_FRAIS_SOUTENANCE)->count());
    }

    /** Un dossier "frais de soutenance" ne doit jamais être accessible via l'URL "retrait-diplome". */
    public function test_404_si_le_dossier_nappartient_pas_au_volet_de_lurl(): void
    {
        $admin = User::factory()->admin()->create();
        $dossier = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_FRAIS_SOUTENANCE]);

        $this->actingAs($admin)
            ->get(route('gestion.recettes.dossiers.show', ['type' => 'retrait-diplome', 'dossier' => $dossier->id]))
            ->assertNotFound();
    }

    public function test_mise_a_la_corbeille_et_restauration(): void
    {
        $admin = User::factory()->admin()->create();
        $dossier = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_RETRAIT_DIPLOME]);

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.dossiers.destroy', ['type' => 'retrait-diplome', 'dossier' => $dossier->id]))
            ->assertRedirect();

        $this->assertNotNull($dossier->fresh()->deleted_at);

        $this->actingAs($admin)
            ->post(route('gestion.recettes.dossiers.restore', ['type' => 'retrait-diplome', 'dossier' => $dossier->id]))
            ->assertRedirect();

        $this->assertNull($dossier->fresh()->deleted_at);
    }

    public function test_mise_a_la_corbeille_met_aussi_les_documents_a_la_corbeille(): void
    {
        $document = Document::factory()->create();
        $dossier = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_RETRAIT_DIPLOME]);
        RecetteDossierFichier::factory()->create(['recette_dossier_id' => $dossier->id, 'document_id' => $document->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.dossiers.destroy', ['type' => 'retrait-diplome', 'dossier' => $dossier->id]))
            ->assertRedirect();

        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    public function test_suppression_definitive_met_les_documents_encore_attaches_a_la_corbeille(): void
    {
        $document = Document::factory()->create();
        $dossier = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_RETRAIT_DIPLOME]);
        RecetteDossierFichier::factory()->create(['recette_dossier_id' => $dossier->id, 'document_id' => $document->id]);
        $dossier->delete();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.dossiers.force-destroy', ['type' => 'retrait-diplome', 'dossier' => $dossier->id]))
            ->assertRedirect();

        $this->assertDatabaseMissing('recette_dossiers', ['id' => $dossier->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    /** "Vider la corbeille" est scopé au volet de l'URL : ne touche jamais l'autre volet. */
    public function test_vider_la_corbeille_ne_touche_pas_lautre_volet(): void
    {
        $admin = User::factory()->admin()->create();

        $diplome = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_RETRAIT_DIPLOME]);
        $diplome->delete();

        $soutenance = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_FRAIS_SOUTENANCE]);
        $soutenance->delete();

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.dossiers.corbeille.vider', 'retrait-diplome'))
            ->assertRedirect();

        $this->assertDatabaseMissing('recette_dossiers', ['id' => $diplome->id]);
        $this->assertDatabaseHas('recette_dossiers', ['id' => $soutenance->id]);
    }

    public function test_ajouter_un_fichier_cree_une_nouvelle_ligne_remplie(): void
    {
        Storage::fake('documents');

        $admin = User::factory()->admin()->create();
        $type = TypeDocument::factory()->create(['code' => 'RECETTE']);
        $dossier = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_RETRAIT_DIPLOME]);

        $this->actingAs($admin)
            ->post(route('gestion.recettes.dossiers.fichiers.store', ['type' => 'retrait-diplome', 'dossier' => $dossier->id]), [
                'fichier' => UploadedFile::fake()->create('liste.xlsx', 100),
            ])
            ->assertRedirect();

        $fichier = RecetteDossierFichier::query()->where('recette_dossier_id', $dossier->id)->firstOrFail();
        $this->assertSame(1, $fichier->numero);

        $document = Document::query()->findOrFail($fichier->document_id);
        $this->assertSame($type->id, $document->type_document_id);
    }

    public function test_ajouter_plusieurs_fichiers_incremente_le_numero(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'RECETTE']);

        $admin = User::factory()->admin()->create();
        $dossier = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_FRAIS_SOUTENANCE]);

        $this->actingAs($admin)->post(route('gestion.recettes.dossiers.fichiers.store', ['type' => 'frais-soutenance', 'dossier' => $dossier->id]), [
            'fichier' => UploadedFile::fake()->create('un.xlsx', 50),
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('gestion.recettes.dossiers.fichiers.store', ['type' => 'frais-soutenance', 'dossier' => $dossier->id]), [
            'fichier' => UploadedFile::fake()->create('deux.xlsx', 50),
        ])->assertRedirect();

        $numeros = RecetteDossierFichier::query()->where('recette_dossier_id', $dossier->id)->orderBy('numero')->pluck('numero')->all();
        $this->assertSame([1, 2], $numeros);
    }

    public function test_retirer_un_fichier_supprime_la_ligne_et_met_le_document_a_la_corbeille(): void
    {
        $document = Document::factory()->create();
        $dossier = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_RETRAIT_DIPLOME]);
        $fichier = RecetteDossierFichier::factory()->create(['recette_dossier_id' => $dossier->id, 'document_id' => $document->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.dossiers.fichiers.destroy', ['type' => 'retrait-diplome', 'dossier' => $dossier->id, 'fichier' => $fichier->id]))
            ->assertRedirect();

        $this->assertDatabaseMissing('recette_dossier_fichiers', ['id' => $fichier->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    /** Un fichier d'un autre dossier ne peut pas être retiré (lien trafiqué). */
    public function test_un_fichier_dun_autre_dossier_ne_peut_pas_etre_retire(): void
    {
        $admin = User::factory()->admin()->create();
        $dossierA = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_RETRAIT_DIPLOME]);
        $dossierB = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_RETRAIT_DIPLOME]);
        $fichierDeB = RecetteDossierFichier::factory()->create(['recette_dossier_id' => $dossierB->id]);

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.dossiers.fichiers.destroy', ['type' => 'retrait-diplome', 'dossier' => $dossierA->id, 'fichier' => $fichierDeB->id]))
            ->assertNotFound();

        $this->assertDatabaseHas('recette_dossier_fichiers', ['id' => $fichierDeB->id]);
    }

    public function test_un_fichier_verrouille_ne_peut_pas_etre_retire(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create(['verrouille_le' => now()]);
        $dossier = RecetteDossier::factory()->create(['type' => RecetteDossier::TYPE_RETRAIT_DIPLOME]);
        $fichier = RecetteDossierFichier::factory()->create(['recette_dossier_id' => $dossier->id, 'document_id' => $document->id]);

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.dossiers.fichiers.destroy', ['type' => 'retrait-diplome', 'dossier' => $dossier->id, 'fichier' => $fichier->id]))
            ->assertRedirect()
            ->assertSessionHasErrors('verrouillage');

        $this->assertDatabaseHas('recette_dossier_fichiers', ['id' => $fichier->id]);
    }
}
