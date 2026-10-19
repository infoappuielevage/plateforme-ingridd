<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Conseil;
use App\Models\ConseilFichier;
use App\Models\Document;
use App\Models\Role;
use App\Models\TypeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CaptureExportExcel;
use Tests\TestCase;

/**
 * App\Http\Controllers\ConseilController — Conseil scientifique / Conseil
 * d'établissement, sixième et septième volets de "Document INGRIDD"
 * (demande explicite du client, "on a la gestion du conseil scientifique et
 * la gestion du conseil d'établissement"). MIROIR de
 * tests/Feature/ReunionControllerTest.php ("comme les réunions" — choix
 * explicite du client), avec les mêmes deux différences structurelles déjà
 * assumées par le contrôleur (voir son docblock) : tous les champs restent
 * modifiables après création, et une seule case fixe "rapport" + des pièces
 * jointes en nombre libre.
 *
 * Les deux volets partagent EXACTEMENT le même contrôleur/la même table
 * (colonne `type` discriminante, voir App\Models\Conseil) : la plupart des
 * tests ci-dessous passent donc par un fournisseur de données (comme
 * tests/Feature/ReferentielControllerTest.php pour filières/niveaux/années
 * académiques/grades) plutôt que de dupliquer deux classes de test quasi
 * identiques. Un test dédié couvre en plus le garde-fou spécifique à ce
 * contrôleur : verifierType() (jamais de conseil scientifique ouvrable via
 * l'URL "établissement", malgré la table partagée).
 */
class ConseilControllerTest extends TestCase
{
    use CaptureExportExcel;
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function typesConseil(): array
    {
        return [
            'scientifique' => ['scientifique', Conseil::TYPE_SCIENTIFIQUE, 'conseil_scientifique'],
            'etablissement' => ['etablissement', Conseil::TYPE_ETABLISSEMENT, 'conseil_etablissement'],
        ];
    }

    #[DataProvider('typesConseil')]
    public function test_lexport_respecte_les_filtres_de_la_liste(string $typeConseil, string $type): void
    {
        $admin = User::factory()->admin()->create();
        Conseil::factory()->create(['type' => $type, 'description' => 'Conseil sur le budget']);
        Conseil::factory()->create(['type' => $type, 'description' => 'Conseil pédagogique']);

        $reponse = $this->actingAs($admin)
            ->get(route('gestion.conseils.export', ['typeConseil' => $typeConseil, 'recherche' => 'budget']))
            ->assertOk();

        $lignes = array_values($this->lignesExportees($reponse->baseResponse));

        $this->assertCount(1, $lignes);
        $this->assertSame('Conseil sur le budget', $lignes[0][2]);
    }

    #[DataProvider('typesConseil')]
    public function test_un_admin_accede_a_la_liste(string $typeConseil): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('gestion.conseils.index', ['typeConseil' => $typeConseil]))
            ->assertOk();
    }

    #[DataProvider('typesConseil')]
    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(string $typeConseil, string $type, string $cle): void
    {
        Role::query()->create([
            'slug' => 'sans_droits_'.$cle,
            'name' => 'Sans droits',
            'permissions' => [$cle => ['view' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'sans_droits_'.$cle]);

        $this->actingAs($utilisateur)
            ->get(route('gestion.conseils.index', ['typeConseil' => $typeConseil]))
            ->assertForbidden();
    }

    public function test_un_slug_de_type_inconnu_renvoie_une_erreur_404(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('gestion.conseils.index', ['typeConseil' => 'inexistant']))
            ->assertNotFound();
    }

    /** La case "rapport" est pré-créée vide à la création — voir ConseilController::creerCasesVides(). */
    #[DataProvider('typesConseil')]
    public function test_la_creation_dun_conseil_precree_la_case_rapport_vide(string $typeConseil, string $type): void
    {
        $admin = User::factory()->admin()->create();
        $annee = AnneeAcademique::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.conseils.store', ['typeConseil' => $typeConseil]), [
                'annee_academique_id' => $annee->id,
                'date_conseil' => '2026-10-07',
                'description' => 'Point annuel',
            ])
            ->assertRedirect();

        $conseil = Conseil::query()->duType($type)->firstOrFail();

        $this->assertSame(1, $conseil->fichiers()->count());
        $caseRapport = $conseil->fichiers()->firstOrFail();
        $this->assertSame(ConseilFichier::ROLE_RAPPORT, $caseRapport->role);
        $this->assertNull($caseRapport->document_id);
        $this->assertSame($type, $conseil->type);
    }

    #[DataProvider('typesConseil')]
    public function test_la_validation_exige_les_champs_obligatoires(string $typeConseil, string $type): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.conseils.store', ['typeConseil' => $typeConseil]), [])
            ->assertRedirect()
            ->assertSessionHasErrors(['annee_academique_id', 'date_conseil']);

        $this->assertSame(0, Conseil::query()->duType($type)->count());
    }

    /**
     * Garde-fou propre à ce contrôleur (table `conseils` partagée par les
     * deux volets, voir verifierType()) : un conseil scientifique ouvert via
     * l'URL "établissement" (lien trafiqué) est introuvable, jamais mélangé
     * entre les deux volets.
     */
    public function test_un_conseil_dun_type_ne_peut_pas_etre_ouvert_via_lurl_de_lautre_type(): void
    {
        $admin = User::factory()->admin()->create();
        $conseilScientifique = Conseil::factory()->create(['type' => Conseil::TYPE_SCIENTIFIQUE]);

        $this->actingAs($admin)
            ->get(route('gestion.conseils.show', ['typeConseil' => 'etablissement', 'conseil' => $conseilScientifique->id]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('gestion.conseils.show', ['typeConseil' => 'scientifique', 'conseil' => $conseilScientifique->id]))
            ->assertOk();
    }

    /** Le fichier déposé devient un vrai App\Models\Document, réutilisant le type CONSEIL_SCIENTIFIQUE/CONSEIL_ETABLISSEMENT déjà existant. */
    #[DataProvider('typesConseil')]
    public function test_deposer_le_rapport_cree_un_document_et_remplit_la_case(string $typeConseil, string $type): void
    {
        Storage::fake('documents');

        $codeTypeDocument = $typeConseil === 'scientifique' ? 'CONSEIL_SCIENTIFIQUE' : 'CONSEIL_ETABLISSEMENT';
        $admin = User::factory()->admin()->create();
        $typeDoc = TypeDocument::factory()->create(['code' => $codeTypeDocument]);
        $conseil = Conseil::factory()->create(['type' => $type]);
        $caseRapport = ConseilFichier::factory()->create([
            'conseil_id' => $conseil->id,
            'role' => ConseilFichier::ROLE_RAPPORT,
        ]);

        $this->actingAs($admin)
            ->post(route('gestion.conseils.rapport.store', ['typeConseil' => $typeConseil, 'conseil' => $conseil->id]), [
                'fichier' => UploadedFile::fake()->image('rapport.png'),
            ])
            ->assertRedirect();

        $caseRapport->refresh();
        $this->assertNotNull($caseRapport->document_id);

        $document = Document::query()->findOrFail($caseRapport->document_id);
        $this->assertSame($typeDoc->id, $document->type_document_id);
        $this->assertSame($conseil->annee_academique_id, $document->annee_academique_id);
        $this->assertSame($admin->id, $document->uploaded_by);
    }

    /** Remplacer le rapport met l'ancien document à la corbeille (jamais supprimé tout de suite). */
    public function test_remplacer_le_rapport_met_lancien_document_a_la_corbeille(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'CONSEIL_SCIENTIFIQUE']);

        $admin = User::factory()->admin()->create();
        $conseil = Conseil::factory()->create();
        $caseRapport = ConseilFichier::factory()->create([
            'conseil_id' => $conseil->id,
            'role' => ConseilFichier::ROLE_RAPPORT,
        ]);

        $this->actingAs($admin)
            ->post(route('gestion.conseils.rapport.store', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]), [
                'fichier' => UploadedFile::fake()->image('v1.png'),
            ])
            ->assertRedirect();

        $caseRapport->refresh();
        $ancienDocumentId = $caseRapport->document_id;

        $this->actingAs($admin)
            ->post(route('gestion.conseils.rapport.store', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]), [
                'fichier' => UploadedFile::fake()->image('v2.png'),
            ])
            ->assertRedirect();

        $caseRapport->refresh();
        $this->assertNotSame($ancienDocumentId, $caseRapport->document_id);
        $this->assertNotNull(Document::onlyTrashed()->find($ancienDocumentId));
    }

    /** Retirer le rapport vide la case sans la supprimer — elle reste disponible pour un nouveau dépôt. */
    public function test_retirer_le_rapport_vide_la_case_sans_la_supprimer(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'CONSEIL_SCIENTIFIQUE']);

        $admin = User::factory()->admin()->create();
        $conseil = Conseil::factory()->create();
        $caseRapport = ConseilFichier::factory()->create([
            'conseil_id' => $conseil->id,
            'role' => ConseilFichier::ROLE_RAPPORT,
        ]);

        $this->actingAs($admin)->post(route('gestion.conseils.rapport.store', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]), [
            'fichier' => UploadedFile::fake()->image('rapport.png'),
        ])->assertRedirect();
        $documentId = $caseRapport->refresh()->document_id;

        $this->actingAs($admin)
            ->delete(route('gestion.conseils.rapport.destroy', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]))
            ->assertRedirect();

        $caseRapport->refresh();
        $this->assertNull($caseRapport->document_id);
        $this->assertDatabaseHas('conseil_fichiers', ['id' => $caseRapport->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($documentId));
    }

    /** Ajouter une pièce jointe crée une NOUVELLE ligne déjà remplie — aucune case vide pré-créée pour ce rôle. */
    public function test_ajouter_une_piece_jointe_cree_une_nouvelle_ligne_remplie(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'CONSEIL_SCIENTIFIQUE']);

        $admin = User::factory()->admin()->create();
        $conseil = Conseil::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.conseils.pieces-jointes.store', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]), [
                'libelle' => 'Liste de présence',
                'fichier' => UploadedFile::fake()->image('presence.png'),
            ])
            ->assertRedirect();

        $this->assertSame(1, $conseil->fichiers()->where('role', ConseilFichier::ROLE_PIECE_JOINTE)->count());
        $pieceJointe = $conseil->fichiers()->where('role', ConseilFichier::ROLE_PIECE_JOINTE)->firstOrFail();
        $this->assertSame(1, $pieceJointe->numero);
        $this->assertSame('Liste de présence', $pieceJointe->libelle);
        $this->assertNotNull($pieceJointe->document_id);
    }

    /** Retirer une pièce jointe supprime la LIGNE elle-même (pas de case à garder disponible) et met le document à la corbeille. */
    public function test_retirer_une_piece_jointe_supprime_la_ligne_et_met_le_document_a_la_corbeille(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'CONSEIL_SCIENTIFIQUE']);

        $admin = User::factory()->admin()->create();
        $conseil = Conseil::factory()->create();

        $this->actingAs($admin)->post(route('gestion.conseils.pieces-jointes.store', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]), [
            'fichier' => UploadedFile::fake()->image('annexe.png'),
        ])->assertRedirect();
        $pieceJointe = $conseil->fichiers()->where('role', ConseilFichier::ROLE_PIECE_JOINTE)->firstOrFail();
        $documentId = $pieceJointe->document_id;

        $this->actingAs($admin)
            ->delete(route('gestion.conseils.pieces-jointes.destroy', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id, 'fichier' => $pieceJointe->id]))
            ->assertRedirect();

        $this->assertDatabaseMissing('conseil_fichiers', ['id' => $pieceJointe->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($documentId));
    }

    /** Une pièce jointe d'un AUTRE conseil ne doit jamais être retirable via l'URL d'un conseil différent. */
    public function test_une_piece_jointe_dun_autre_conseil_ne_peut_pas_etre_retiree(): void
    {
        $admin = User::factory()->admin()->create();
        $conseilA = Conseil::factory()->create();
        $conseilB = Conseil::factory()->create();
        $pieceDeA = ConseilFichier::factory()->create([
            'conseil_id' => $conseilA->id,
            'role' => ConseilFichier::ROLE_PIECE_JOINTE,
            'numero' => 1,
        ]);

        $this->actingAs($admin)
            ->delete(route('gestion.conseils.pieces-jointes.destroy', ['typeConseil' => 'scientifique', 'conseil' => $conseilB->id, 'fichier' => $pieceDeA->id]))
            ->assertNotFound();

        $this->assertDatabaseHas('conseil_fichiers', ['id' => $pieceDeA->id]);
    }

    #[DataProvider('typesConseil')]
    public function test_mise_a_la_corbeille_et_restauration_dun_conseil(string $typeConseil, string $type): void
    {
        $admin = User::factory()->admin()->create();
        $conseil = Conseil::factory()->create(['type' => $type]);

        $this->actingAs($admin)
            ->delete(route('gestion.conseils.destroy', ['typeConseil' => $typeConseil, 'conseil' => $conseil->id]))
            ->assertRedirect();

        $this->assertNotNull($conseil->fresh()->deleted_at);

        $this->actingAs($admin)
            ->post(route('gestion.conseils.restore', ['typeConseil' => $typeConseil, 'conseil' => $conseil->id]))
            ->assertRedirect();

        $this->assertNull($conseil->fresh()->deleted_at);
    }

    /** Cascade mise à la corbeille/restauration — même garde-fou que les réunions (voir ReunionControllerTest). */
    public function test_mise_a_la_corbeille_dun_conseil_met_aussi_son_document_a_la_corbeille(): void
    {
        $admin = User::factory()->admin()->create();
        $conseil = Conseil::factory()->create();
        $document = Document::factory()->create();
        ConseilFichier::factory()->create([
            'conseil_id' => $conseil->id,
            'role' => ConseilFichier::ROLE_RAPPORT,
            'document_id' => $document->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('gestion.conseils.destroy', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]))
            ->assertRedirect();

        $this->assertNotNull($conseil->fresh()->deleted_at);
        $this->assertNotNull(Document::onlyTrashed()->find($document->id));

        $this->actingAs($admin)
            ->post(route('gestion.conseils.restore', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]))
            ->assertRedirect();

        $this->assertNull($conseil->fresh()->deleted_at);
        $this->assertNull(Document::onlyTrashed()->find($document->id));
    }

    public function test_suppression_definitive_met_les_documents_encore_attaches_a_la_corbeille(): void
    {
        Storage::fake('documents');
        TypeDocument::factory()->create(['code' => 'CONSEIL_SCIENTIFIQUE']);

        $admin = User::factory()->admin()->create();
        $conseil = Conseil::factory()->create();
        $caseRapport = ConseilFichier::factory()->create([
            'conseil_id' => $conseil->id,
            'role' => ConseilFichier::ROLE_RAPPORT,
        ]);

        $this->actingAs($admin)->post(route('gestion.conseils.rapport.store', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]), [
            'fichier' => UploadedFile::fake()->image('rapport.png'),
        ])->assertRedirect();
        $documentId = $caseRapport->refresh()->document_id;

        $this->actingAs($admin)->delete(route('gestion.conseils.destroy', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]));

        $this->actingAs($admin)
            ->delete(route('gestion.conseils.force-destroy', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]))
            ->assertRedirect();

        $this->assertDatabaseMissing('conseils', ['id' => $conseil->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($documentId));
    }

    /** "Vider la corbeille" ne touche jamais un conseil qui n'est pas à la corbeille, ni l'AUTRE type de conseil. */
    public function test_vider_la_corbeille_supprime_tout_sauf_les_conseils_actifs_et_lautre_type(): void
    {
        $admin = User::factory()->admin()->create();

        $conseilScientifiqueCorbeille = Conseil::factory()->create(['type' => Conseil::TYPE_SCIENTIFIQUE]);
        $conseilScientifiqueCorbeille->delete();

        $conseilScientifiqueActif = Conseil::factory()->create(['type' => Conseil::TYPE_SCIENTIFIQUE]);

        // Un conseil d'établissement À LA CORBEILLE lui aussi : jamais purgé par "Vider la corbeille" du volet scientifique.
        $conseilEtablissementCorbeille = Conseil::factory()->create(['type' => Conseil::TYPE_ETABLISSEMENT]);
        $conseilEtablissementCorbeille->delete();

        $this->actingAs($admin)
            ->delete(route('gestion.conseils.corbeille.vider', ['typeConseil' => 'scientifique']))
            ->assertRedirect();

        $this->assertDatabaseMissing('conseils', ['id' => $conseilScientifiqueCorbeille->id]);
        $this->assertDatabaseHas('conseils', ['id' => $conseilScientifiqueActif->id, 'deleted_at' => null]);
        $this->assertNotNull(Conseil::onlyTrashed()->find($conseilEtablissementCorbeille->id));
    }

    public function test_tous_les_champs_restent_modifiables_apres_creation(): void
    {
        $admin = User::factory()->admin()->create();
        $ancienneAnnee = AnneeAcademique::factory()->create();
        $nouvelleAnnee = AnneeAcademique::factory()->create();
        $conseil = Conseil::factory()->create(['annee_academique_id' => $ancienneAnnee->id]);

        $this->actingAs($admin)
            ->put(route('gestion.conseils.update', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]), [
                'annee_academique_id' => $nouvelleAnnee->id,
                'date_conseil' => '2026-11-01',
                'description' => 'Description corrigée',
            ])
            ->assertRedirect();

        $conseil->refresh();
        $this->assertSame($nouvelleAnnee->id, $conseil->annee_academique_id);
        $this->assertSame('2026-11-01', $conseil->date_conseil->toDateString());
        $this->assertSame('Description corrigée', $conseil->description);
    }

    public function test_mise_a_la_corbeille_groupee(): void
    {
        $admin = User::factory()->admin()->create();
        $conseilA = Conseil::factory()->create();
        $conseilB = Conseil::factory()->create();
        $conseilHorsSelection = Conseil::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.conseils.corbeille-groupee', ['typeConseil' => 'scientifique']), [
                'conseils' => [$conseilA->id, $conseilB->id],
            ])
            ->assertRedirect();

        $this->assertNotNull($conseilA->fresh()->deleted_at);
        $this->assertNotNull($conseilB->fresh()->deleted_at);
        $this->assertNull($conseilHorsSelection->fresh()->deleted_at);
    }

    public function test_restauration_groupee(): void
    {
        $admin = User::factory()->admin()->create();
        $conseilA = Conseil::factory()->create();
        $conseilB = Conseil::factory()->create();
        $conseilA->delete();
        $conseilB->delete();

        $this->actingAs($admin)
            ->post(route('gestion.conseils.corbeille.restaurer-groupe', ['typeConseil' => 'scientifique']), [
                'conseils' => [$conseilA->id, $conseilB->id],
            ])
            ->assertRedirect();

        $this->assertNull($conseilA->fresh()->deleted_at);
        $this->assertNull($conseilB->fresh()->deleted_at);
    }

    public function test_suppression_definitive_groupee_met_les_documents_encore_attaches_a_la_corbeille(): void
    {
        $admin = User::factory()->admin()->create();
        $conseilA = Conseil::factory()->create();
        $conseilB = Conseil::factory()->create();
        $documentA = Document::factory()->create();
        $documentB = Document::factory()->create();
        ConseilFichier::factory()->create(['conseil_id' => $conseilA->id, 'document_id' => $documentA->id]);
        ConseilFichier::factory()->create(['conseil_id' => $conseilB->id, 'document_id' => $documentB->id]);
        $conseilA->delete();
        $conseilB->delete();

        $this->actingAs($admin)
            ->post(route('gestion.conseils.corbeille.force-destroy-groupe', ['typeConseil' => 'scientifique']), [
                'conseils' => [$conseilA->id, $conseilB->id],
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('conseils', ['id' => $conseilA->id]);
        $this->assertDatabaseMissing('conseils', ['id' => $conseilB->id]);
        $this->assertNotNull(Document::onlyTrashed()->find($documentA->id));
        $this->assertNotNull(Document::onlyTrashed()->find($documentB->id));
    }

    public function test_une_selection_vide_est_refusee(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.conseils.corbeille-groupee', ['typeConseil' => 'scientifique']), ['conseils' => []])
            ->assertRedirect()
            ->assertSessionHasErrors('conseils');
    }

    public function test_les_actions_groupees_exigent_le_droit_de_suppression(): void
    {
        Role::query()->create([
            'slug' => 'conseil_scientifique_lecture_seule',
            'name' => 'Lecture seule conseil scientifique',
            'permissions' => ['conseil_scientifique' => ['view' => true, 'delete' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'conseil_scientifique_lecture_seule']);
        $conseil = Conseil::factory()->create();

        $this->actingAs($utilisateur)
            ->post(route('gestion.conseils.corbeille-groupee', ['typeConseil' => 'scientifique']), ['conseils' => [$conseil->id]])
            ->assertForbidden();

        $this->actingAs($utilisateur)
            ->post(route('gestion.conseils.corbeille.restaurer-groupe', ['typeConseil' => 'scientifique']), ['conseils' => [$conseil->id]])
            ->assertForbidden();

        $this->actingAs($utilisateur)
            ->post(route('gestion.conseils.corbeille.force-destroy-groupe', ['typeConseil' => 'scientifique']), ['conseils' => [$conseil->id]])
            ->assertForbidden();
    }

    /**
     * Le droit "Supprimer définitivement" (delete_definitif) reste distinct
     * du droit "Supprimer" (delete) — même principe que
     * ReunionControllerTest::test_le_droit_delete_definitif_est_distinct_du_droit_delete().
     */
    public function test_le_droit_delete_definitif_est_distinct_du_droit_delete(): void
    {
        Role::query()->create([
            'slug' => 'conseil_scientifique_sans_suppression_definitive',
            'name' => 'Conseil scientifique sans suppression définitive',
            'permissions' => ['conseil_scientifique' => ['view' => true, 'delete' => true, 'delete_definitif' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'conseil_scientifique_sans_suppression_definitive']);
        $conseil = Conseil::factory()->create();

        $this->actingAs($utilisateur)
            ->delete(route('gestion.conseils.destroy', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]))
            ->assertRedirect();
        $this->assertNotNull($conseil->fresh()->deleted_at);

        $this->actingAs($utilisateur)
            ->post(route('gestion.conseils.restore', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]))
            ->assertRedirect();
        $this->assertNull($conseil->fresh()->deleted_at);

        $conseil->delete();

        $this->actingAs($utilisateur)
            ->delete(route('gestion.conseils.force-destroy', ['typeConseil' => 'scientifique', 'conseil' => $conseil->id]))
            ->assertForbidden();

        $this->actingAs($utilisateur)
            ->post(route('gestion.conseils.corbeille.force-destroy-groupe', ['typeConseil' => 'scientifique']), ['conseils' => [$conseil->id]])
            ->assertForbidden();

        $this->actingAs($utilisateur)
            ->delete(route('gestion.conseils.corbeille.vider', ['typeConseil' => 'scientifique']))
            ->assertForbidden();
    }
}
