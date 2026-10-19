<?php

namespace Tests\Feature;

use App\Models\Personnel;
use App\Models\PersonnelFichier;
use App\Models\TypeDocument;
use App\Models\TypePiecePersonnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * App\Http\Controllers\MonDossierPersonnelController — "Mon dossier"
 * (demande explicite du client, voir le docblock de la classe testée).
 * Couvre surtout ce qui est spécifique à ce module par rapport à
 * PersonnelController : l'accès réservé à SA PROPRE fiche (jamais de
 * paramètre {personnel} dans l'URL), et l'absence TOTALE de vérification
 * App\Support\ResourceAccess (un compte "agent dossier uniquement", sans
 * aucun droit, doit malgré tout pouvoir gérer son propre dossier).
 */
class MonDossierPersonnelControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function creerPersonnelConnecte(): Personnel
    {
        $compte = User::factory()->create(['role' => 'consultation']);

        return Personnel::factory()->create(['user_id' => $compte->id]);
    }

    /** Voir le docblock de la classe : pas de fiche liée = rien à afficher/modifier, sur AUCUNE des actions. */
    public function test_un_compte_sans_fiche_personnel_recoit_une_404_sur_toutes_les_actions(): void
    {
        $compte = User::factory()->create(['role' => 'consultation']);

        $this->actingAs($compte)->get(route('gestion.mon-dossier-personnel.show'))->assertNotFound();
        $this->actingAs($compte)->put(route('gestion.mon-dossier-personnel.update'), [])->assertNotFound();
    }

    /**
     * Cœur de la demande client : un compte SANS AUCUN droit ResourceAccess
     * (ex. le futur rôle "personnel_agent", voir database/seeders/
     * RessourcesHumainesDemoSeeder.php) doit malgré tout pouvoir voir son
     * dossier — ce module ne passe jamais par ResourceAccess::can().
     */
    public function test_un_compte_sans_aucun_droit_resourceaccess_peut_voir_son_dossier(): void
    {
        $role = \App\Models\Role::query()->create([
            'slug' => 'sans_aucun_droit',
            'name' => 'Sans aucun droit',
            'permissions' => ['personnel' => ['view' => false, 'create' => false, 'edit' => false, 'delete' => false]],
        ]);
        $compte = User::factory()->create(['role' => $role->slug]);
        Personnel::factory()->create(['user_id' => $compte->id]);

        $this->actingAs($compte)
            ->get(route('gestion.mon-dossier-personnel.show'))
            ->assertOk();
    }

    public function test_un_utilisateur_peut_voir_et_modifier_son_propre_dossier(): void
    {
        $personnel = $this->creerPersonnelConnecte();

        $this->actingAs($personnel->utilisateur)
            ->get(route('gestion.mon-dossier-personnel.show'))
            ->assertOk()
            ->assertSee($personnel->nomComplet());

        $this->actingAs($personnel->utilisateur)
            ->put(route('gestion.mon-dossier-personnel.update'), [
                'nom' => 'Nouveau nom',
                'prenoms' => $personnel->prenoms,
                'email' => $personnel->email,
                'telephone' => '70000000',
            ])
            ->assertRedirect();

        $personnel->refresh();
        $this->assertSame('Nouveau nom', $personnel->nom);
        // Le compte de connexion reste synchronisé avec la fiche.
        $this->assertSame($personnel->nomComplet(), $personnel->utilisateur->fresh()->name);
    }

    /**
     * Demande explicite du client (voir le docblock de update()) :
     * `fonction`/`date_embauche`/le rôle restent réservés à l'administration
     * — la personne ne doit jamais pouvoir se les attribuer elle-même depuis
     * son propre dossier.
     */
    public function test_la_fonction_la_date_dembauche_et_le_role_ne_sont_pas_modifiables_depuis_mon_dossier(): void
    {
        $personnel = $this->creerPersonnelConnecte();
        $personnel->update(['fonction' => 'Secrétaire', 'date_embauche' => '2020-01-01']);

        $this->actingAs($personnel->utilisateur)
            ->put(route('gestion.mon-dossier-personnel.update'), [
                'nom' => $personnel->nom,
                'prenoms' => $personnel->prenoms,
                'email' => $personnel->email,
                'fonction' => 'Directrice',
                'date_embauche' => '1999-01-01',
                'role' => 'admin',
            ])
            ->assertRedirect();

        $personnel->refresh();
        $this->assertSame('Secrétaire', $personnel->fonction);
        $this->assertSame('2020-01-01', $personnel->date_embauche->format('Y-m-d'));
        $this->assertNotSame('admin', $personnel->utilisateur->fresh()->role);
    }

    /**
     * Cœur de la sécurité de ce module : un utilisateur ne doit JAMAIS
     * pouvoir déposer/retirer/télécharger la pièce d'un AUTRE membre du
     * personnel, même en devinant l'id de sa case dans l'URL — voir le
     * docblock de la classe (contrôle de propriété, pas de droit
     * ResourceAccess).
     */
    public function test_un_utilisateur_ne_peut_pas_toucher_au_dossier_dun_autre_membre_du_personnel(): void
    {
        $moi = $this->creerPersonnelConnecte();
        $autre = $this->creerPersonnelConnecte();

        $type = TypePiecePersonnel::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);
        $type->synchroniserCasesRetroactives();
        $caseAutre = PersonnelFichier::query()->where('personnel_id', $autre->id)->firstOrFail();

        $this->actingAs($moi->utilisateur)
            ->post(route('gestion.mon-dossier-personnel.fichiers.store', $caseAutre), [
                'fichier' => UploadedFile::fake()->create('cnib.pdf', 100, 'application/pdf'),
            ])
            ->assertNotFound();

        $this->actingAs($moi->utilisateur)
            ->delete(route('gestion.mon-dossier-personnel.fichiers.destroy', $caseAutre))
            ->assertNotFound();

        $this->actingAs($moi->utilisateur)
            ->get(route('gestion.mon-dossier-personnel.fichiers.telecharger', $caseAutre))
            ->assertNotFound();

        $this->assertNull($caseAutre->fresh()->document_id);
    }

    public function test_un_utilisateur_peut_deposer_et_remplacer_sa_propre_piece(): void
    {
        $personnel = $this->creerPersonnelConnecte();
        TypeDocument::query()->create(['code' => 'DOSSIER_PERSONNEL', 'libelle' => 'Dossier personnel', 'ordre' => 1, 'actif' => true]);
        $type = TypePiecePersonnel::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);
        $type->synchroniserCasesRetroactives();
        $case = PersonnelFichier::query()->where('personnel_id', $personnel->id)->firstOrFail();

        $this->actingAs($personnel->utilisateur)
            ->post(route('gestion.mon-dossier-personnel.fichiers.store', $case), [
                'fichier' => UploadedFile::fake()->create('cnib.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $case->refresh();
        $this->assertNotNull($case->document_id);
        $premierDocumentId = $case->document_id;

        $this->actingAs($personnel->utilisateur)
            ->post(route('gestion.mon-dossier-personnel.fichiers.store', $case), [
                'fichier' => UploadedFile::fake()->create('cnib-v2.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $case->refresh();
        $this->assertNotNull($case->document_id);
        $this->assertNotSame($premierDocumentId, $case->document_id);
        // L'ancien document a bien été supprimé, pas laissé orphelin.
        $this->assertNull(\App\Models\Document::find($premierDocumentId));
    }

    /**
     * Demande explicite du client (voir le docblock de telechargerFichier()) :
     * cette route dédiée ne doit JAMAIS exiger le droit ResourceAccess
     * "personnel" -> "Voir", contrairement à la route générale
     * `documents.telecharger` — un compte "agent dossier uniquement" n'a
     * jamais ce droit.
     */
    public function test_le_telechargement_fonctionne_sans_aucun_droit_resourceaccess(): void
    {
        $role = \App\Models\Role::query()->create([
            'slug' => 'agent_sans_droit_telechargement',
            'name' => 'Agent sans droit',
            'permissions' => ['personnel' => ['view' => false, 'create' => false, 'edit' => false, 'delete' => false]],
        ]);
        $compte = User::factory()->create(['role' => $role->slug]);
        $personnel = Personnel::factory()->create(['user_id' => $compte->id]);

        TypeDocument::query()->create(['code' => 'DOSSIER_PERSONNEL', 'libelle' => 'Dossier personnel', 'ordre' => 1, 'actif' => true]);
        $type = TypePiecePersonnel::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);
        $type->synchroniserCasesRetroactives();
        $case = PersonnelFichier::query()->where('personnel_id', $personnel->id)->firstOrFail();

        $this->actingAs($compte)
            ->post(route('gestion.mon-dossier-personnel.fichiers.store', $case), [
                'fichier' => UploadedFile::fake()->create('cnib.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->actingAs($compte)
            ->get(route('gestion.mon-dossier-personnel.fichiers.telecharger', $case->fresh()))
            ->assertOk();
    }

    public function test_un_utilisateur_peut_retirer_sa_propre_piece(): void
    {
        $personnel = $this->creerPersonnelConnecte();
        TypeDocument::query()->create(['code' => 'DOSSIER_PERSONNEL', 'libelle' => 'Dossier personnel', 'ordre' => 1, 'actif' => true]);
        $type = TypePiecePersonnel::query()->create(['code' => 'CNIB', 'libelle' => 'CNIB', 'ordre' => 1, 'actif' => true]);
        $type->synchroniserCasesRetroactives();
        $case = PersonnelFichier::query()->where('personnel_id', $personnel->id)->firstOrFail();

        $this->actingAs($personnel->utilisateur)
            ->post(route('gestion.mon-dossier-personnel.fichiers.store', $case), [
                'fichier' => UploadedFile::fake()->create('cnib.pdf', 100, 'application/pdf'),
            ]);

        $this->actingAs($personnel->utilisateur)
            ->delete(route('gestion.mon-dossier-personnel.fichiers.destroy', $case->fresh()))
            ->assertRedirect();

        $this->assertNull($case->fresh()->document_id);
    }
}
