<?php

namespace Tests\Feature;

use App\Http\Controllers\StatistiqueIngriddController;
use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\Role;
use App\Models\StatistiqueIngridd;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\StatistiqueIngriddController — "Document INGRIDD",
 * premier volet (voir son docblock). Une case par année académique, créée
 * automatiquement (voir App\Models\AnneeAcademique::booted()) : ces tests
 * vérifient surtout le dépôt/remplacement/retrait du fichier, la case
 * elle-même n'étant jamais créée/supprimée depuis ce contrôleur.
 */
class StatistiqueIngriddControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.statistiques-ingridd.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_statistiques_ingridd',
            'name' => 'Sans droits',
            'permissions' => ['statistiques_ingridd' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_statistiques_ingridd']);

        $this->actingAs($utilisateur)->get(route('gestion.statistiques-ingridd.index'))->assertForbidden();
    }

    /** Créer une année académique crée automatiquement sa case de statistiques. */
    public function test_une_nouvelle_annee_academique_recoit_automatiquement_sa_case(): void
    {
        $annee = AnneeAcademique::factory()->create();

        $this->assertDatabaseHas('statistiques_ingridd', ['annee_academique_id' => $annee->id, 'document_id' => null]);
    }

    /** Filet de sécurité : une année déjà existante sans case reçoit la sienne à la visite de l'écran. */
    public function test_lindex_cree_les_cases_manquantes_en_filet_de_securite(): void
    {
        $annee = AnneeAcademique::factory()->create();
        StatistiqueIngridd::query()->where('annee_academique_id', $annee->id)->delete();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.statistiques-ingridd.index'))->assertOk();

        $this->assertDatabaseHas('statistiques_ingridd', ['annee_academique_id' => $annee->id]);
    }

    public function test_deposer_un_fichier(): void
    {
        Storage::fake('documents');
        $type = TypeDocument::factory()->create(['code' => 'STATISTIQUE_INGRIDD']);
        $annee = AnneeAcademique::factory()->create();
        $statistique = StatistiqueIngridd::query()->where('annee_academique_id', $annee->id)->firstOrFail();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.statistiques-ingridd.fichier.store', $statistique->id), [
                'fichier' => UploadedFile::fake()->create('stats.xlsx', 100),
            ])
            ->assertRedirect();

        $statistique->refresh();
        $this->assertNotNull($statistique->document_id);
        $this->assertSame($type->id, $statistique->document->type_document_id);
        $this->assertSame($annee->id, $statistique->document->annee_academique_id);
        $this->assertSame($admin->id, $statistique->created_by);
    }

    public function test_remplacer_un_fichier_met_lancien_a_la_corbeille(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'STATISTIQUE_INGRIDD']);
        $annee = AnneeAcademique::factory()->create();
        $statistique = StatistiqueIngridd::query()->where('annee_academique_id', $annee->id)->firstOrFail();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('gestion.statistiques-ingridd.fichier.store', $statistique->id), [
            'fichier' => UploadedFile::fake()->create('v1.xlsx', 50),
        ])->assertRedirect();
        $ancienDocumentId = $statistique->fresh()->document_id;

        $this->actingAs($admin)->post(route('gestion.statistiques-ingridd.fichier.store', $statistique->id), [
            'fichier' => UploadedFile::fake()->create('v2.xlsx', 50),
        ])->assertRedirect();

        $statistique->refresh();
        $this->assertNotEquals($ancienDocumentId, $statistique->document_id);
        $this->assertNotNull(Document::onlyTrashed()->find($ancienDocumentId));
    }

    public function test_retirer_un_fichier_laisse_la_case_disponible(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'STATISTIQUE_INGRIDD']);
        $annee = AnneeAcademique::factory()->create();
        $statistique = StatistiqueIngridd::query()->where('annee_academique_id', $annee->id)->firstOrFail();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('gestion.statistiques-ingridd.fichier.store', $statistique->id), [
            'fichier' => UploadedFile::fake()->create('v1.xlsx', 50),
        ])->assertRedirect();
        $documentId = $statistique->fresh()->document_id;

        $this->actingAs($admin)
            ->delete(route('gestion.statistiques-ingridd.fichier.destroy', $statistique->id))
            ->assertRedirect();

        $this->assertNull($statistique->fresh()->document_id);
        $this->assertNotNull(Document::onlyTrashed()->find($documentId));
        $this->assertDatabaseHas('statistiques_ingridd', ['id' => $statistique->id]);
    }

    public function test_un_fichier_verrouille_ne_peut_pas_etre_retire(): void
    {
        $document = Document::factory()->create(['verrouille_le' => now()]);
        $annee = AnneeAcademique::factory()->create();
        $statistique = StatistiqueIngridd::query()->where('annee_academique_id', $annee->id)->firstOrFail();
        $statistique->update(['document_id' => $document->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.statistiques-ingridd.fichier.destroy', $statistique->id))
            ->assertRedirect()
            ->assertSessionHasErrors('verrouillage');

        $this->assertNotNull($statistique->fresh()->document_id);
    }

    /**
     * Repli par défaut au-delà de NOMBRE_ANNEES_VISIBLES — demande explicite
     * du client ("si les années académiques s'accumulent ça sera difficile
     * de se repérer"), voir le docblock de la constante et de
     * resources/views/gestion/partials/_lignes-repliees-pied.blade.php.
     */
    public function test_les_annees_au_dela_du_seuil_sont_repliees_par_defaut(): void
    {
        $admin = User::factory()->admin()->create();
        AnneeAcademique::factory()->count(StatistiqueIngriddController::NOMBRE_ANNEES_VISIBLES + 2)->create();

        $this->actingAs($admin)
            ->get(route('gestion.statistiques-ingridd.index'))
            ->assertOk()
            ->assertSee('data-lignes-repliees', false)
            ->assertSee('Voir les 2 année(s) précédente(s)');
    }

    /**
     * Sous le seuil, aucune année n'est repliée : pas de second tbody.
     *
     * Une seule assertion (pas de `data-lignes-repliees`) : la classe
     * `.lignes-repliees-basculer` ne peut pas servir de second signal, le
     * script délégué PARTAGÉ qui l'utilise (voir resources/views/layouts/
     * gestion.blade.php) est présent dans le JS de CHAQUE page utilisant ce
     * layout, bouton affiché ou non — chercher cette chaîne échouerait donc
     * toujours, même quand le pied est bien absent.
     */
    public function test_le_pied_voir_plus_est_absent_sous_le_seuil(): void
    {
        $admin = User::factory()->admin()->create();
        AnneeAcademique::factory()->count(3)->create();

        $this->actingAs($admin)
            ->get(route('gestion.statistiques-ingridd.index'))
            ->assertOk()
            ->assertDontSee('data-lignes-repliees', false);
    }
}
