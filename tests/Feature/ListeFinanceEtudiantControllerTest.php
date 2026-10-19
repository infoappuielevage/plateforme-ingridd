<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\ListeFinanceEtudiant;
use App\Models\ListeFinanceEtudiantFichier;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\ListeFinanceEtudiantController — "Liste des
 * étudiants (finances)" (voir son docblock). STRUCTURE ET CONTRÔLEUR calqués
 * sur App\Http\Controllers\RecetteDossierController (liste en nombre libre
 * de fichiers par année académique), mais sans segment `{type}` — un seul
 * volet ici, et SANS relation avec le vrai dossier étudiant
 * (App\Models\Etudiant).
 */
class ListeFinanceEtudiantControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.listes-finances-etudiants.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_listes_finances',
            'name' => 'Sans droits',
            'permissions' => ['listes_finances_etudiants' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_listes_finances']);

        $this->actingAs($utilisateur)->get(route('gestion.listes-finances-etudiants.index'))->assertForbidden();
    }

    public function test_la_creation_dune_liste(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.listes-finances-etudiants.store'), ['annee_academique_id' => $annee->id])
            ->assertRedirect();

        $this->assertDatabaseHas('listes_finances_etudiants', [
            'annee_academique_id' => $annee->id,
            'created_by' => $admin->id,
        ]);
    }

    public function test_la_validation_exige_lannee_academique(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.listes-finances-etudiants.store'), [])
            ->assertRedirect()
            ->assertSessionHasErrors('annee_academique_id');

        $this->assertSame(0, ListeFinanceEtudiant::query()->count());
    }

    /** Une seule liste par année académique. */
    public function test_une_annee_academique_ne_peut_avoir_quune_seule_liste(): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();
        ListeFinanceEtudiant::factory()->create(['annee_academique_id' => $annee->id]);

        $this->actingAs($admin)
            ->post(route('gestion.listes-finances-etudiants.store'), ['annee_academique_id' => $annee->id])
            ->assertRedirect()
            ->assertSessionHasErrors('annee_academique_id');

        $this->assertSame(1, ListeFinanceEtudiant::query()->where('annee_academique_id', $annee->id)->count());
    }

    public function test_mise_a_la_corbeille_et_restauration(): void
    {
        $admin = User::factory()->admin()->create();
        $liste = ListeFinanceEtudiant::factory()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.listes-finances-etudiants.destroy', $liste))
            ->assertRedirect();

        $this->assertNotNull($liste->fresh()->deleted_at);

        $this->actingAs($admin)
            ->post(route('gestion.listes-finances-etudiants.restore', $liste->id))
            ->assertRedirect();

        $this->assertNull($liste->fresh()->deleted_at);
    }

    /** Mise à la corbeille d'une liste met aussi tous ses documents attachés à la corbeille. */
    public function test_mise_a_la_corbeille_met_aussi_les_documents_a_la_corbeille(): void
    {
        $document = Document::factory()->create();
        $liste = ListeFinanceEtudiant::factory()->create();
        ListeFinanceEtudiantFichier::factory()->create([
            'liste_finance_etudiant_id' => $liste->id,
            'document_id' => $document->id,
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.listes-finances-etudiants.destroy', $liste))
            ->assertRedirect();

        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    public function test_suppression_definitive_met_les_documents_encore_attaches_a_la_corbeille(): void
    {
        $document = Document::factory()->create();
        $liste = ListeFinanceEtudiant::factory()->create();
        ListeFinanceEtudiantFichier::factory()->create([
            'liste_finance_etudiant_id' => $liste->id,
            'document_id' => $document->id,
        ]);
        $liste->delete();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.listes-finances-etudiants.force-destroy', $liste->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('listes_finances_etudiants', ['id' => $liste->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    public function test_vider_la_corbeille_supprime_tout_definitivement(): void
    {
        $admin = User::factory()->admin()->create();
        $liste = ListeFinanceEtudiant::factory()->create();
        $liste->delete();
        $autreActive = ListeFinanceEtudiant::factory()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.listes-finances-etudiants.corbeille.vider'))
            ->assertRedirect();

        $this->assertDatabaseMissing('listes_finances_etudiants', ['id' => $liste->id]);
        $this->assertDatabaseHas('listes_finances_etudiants', ['id' => $autreActive->id]);
    }

    public function test_ajouter_un_fichier_cree_une_nouvelle_ligne_remplie(): void
    {
        Storage::fake('documents');

        $admin = User::factory()->admin()->create();
        $type = TypeDocument::factory()->create(['code' => 'LISTE_ETUDIANTS_FINANCES']);
        $liste = ListeFinanceEtudiant::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.listes-finances-etudiants.fichiers.store', $liste), [
                'libelle' => 'Liste générale',
                'fichier' => UploadedFile::fake()->create('liste.xlsx', 100),
            ])
            ->assertRedirect();

        $fichier = ListeFinanceEtudiantFichier::query()->where('liste_finance_etudiant_id', $liste->id)->firstOrFail();
        $this->assertSame(1, $fichier->numero);
        $this->assertSame('Liste générale', $fichier->libelle);

        $document = Document::query()->findOrFail($fichier->document_id);
        $this->assertSame($type->id, $document->type_document_id);
    }

    public function test_ajouter_plusieurs_fichiers_incremente_le_numero(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'LISTE_ETUDIANTS_FINANCES']);

        $admin = User::factory()->admin()->create();
        $liste = ListeFinanceEtudiant::factory()->create();

        $this->actingAs($admin)->post(route('gestion.listes-finances-etudiants.fichiers.store', $liste), [
            'fichier' => UploadedFile::fake()->create('un.xlsx', 50),
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('gestion.listes-finances-etudiants.fichiers.store', $liste), [
            'fichier' => UploadedFile::fake()->create('deux.xlsx', 50),
        ])->assertRedirect();

        $numeros = ListeFinanceEtudiantFichier::query()->where('liste_finance_etudiant_id', $liste->id)->orderBy('numero')->pluck('numero')->all();
        $this->assertSame([1, 2], $numeros);
    }

    /** Retirer un fichier le retire ENTIÈREMENT (ligne + document mis à la corbeille). */
    public function test_retirer_un_fichier_supprime_la_ligne_et_met_le_document_a_la_corbeille(): void
    {
        $document = Document::factory()->create();
        $liste = ListeFinanceEtudiant::factory()->create();
        $fichier = ListeFinanceEtudiantFichier::factory()->create([
            'liste_finance_etudiant_id' => $liste->id,
            'document_id' => $document->id,
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.listes-finances-etudiants.fichiers.destroy', ['listeFinanceEtudiant' => $liste->id, 'fichier' => $fichier->id]))
            ->assertRedirect();

        $this->assertDatabaseMissing('liste_finance_etudiant_fichiers', ['id' => $fichier->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    /** Un fichier d'une autre liste ne peut pas être retiré (lien trafiqué). */
    public function test_un_fichier_dune_autre_liste_ne_peut_pas_etre_retire(): void
    {
        $admin = User::factory()->admin()->create();
        $listeA = ListeFinanceEtudiant::factory()->create();
        $listeB = ListeFinanceEtudiant::factory()->create();
        $fichierDeB = ListeFinanceEtudiantFichier::factory()->create(['liste_finance_etudiant_id' => $listeB->id]);

        $this->actingAs($admin)
            ->delete(route('gestion.listes-finances-etudiants.fichiers.destroy', ['listeFinanceEtudiant' => $listeA->id, 'fichier' => $fichierDeB->id]))
            ->assertNotFound();

        $this->assertDatabaseHas('liste_finance_etudiant_fichiers', ['id' => $fichierDeB->id]);
    }

    /** Un fichier verrouillé ne peut pas être retiré. */
    public function test_un_fichier_verrouille_ne_peut_pas_etre_retire(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create(['verrouille_le' => now()]);
        $liste = ListeFinanceEtudiant::factory()->create();
        $fichier = ListeFinanceEtudiantFichier::factory()->create([
            'liste_finance_etudiant_id' => $liste->id,
            'document_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('gestion.listes-finances-etudiants.fichiers.destroy', ['listeFinanceEtudiant' => $liste->id, 'fichier' => $fichier->id]))
            ->assertRedirect()
            ->assertSessionHasErrors('verrouillage');

        $this->assertDatabaseHas('liste_finance_etudiant_fichiers', ['id' => $fichier->id]);
    }
}
