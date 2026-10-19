<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\RecetteScolarite;
use App\Models\RecetteScolariteFichier;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\RecetteScolariteController — Gestion des Recettes >
 * Scolarité (voir son docblock). MÊME PRINCIPE général que
 * tests/Feature/ReunionControllerTest.php pour la structure (cases fixes +
 * liste libre), avec les deux particularités propres à cet écran testées en
 * plus : trois cases fixes UNIQUES pré-créées à la création (Orange/Moov/
 * Telecel Money, jamais de case en double) et deux listes EN NOMBRE LIBRE
 * distinguées par rôle (bordereau/autre) sur la MÊME table de fichiers.
 */
class RecetteScolariteControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.recettes.scolarite.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_recettes_scolarite',
            'name' => 'Sans droits',
            'permissions' => ['recettes' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_recettes_scolarite']);

        $this->actingAs($utilisateur)->get(route('gestion.recettes.scolarite.index'))->assertForbidden();
    }

    /** La création précrée les trois cases fixes, vides — voir RecetteScolariteController::creerCasesFixes(). */
    public function test_la_creation_precree_les_trois_cases_fixes(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.recettes.scolarite.store'), ['annee_academique_id' => $annee->id])
            ->assertRedirect();

        $recetteScolarite = RecetteScolarite::query()->firstOrFail();

        foreach (RecetteScolariteFichier::ROLES_FIXES as $role) {
            $this->assertDatabaseHas('recette_scolarite_fichiers', [
                'recette_scolarite_id' => $recetteScolarite->id,
                'role' => $role,
                'document_id' => null,
            ]);
        }
        $this->assertSame(3, RecetteScolariteFichier::query()->where('recette_scolarite_id', $recetteScolarite->id)->count());
    }

    public function test_la_validation_exige_lannee_academique(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.recettes.scolarite.store'), [])
            ->assertRedirect()
            ->assertSessionHasErrors('annee_academique_id');

        $this->assertSame(0, RecetteScolarite::query()->count());
    }

    /** Un seul dossier Scolarité par année académique. */
    public function test_une_seule_recette_scolarite_par_annee_academique(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        RecetteScolarite::factory()->create(['annee_academique_id' => $annee->id]);

        $this->actingAs($admin)
            ->post(route('gestion.recettes.scolarite.store'), ['annee_academique_id' => $annee->id])
            ->assertRedirect()
            ->assertSessionHasErrors('annee_academique_id');

        $this->assertSame(1, RecetteScolarite::query()->where('annee_academique_id', $annee->id)->count());
    }

    public function test_mise_a_la_corbeille_et_restauration(): void
    {
        $admin = User::factory()->admin()->create();
        $recetteScolarite = RecetteScolarite::factory()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.scolarite.destroy', $recetteScolarite))
            ->assertRedirect();

        $this->assertNotNull($recetteScolarite->fresh()->deleted_at);

        $this->actingAs($admin)
            ->post(route('gestion.recettes.scolarite.restore', $recetteScolarite->id))
            ->assertRedirect();

        $this->assertNull($recetteScolarite->fresh()->deleted_at);
    }

    public function test_mise_a_la_corbeille_met_aussi_les_documents_deposes_a_la_corbeille(): void
    {
        $document = Document::factory()->create();
        $recetteScolarite = RecetteScolarite::factory()->create();
        RecetteScolariteFichier::factory()->create([
            'recette_scolarite_id' => $recetteScolarite->id,
            'role' => RecetteScolariteFichier::ROLE_ORANGE_MONEY,
            'document_id' => $document->id,
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.scolarite.destroy', $recetteScolarite))
            ->assertRedirect();

        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    public function test_suppression_definitive_met_les_documents_encore_attaches_a_la_corbeille(): void
    {
        $document = Document::factory()->create();
        $recetteScolarite = RecetteScolarite::factory()->create();
        RecetteScolariteFichier::factory()->create([
            'recette_scolarite_id' => $recetteScolarite->id,
            'role' => RecetteScolariteFichier::ROLE_MOOV_MONEY,
            'document_id' => $document->id,
        ]);
        $recetteScolarite->delete();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.scolarite.force-destroy', $recetteScolarite->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('recette_scolarites', ['id' => $recetteScolarite->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    public function test_vider_la_corbeille_supprime_tout_definitivement(): void
    {
        $admin = User::factory()->admin()->create();
        $recetteScolarite = RecetteScolarite::factory()->create();
        $recetteScolarite->delete();
        $autreActive = RecetteScolarite::factory()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.scolarite.corbeille.vider'))
            ->assertRedirect();

        $this->assertDatabaseMissing('recette_scolarites', ['id' => $recetteScolarite->id]);
        $this->assertDatabaseHas('recette_scolarites', ['id' => $autreActive->id]);
    }

    public function test_deposer_une_case_fixe_cree_un_document_et_remplit_la_case(): void
    {
        Storage::fake('documents');

        $admin = User::factory()->admin()->create();
        $type = TypeDocument::factory()->create(['code' => 'RECETTE']);
        $recetteScolarite = RecetteScolarite::factory()->create();
        RecetteScolariteFichier::factory()->create([
            'recette_scolarite_id' => $recetteScolarite->id,
            'role' => RecetteScolariteFichier::ROLE_ORANGE_MONEY,
        ]);

        $this->actingAs($admin)
            ->post(route('gestion.recettes.scolarite.case.store', ['recetteScolarite' => $recetteScolarite->id, 'role' => 'orange_money']), [
                'fichier' => UploadedFile::fake()->create('orange.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $fichier = RecetteScolariteFichier::query()
            ->where('recette_scolarite_id', $recetteScolarite->id)
            ->where('role', RecetteScolariteFichier::ROLE_ORANGE_MONEY)
            ->firstOrFail();

        $this->assertNotNull($fichier->document_id);
        $this->assertSame($type->id, Document::query()->findOrFail($fichier->document_id)->type_document_id);
        // La case existante est remplie, aucune ligne en double n'est créée.
        $this->assertSame(1, RecetteScolariteFichier::query()->where('recette_scolarite_id', $recetteScolarite->id)->where('role', RecetteScolariteFichier::ROLE_ORANGE_MONEY)->count());
    }

    public function test_un_role_de_case_fixe_invalide_renvoie_une_404(): void
    {
        $admin = User::factory()->admin()->create();
        $recetteScolarite = RecetteScolarite::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.recettes.scolarite.case.store', ['recetteScolarite' => $recetteScolarite->id, 'role' => 'bordereau']), [
                'fichier' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
            ])
            ->assertNotFound();
    }

    public function test_remplacer_une_case_fixe_met_lancien_document_a_la_corbeille(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'RECETTE']);

        $admin = User::factory()->admin()->create();
        $ancienDocument = Document::factory()->create();
        $recetteScolarite = RecetteScolarite::factory()->create();
        RecetteScolariteFichier::factory()->create([
            'recette_scolarite_id' => $recetteScolarite->id,
            'role' => RecetteScolariteFichier::ROLE_TELECEL_MONEY,
            'document_id' => $ancienDocument->id,
        ]);

        $this->actingAs($admin)
            ->post(route('gestion.recettes.scolarite.case.store', ['recetteScolarite' => $recetteScolarite->id, 'role' => 'telecel_money']), [
                'fichier' => UploadedFile::fake()->create('nouveau.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->assertNotNull(Document::onlyTrashed()->find($ancienDocument->id));
    }

    /** Retirer une case fixe la vide, sans supprimer la ligne (elle reste disponible pour un nouveau dépôt). */
    public function test_retirer_une_case_fixe_la_vide_sans_la_supprimer(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create();
        $recetteScolarite = RecetteScolarite::factory()->create();
        $fichier = RecetteScolariteFichier::factory()->create([
            'recette_scolarite_id' => $recetteScolarite->id,
            'role' => RecetteScolariteFichier::ROLE_MOOV_MONEY,
            'document_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.scolarite.case.destroy', ['recetteScolarite' => $recetteScolarite->id, 'role' => 'moov_money']))
            ->assertRedirect();

        $fichier->refresh();
        $this->assertNull($fichier->document_id);
        $this->assertDatabaseHas('recette_scolarite_fichiers', ['id' => $fichier->id]);
    }

    public function test_une_case_fixe_verrouillee_ne_peut_pas_etre_remplacee_ni_retiree(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'RECETTE']);

        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create(['verrouille_le' => now()]);
        $recetteScolarite = RecetteScolarite::factory()->create();
        $fichier = RecetteScolariteFichier::factory()->create([
            'recette_scolarite_id' => $recetteScolarite->id,
            'role' => RecetteScolariteFichier::ROLE_ORANGE_MONEY,
            'document_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->post(route('gestion.recettes.scolarite.case.store', ['recetteScolarite' => $recetteScolarite->id, 'role' => 'orange_money']), [
                'fichier' => UploadedFile::fake()->create('remplacement.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('verrouillage');

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.scolarite.case.destroy', ['recetteScolarite' => $recetteScolarite->id, 'role' => 'orange_money']))
            ->assertRedirect()
            ->assertSessionHasErrors('verrouillage');

        $this->assertSame($document->id, $fichier->fresh()->document_id);
    }

    public function test_ajouter_un_bordereau_cree_une_nouvelle_ligne_numerotee(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'RECETTE']);

        $admin = User::factory()->admin()->create();
        $recetteScolarite = RecetteScolarite::factory()->create();

        $this->actingAs($admin)->post(route('gestion.recettes.scolarite.liste.store', ['recetteScolarite' => $recetteScolarite->id, 'role' => 'bordereau']), [
            'fichier' => UploadedFile::fake()->create('bordereau1.pdf', 50, 'application/pdf'),
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('gestion.recettes.scolarite.liste.store', ['recetteScolarite' => $recetteScolarite->id, 'role' => 'bordereau']), [
            'fichier' => UploadedFile::fake()->create('bordereau2.pdf', 50, 'application/pdf'),
        ])->assertRedirect();

        $numeros = RecetteScolariteFichier::query()
            ->where('recette_scolarite_id', $recetteScolarite->id)
            ->where('role', RecetteScolariteFichier::ROLE_BORDEREAU)
            ->orderBy('numero')->pluck('numero')->all();

        $this->assertSame([1, 2], $numeros);
    }

    public function test_ajouter_un_document_autre_conserve_le_libelle_saisi(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'RECETTE']);

        $admin = User::factory()->admin()->create();
        $recetteScolarite = RecetteScolarite::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.recettes.scolarite.liste.store', ['recetteScolarite' => $recetteScolarite->id, 'role' => 'autre']), [
                'libelle' => 'Reçu complémentaire',
                'fichier' => UploadedFile::fake()->create('recu.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('recette_scolarite_fichiers', [
            'recette_scolarite_id' => $recetteScolarite->id,
            'role' => RecetteScolariteFichier::ROLE_AUTRE,
            'libelle' => 'Reçu complémentaire',
        ]);
    }

    /** Un rôle de liste libre invalide (une case fixe, par exemple) est refusé pour cette action. */
    public function test_un_role_de_liste_libre_invalide_renvoie_une_404(): void
    {
        $admin = User::factory()->admin()->create();
        $recetteScolarite = RecetteScolarite::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.recettes.scolarite.liste.store', ['recetteScolarite' => $recetteScolarite->id, 'role' => 'orange_money']), [
                'fichier' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
            ])
            ->assertNotFound();
    }

    public function test_retirer_un_document_de_liste_supprime_la_ligne_et_met_le_document_a_la_corbeille(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create();
        $recetteScolarite = RecetteScolarite::factory()->create();
        $fichier = RecetteScolariteFichier::factory()->create([
            'recette_scolarite_id' => $recetteScolarite->id,
            'role' => RecetteScolariteFichier::ROLE_BORDEREAU,
            'numero' => 1,
            'document_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.scolarite.liste.destroy', ['recetteScolarite' => $recetteScolarite->id, 'role' => 'bordereau', 'fichier' => $fichier->id]))
            ->assertRedirect();

        $this->assertDatabaseMissing('recette_scolarite_fichiers', ['id' => $fichier->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    /** Un fichier d'un autre dossier Scolarité ne peut pas être retiré (lien trafiqué). */
    public function test_un_fichier_dun_autre_dossier_ne_peut_pas_etre_retire(): void
    {
        $admin = User::factory()->admin()->create();
        $dossierA = RecetteScolarite::factory()->create();
        $dossierB = RecetteScolarite::factory()->create();
        $fichierDeB = RecetteScolariteFichier::factory()->create([
            'recette_scolarite_id' => $dossierB->id,
            'role' => RecetteScolariteFichier::ROLE_AUTRE,
            'numero' => 1,
        ]);

        $this->actingAs($admin)
            ->delete(route('gestion.recettes.scolarite.liste.destroy', ['recetteScolarite' => $dossierA->id, 'role' => 'autre', 'fichier' => $fichierDeB->id]))
            ->assertNotFound();

        $this->assertDatabaseHas('recette_scolarite_fichiers', ['id' => $fichierDeB->id]);
    }
}
