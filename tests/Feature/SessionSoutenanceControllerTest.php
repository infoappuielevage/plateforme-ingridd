<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Filiere;
use App\Models\PvSoutenance;
use App\Models\Role;
use App\Models\SessionSoutenance;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * App\Http\Controllers\SessionSoutenanceController — "Sessions de
 * soutenance", nouveau menu demandé explicitement par le client, distinct de
 * App\Http\Controllers\PvSoutenanceController (un enregistrement par
 * étudiant). Voir le docblock de la migration
 * 2026_10_31_000006_create_sessions_soutenance_table.php pour le contexte
 * complet.
 */
class SessionSoutenanceControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.sessions-soutenance.index'))->assertOk();
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_sessions_soutenance',
            'name' => 'Sans droits',
            'permissions' => ['sessions_soutenance' => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_sessions_soutenance']);

        $this->actingAs($utilisateur)->get(route('gestion.sessions-soutenance.index'))->assertForbidden();
    }

    public function test_la_creation_dune_session(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.sessions-soutenance.store'), [
                'type' => SessionSoutenance::TYPE_NORMALE,
                'date_debut' => '2026-08-10',
                'date_fin' => '2026-08-15',
            ])
            ->assertRedirect();

        $session = SessionSoutenance::query()->firstOrFail();
        $this->assertSame(SessionSoutenance::TYPE_NORMALE, $session->type);
        $this->assertSame('2026-08-10', $session->date_debut->format('Y-m-d'));
        $this->assertSame('2026-08-15', $session->date_fin->format('Y-m-d'));
        $this->assertSame($admin->id, $session->created_by);
    }

    /** La période doit être cohérente : la fin ne peut pas précéder le début. */
    public function test_la_date_de_fin_ne_peut_pas_preceder_la_date_de_debut(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.sessions-soutenance.store'), [
                'type' => SessionSoutenance::TYPE_NORMALE,
                'date_debut' => '2026-08-15',
                'date_fin' => '2026-08-10',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('date_fin');

        $this->assertSame(0, SessionSoutenance::query()->count());
    }

    public function test_la_modification_dune_session(): void
    {
        $admin = User::factory()->admin()->create();
        $session = SessionSoutenance::factory()->create(['type' => SessionSoutenance::TYPE_NORMALE]);

        $this->actingAs($admin)
            ->put(route('gestion.sessions-soutenance.update', $session->id), [
                'type' => SessionSoutenance::TYPE_SPECIALE,
                'date_debut' => '2026-09-01',
                'date_fin' => '2026-09-05',
            ])
            ->assertRedirect();

        $session->refresh();
        $this->assertSame(SessionSoutenance::TYPE_SPECIALE, $session->type);
        $this->assertSame('2026-09-01', $session->date_debut->format('Y-m-d'));
    }

    public function test_deposer_le_programme_de_soutenance(): void
    {
        Storage::fake('documents');
        $type = TypeDocument::factory()->create(['code' => 'PROGRAMME_SOUTENANCE']);
        $session = SessionSoutenance::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.sessions-soutenance.programme.store', $session->id), [
                'fichier' => UploadedFile::fake()->create('programme.pdf', 100),
            ])
            ->assertRedirect();

        $session->refresh();
        $this->assertNotNull($session->programme_document_id);
        $this->assertSame($type->id, $session->programme->type_document_id);
    }

    public function test_deposer_la_liste_des_attestations(): void
    {
        Storage::fake('documents');
        $type = TypeDocument::factory()->create(['code' => 'LISTE_ATTESTATIONS_SOUTENANCE']);
        $session = SessionSoutenance::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.sessions-soutenance.liste-attestations.store', $session->id), [
                'fichier' => UploadedFile::fake()->create('liste.pdf', 100),
            ])
            ->assertRedirect();

        $session->refresh();
        $this->assertNotNull($session->liste_attestations_document_id);
        $this->assertSame($type->id, $session->listeAttestations->type_document_id);
    }

    public function test_retirer_le_programme_de_soutenance(): void
    {
        $document = Document::factory()->create();
        $session = SessionSoutenance::factory()->create(['programme_document_id' => $document->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.sessions-soutenance.programme.destroy', $session->id))
            ->assertRedirect();

        $this->assertNull($session->fresh()->programme_document_id);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));
    }

    public function test_mise_a_la_corbeille_puis_restauration_avec_les_deux_fichiers(): void
    {
        $programme = Document::factory()->create();
        $listeAttestations = Document::factory()->create();
        $session = SessionSoutenance::factory()->create([
            'programme_document_id' => $programme->id,
            'liste_attestations_document_id' => $listeAttestations->id,
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete(route('gestion.sessions-soutenance.destroy', $session->id))->assertRedirect();
        $this->assertNotNull($session->fresh()->deleted_at);
        $this->assertNotNull(Document::onlyTrashed()->find($programme->id));
        $this->assertNotNull(Document::onlyTrashed()->find($listeAttestations->id));

        $this->actingAs($admin)->post(route('gestion.sessions-soutenance.restore', $session->id))->assertRedirect();
        $this->assertNull($session->fresh()->deleted_at);
        $this->assertNull(Document::query()->find($programme->id)->deleted_at);
        $this->assertNull(Document::query()->find($listeAttestations->id)->deleted_at);
    }

    public function test_suppression_definitive_met_les_deux_fichiers_a_la_corbeille(): void
    {
        $programme = Document::factory()->create();
        $session = SessionSoutenance::factory()->create(['programme_document_id' => $programme->id]);
        $session->delete();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete(route('gestion.sessions-soutenance.force-destroy', $session->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('sessions_soutenance', ['id' => $session->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($programme->id));
    }

    /**
     * La fiche de détail affiche un SECOND tableau filtrable des PV de
     * soutenance rattachés à cette session, ainsi que leur nombre total —
     * demande explicite du client ("pour que a travers la gestion de PV de
     * soutenance general on puissent faire un filtre dans un second tableau
     * pour acceder au PV de soutenance d'un etudiant ou savoir combien
     * d'etudiant fonat partie de cette sesion de soutenance").
     */
    public function test_la_fiche_affiche_les_pv_de_soutenance_rattaches_et_leur_nombre(): void
    {
        $admin = User::factory()->admin()->create();
        $session = SessionSoutenance::factory()->create();
        $pvRattache = PvSoutenance::factory()->create(['session_soutenance_id' => $session->id, 'numero_pv' => 'PV-RATTACHE']);
        PvSoutenance::factory()->create(['numero_pv' => 'PV-AUTRE-SESSION']);

        $reponse = $this->actingAs($admin)->get(route('gestion.sessions-soutenance.show', $session->id));
        $reponse->assertOk();
        $reponse->assertSee('PV-RATTACHE');
        $reponse->assertDontSee('PV-AUTRE-SESSION');
        $reponse->assertSee('1 étudiant');
    }

    /** Le second tableau de la fiche peut lui aussi être filtré (niveau, filière, recherche). */
    public function test_le_second_tableau_de_la_fiche_peut_etre_filtre_par_niveau(): void
    {
        $admin = User::factory()->admin()->create();
        $session = SessionSoutenance::factory()->create();
        PvSoutenance::factory()->create(['session_soutenance_id' => $session->id, 'niveau' => PvSoutenance::NIVEAU_LICENCE, 'numero_pv' => 'PV-LICENCE']);
        PvSoutenance::factory()->create(['session_soutenance_id' => $session->id, 'niveau' => PvSoutenance::NIVEAU_MASTER, 'numero_pv' => 'PV-MASTER']);

        $reponse = $this->actingAs($admin)->get(route('gestion.sessions-soutenance.show', [$session->id, 'niveau' => PvSoutenance::NIVEAU_LICENCE]));
        $reponse->assertOk();
        $reponse->assertSee('PV-LICENCE');
        $reponse->assertDontSee('PV-MASTER');
    }

    /** La liste des sessions peut être filtrée par type. */
    public function test_la_liste_peut_etre_filtree_par_type(): void
    {
        $admin = User::factory()->admin()->create();
        SessionSoutenance::factory()->create(['type' => SessionSoutenance::TYPE_NORMALE, 'date_debut' => '2026-08-10', 'date_fin' => '2026-08-15']);
        SessionSoutenance::factory()->create(['type' => SessionSoutenance::TYPE_SPECIALE, 'date_debut' => '2026-09-10', 'date_fin' => '2026-09-15']);

        $reponse = $this->actingAs($admin)->get(route('gestion.sessions-soutenance.index', ['type' => SessionSoutenance::TYPE_SPECIALE]));
        $reponse->assertOk();
        $reponse->assertSee('Spéciale');
        $reponse->assertDontSee('10/08/2026');
    }

    public function test_vider_la_corbeille(): void
    {
        $admin = User::factory()->admin()->create();
        $sessionA = SessionSoutenance::factory()->create();
        $sessionB = SessionSoutenance::factory()->create();
        $sessionA->delete();
        $sessionB->delete();

        $this->actingAs($admin)
            ->delete(route('gestion.sessions-soutenance.corbeille.vider'))
            ->assertRedirect();

        $this->assertDatabaseMissing('sessions_soutenance', ['id' => $sessionA->id]);
        $this->assertDatabaseMissing('sessions_soutenance', ['id' => $sessionB->id]);
    }
}
