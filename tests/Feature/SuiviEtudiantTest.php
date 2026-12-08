<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Attestation;
use App\Models\Etudiant;
use App\Models\EtudiantParcours;
use App\Models\Filiere;
use App\Models\Niveau;
use App\Models\PvSoutenance;
use App\Models\Role;
use App\Models\User;
use App\Support\Etudiants\Rattachement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Suivi des étudiants (07/12/2026) — fiche complète, parcours, stages, rattachement PV/attestations. */
class SuiviEtudiantTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_fiche_enregistre_lidentite_complete_et_le_devenir(): void
    {
        $admin = User::factory()->admin()->create();
        $etudiant = Etudiant::factory()->create();

        $this->actingAs($admin)->put(route('gestion.etudiants.update', $etudiant), [
            'matricule' => $etudiant->matricule,
            'nom' => $etudiant->nom,
            'prenoms' => $etudiant->prenoms,
            'sexe' => 'F',
            'date_naissance' => '1998-04-12',
            'lieu_naissance' => 'Koudougou',
            'nationalite' => 'Burkinabè',
            'telephone' => '70 00 00 00',
            'email' => 'etudiante@example.com',
            'annee_entree' => 2018,
            'statut_entree' => 'professionnel',
            'situation_actuelle' => 'emploi',
            'employeur_actuel' => 'SONABEL',
        ])->assertRedirect(route('gestion.etudiants.show', $etudiant));

        $etudiant->refresh();
        $this->assertSame('F', $etudiant->sexe);
        $this->assertSame('1998-04-12', $etudiant->date_naissance->format('Y-m-d'));
        $this->assertSame(2018, $etudiant->annee_entree);
        $this->assertSame('SONABEL', $etudiant->employeur_actuel);
        // Date du devenir mise au jour automatiquement.
        $this->assertSame(now()->toDateString(), $etudiant->situation_mise_a_jour_le->format('Y-m-d'));

        $this->actingAs($admin)->get(route('gestion.etudiants.show', $etudiant))
            ->assertOk()
            ->assertSee('Koudougou')
            ->assertSee('En emploi')
            ->assertSee('Parcours à INGRIDD');
    }

    public function test_les_valeurs_hors_liste_sont_refusees(): void
    {
        $admin = User::factory()->admin()->create();
        $etudiant = Etudiant::factory()->create();

        $this->actingAs($admin)->put(route('gestion.etudiants.update', $etudiant), [
            'matricule' => $etudiant->matricule,
            'nom' => $etudiant->nom,
            'prenoms' => $etudiant->prenoms,
            'sexe' => 'X',
            'situation_actuelle' => 'retraite',
        ])->assertSessionHasErrors(['sexe', 'situation_actuelle']);
    }

    public function test_ajout_modification_et_retrait_dun_parcours_et_dun_stage(): void
    {
        $admin = User::factory()->admin()->create();
        $etudiant = Etudiant::factory()->create();
        $filiere = Filiere::factory()->create();

        $this->actingAs($admin)->post(route('gestion.etudiants.parcours.store', $etudiant), [
            'diplome' => 'licence',
            'filiere_id' => $filiere->id,
            'annee_debut' => 2018,
            'annee_fin' => 2021,
            'statut' => 'acheve',
        ])->assertRedirect();

        $parcours = $etudiant->parcours()->firstOrFail();
        $this->assertSame('licence', $parcours->diplome);

        $this->actingAs($admin)->put(route('gestion.etudiants.parcours.update', [$etudiant, $parcours]), [
            'diplome' => 'licence',
            'annee_debut' => 2018,
            'annee_fin' => 2017,
            'statut' => 'acheve',
        ])->assertSessionHasErrors('annee_fin');

        $this->actingAs($admin)->post(route('gestion.etudiants.stages.store', $etudiant), [
            'structure' => 'SOFITEX',
            'lieu' => 'Bobo-Dioulasso',
            'duree' => '3 mois',
            'etudiant_parcours_id' => $parcours->id,
        ])->assertRedirect();

        $stage = $etudiant->stages()->firstOrFail();
        $this->assertSame($parcours->id, $stage->etudiant_parcours_id);

        $this->actingAs($admin)->get(route('gestion.etudiants.show', $etudiant))->assertOk()->assertSee('SOFITEX');

        // Retirer le parcours garde le stage (rattachement remis à vide).
        $this->actingAs($admin)->delete(route('gestion.etudiants.parcours.destroy', [$etudiant, $parcours]))->assertRedirect();
        $this->assertNull($stage->fresh()->etudiant_parcours_id);

        $this->actingAs($admin)->delete(route('gestion.etudiants.stages.destroy', [$etudiant, $stage]))->assertRedirect();
        $this->assertSame(0, $etudiant->stages()->count());
    }

    public function test_un_parcours_dun_autre_etudiant_renvoie_404(): void
    {
        $admin = User::factory()->admin()->create();
        $etudiant = Etudiant::factory()->create();
        $autre = Etudiant::factory()->create();
        $parcours = $autre->parcours()->create(['diplome' => 'bts', 'statut' => 'en_cours']);

        $this->actingAs($admin)->delete(route('gestion.etudiants.parcours.destroy', [$etudiant, $parcours]))->assertNotFound();
        $this->assertNotNull($parcours->fresh());
    }

    public function test_un_pv_non_rattache_ne_peut_pas_etre_relie_a_un_parcours(): void
    {
        $admin = User::factory()->admin()->create();
        $etudiant = Etudiant::factory()->create();
        $pv = PvSoutenance::factory()->create();

        $this->actingAs($admin)->post(route('gestion.etudiants.parcours.store', $etudiant), [
            'diplome' => 'licence',
            'statut' => 'acheve',
            'pv_soutenance_id' => $pv->id,
        ])->assertSessionHasErrors('pv_soutenance_id');
    }

    public function test_sans_droit_de_modification_le_suivi_est_refuse(): void
    {
        Role::query()->create([
            'slug' => 'etudiants_lecture',
            'name' => 'Lecture',
            'permissions' => ['etudiants' => ['view' => true, 'edit' => false, 'delete' => false]],
        ]);
        $lecteur = User::factory()->create(['role' => 'etudiants_lecture']);
        $etudiant = Etudiant::factory()->create();

        $this->actingAs($lecteur)->post(route('gestion.etudiants.stages.store', $etudiant), ['structure' => 'X'])->assertForbidden();
        $this->actingAs($lecteur)->post(route('gestion.etudiants.rattacher', $etudiant))->assertForbidden();
    }

    public function test_le_rattachement_automatique_ne_prend_que_les_correspondances_certaines(): void
    {
        $etudiant = Etudiant::factory()->create(['nom' => 'KABORÉ', 'prenoms' => 'Wendyam Ezéchias']);
        $pvBon = PvSoutenance::factory()->create(['nom' => 'Kabore', 'prenoms' => 'Ezechias  WENDYAM']);
        $pvAutre = PvSoutenance::factory()->create(['nom' => 'Kabore', 'prenoms' => 'Aminata']);
        $attestation = Attestation::query()->create(['nom_titulaire' => 'Wendyam Ezechias KABORE']);

        $resultat = Rattachement::pourEtudiant($etudiant);

        $this->assertSame(['pv' => 1, 'attestations' => 1], $resultat);
        $this->assertSame($etudiant->id, $pvBon->fresh()->etudiant_id);
        $this->assertNull($pvAutre->fresh()->etudiant_id);
        $this->assertSame($etudiant->id, $attestation->fresh()->etudiant_id);
    }

    public function test_une_date_de_naissance_differente_empeche_le_rattachement(): void
    {
        $etudiant = Etudiant::factory()->create(['nom' => 'Ouedraogo', 'prenoms' => 'Paul', 'date_naissance' => '1995-01-01']);
        $pv = PvSoutenance::factory()->create(['nom' => 'OUEDRAOGO', 'prenoms' => 'Paul', 'date_naissance' => '1997-06-30']);

        Rattachement::pourEtudiant($etudiant);

        $this->assertNull($pv->fresh()->etudiant_id);
    }

    public function test_les_homonymes_ne_sont_jamais_rattaches_automatiquement(): void
    {
        $premier = Etudiant::factory()->create(['nom' => 'Sawadogo', 'prenoms' => 'Issa']);
        Etudiant::factory()->create(['nom' => 'SAWADOGO', 'prenoms' => 'Issa']);
        $pv = PvSoutenance::factory()->create(['nom' => 'Sawadogo', 'prenoms' => 'Issa']);

        $this->assertSame(['pv' => 0, 'attestations' => 0], Rattachement::pourEtudiant($premier));
        $this->assertSame(1, Rattachement::tout()['ambigus']);
        $this->assertNull($pv->fresh()->etudiant_id);

        // Rattachement manuel depuis la fiche (correspondances possibles).
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('gestion.etudiants.show', $premier))->assertOk()->assertSee('Correspondances possibles');
        $this->actingAs($admin)->post(route('gestion.etudiants.pv.lier', [$premier, $pv]))->assertRedirect();
        $this->assertSame($premier->id, $pv->fresh()->etudiant_id);

        $this->actingAs($admin)->delete(route('gestion.etudiants.pv.delier', [$premier, $pv]))->assertRedirect();
        $this->assertNull($pv->fresh()->etudiant_id);
    }

    public function test_la_creation_dun_dossier_rattache_ses_pv(): void
    {
        $admin = User::factory()->admin()->create();
        $pv = PvSoutenance::factory()->create(['nom' => 'Zongo', 'prenoms' => 'Alice']);

        $this->actingAs($admin)->post(route('gestion.etudiants.store'), [
            'matricule' => 'M-001',
            'nom' => 'ZONGO',
            'prenoms' => 'Alice',
            'annee_academique_id' => AnneeAcademique::factory()->create()->id,
            'niveau_id' => Niveau::factory()->create()->id,
            'filiere_id' => Filiere::factory()->create()->id,
        ])->assertRedirect();

        $this->assertSame(Etudiant::query()->where('matricule', 'M-001')->value('id'), $pv->fresh()->etudiant_id);
    }

    public function test_le_parcours_lit_les_dates_du_pv_relie(): void
    {
        $etudiant = Etudiant::factory()->create();
        $pv = PvSoutenance::factory()->create(['etudiant_id' => $etudiant->id, 'date_soutenance' => '2021-07-15']);
        $parcours = EtudiantParcours::query()->create([
            'etudiant_id' => $etudiant->id, 'diplome' => 'licence', 'statut' => 'acheve',
            'pv_soutenance_id' => $pv->id, 'date_soutenance' => '2020-01-01',
        ]);

        $this->assertSame('2021-07-15', $parcours->dateSoutenanceEffective()->format('Y-m-d'));
    }

    public function test_la_liste_affiche_le_total_et_filtre_par_suivi(): void
    {
        $admin = User::factory()->admin()->create();
        $enRecherche = Etudiant::factory()->create(['nom' => 'Sanou', 'prenoms' => 'Clarisse', 'situation_actuelle' => 'recherche']);
        $enEmploi = Etudiant::factory()->create(['nom' => 'Tapsoba', 'prenoms' => 'Ali', 'situation_actuelle' => 'emploi']);
        $enEmploi->parcours()->create(['diplome' => 'master', 'statut' => 'acheve']);

        $this->actingAs($admin)->get(route('gestion.etudiants.index'))
            ->assertOk()
            ->assertSee('Dossiers au total')
            ->assertSee('dossier(s)')
            ->assertSee('Master')
            ->assertSee('SANOU Clarisse');

        $this->actingAs($admin)->get(route('gestion.etudiants.index', ['situation' => 'recherche']))
            ->assertOk()->assertSee('SANOU Clarisse')->assertDontSee('TAPSOBA Ali');

        $this->actingAs($admin)->get(route('gestion.etudiants.index', ['diplome' => 'master', 'statut_parcours' => 'acheve', 'par_page' => 10]))
            ->assertOk()->assertSee('TAPSOBA Ali')->assertDontSee('SANOU Clarisse');
    }

    public function test_les_filtres_a_completer_et_sexe(): void
    {
        $admin = User::factory()->admin()->create();
        Etudiant::factory()->create(['nom' => 'Sans', 'prenoms' => 'Sexe', 'sexe' => null]);
        Etudiant::factory()->create(['nom' => 'Avec', 'prenoms' => 'Sexe', 'sexe' => 'F', 'telephone' => '70']);

        $this->actingAs($admin)->get(route('gestion.etudiants.index'))
            ->assertOk()->assertSee('Dossiers à compléter')->assertSee('Sexe non renseigné');

        $this->actingAs($admin)->get(route('gestion.etudiants.index', ['a_completer' => 'sexe']))
            ->assertOk()->assertSee('SANS Sexe')->assertDontSee('AVEC Sexe')->assertSee('À compléter : Sexe non renseigné');

        $this->actingAs($admin)->get(route('gestion.etudiants.index', ['sexe' => 'F']))
            ->assertOk()->assertSee('AVEC Sexe')->assertDontSee('SANS Sexe');
    }

    public function test_actions_groupees_sur_la_selection_ou_tout_le_filtre(): void
    {
        $admin = User::factory()->admin()->create();
        $a = Etudiant::factory()->create(['nom' => 'Alpha', 'situation_actuelle' => 'recherche']);
        $b = Etudiant::factory()->create(['nom' => 'Beta', 'situation_actuelle' => 'recherche']);
        $c = Etudiant::factory()->create(['nom' => 'Gamma', 'situation_actuelle' => 'emploi']);

        $this->actingAs($admin)->post(route('gestion.etudiants.actions-groupees'), ['action' => 'exporter', 'etudiants' => [$a->id]])
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->actingAs($admin)->post(route('gestion.etudiants.actions-groupees', ['situation' => 'recherche']), [
            'action' => 'situation', 'tout_le_filtre' => 1, 'nouvelle_situation' => 'etudes',
        ])->assertRedirect();

        $this->assertSame('etudes', $a->fresh()->situation_actuelle);
        $this->assertSame('etudes', $b->fresh()->situation_actuelle);
        $this->assertSame('emploi', $c->fresh()->situation_actuelle);

        $this->actingAs($admin)->post(route('gestion.etudiants.actions-groupees'), ['action' => 'corbeille', 'etudiants' => [$c->id]])->assertRedirect();
        $this->assertSoftDeleted($c);
    }

    public function test_une_action_groupee_exige_le_bon_droit(): void
    {
        \App\Models\Role::query()->create(['slug' => 'lecture_groupee', 'name' => 'Lecture', 'permissions' => ['etudiants' => ['view' => true, 'edit' => false, 'delete' => false]]]);
        $lecteur = User::factory()->create(['role' => 'lecture_groupee']);
        $etudiant = Etudiant::factory()->create();

        $this->actingAs($lecteur)->post(route('gestion.etudiants.actions-groupees'), ['action' => 'exporter', 'etudiants' => [$etudiant->id]])->assertOk();
        $this->actingAs($lecteur)->post(route('gestion.etudiants.actions-groupees'), ['action' => 'situation', 'nouvelle_situation' => 'etudes', 'etudiants' => [$etudiant->id]])->assertForbidden();
        $this->actingAs($lecteur)->post(route('gestion.etudiants.actions-groupees'), ['action' => 'corbeille', 'etudiants' => [$etudiant->id]])->assertForbidden();
    }

    public function test_la_fiche_pdf_contient_le_suivi(): void
    {
        $admin = User::factory()->admin()->create();
        $etudiant = Etudiant::factory()->create(['sexe' => 'F', 'situation_actuelle' => 'emploi', 'employeur_actuel' => 'SONABEL']);
        $etudiant->parcours()->create(['diplome' => 'licence', 'statut' => 'acheve', 'date_soutenance' => '2021-07-15']);
        $etudiant->stages()->create(['structure' => 'SOFITEX', 'duree' => '3 mois']);

        // Le gabarit se rend sans erreur avec parcours et stages...
        $html = view('gestion.etudiants.pdf-dossier', [
            'etudiant' => $etudiant->load(['parcours.filiere', 'parcours.pvSoutenance', 'stages', 'pvSoutenances', 'attestations', 'fichiers']),
            'inscriptions' => collect(),
            'piecesIdentite' => collect(),
            'logoBase64' => null,
        ])->render();
        $this->assertStringContainsString('SOFITEX', $html);
        $this->assertStringContainsString('15/07/2021', $html);
        $this->assertStringContainsString('SONABEL', $html);

        // ... et le téléchargement fonctionne.
        $this->actingAs($admin)->get(route('gestion.etudiants.pdf', $etudiant))->assertOk();
    }
}
