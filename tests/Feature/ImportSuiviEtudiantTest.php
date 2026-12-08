<?php

namespace Tests\Feature;

use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\PvSoutenance;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Import du suivi des étudiants (07/12/2026) — classeur Etudiants / Parcours / Stages. */
class ImportSuiviEtudiantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Storage::fake('local');
    }

    /** @param  array<string, array<int, array<int, mixed>>>  $onglets  titre => lignes (la 1re = en-têtes) */
    protected function classeur(array $onglets): UploadedFile
    {
        $classeur = new Spreadsheet;
        $classeur->removeSheetByIndex(0);
        foreach ($onglets as $titre => $lignes) {
            $classeur->createSheet()->setTitle($titre)->fromArray($lignes, null, 'A1');
        }
        $chemin = tempnam(sys_get_temp_dir(), 'suivi-').'.xlsx';
        (new Xlsx($classeur))->save($chemin);

        return new UploadedFile($chemin, 'suivi.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    protected function entetesEtudiants(): array
    {
        return ['Matricule', 'Nom', 'Prénoms', 'Sexe', 'Date de naissance', 'Lieu de naissance', 'Nationalité', 'Téléphone',
            'Autre téléphone', 'E-mail', 'N° bibliothèque', "Année d'entrée", "Statut à l'entrée", 'Situation actuelle', 'Employeur'];
    }

    public function test_le_modele_est_telechargeable(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.etudiants.import-suivi.modele'))->assertOk();
        $this->actingAs($admin)->get(route('gestion.etudiants.import.formulaire'))->assertOk()->assertSee('Suivi complet des étudiants');
    }

    public function test_limport_cree_les_dossiers_parcours_et_stages(): void
    {
        $admin = User::factory()->admin()->create();
        Filiere::factory()->create(['code' => 'GAE']);
        $pv = PvSoutenance::factory()->create(['nom' => 'Kabore', 'prenoms' => 'Awa']);

        $fichier = $this->classeur([
            'Etudiants' => [$this->entetesEtudiants(),
                ['12ing0001', 'KABORE', 'Awa', 'F', '12/04/1998', 'Koudougou', 'Burkinabè', '70 00 00 00', null, null, null, 2018, 'Étudiant', 'En emploi', 'SONABEL']],
            'Parcours' => [
                ['Matricule', 'Diplôme', 'Filière', 'Année de début', 'Année de fin', 'Statut', 'Diplôme obtenu', 'Date de soutenance', 'Date de retrait du diplôme', 'Observation'],
                ['12ING0001', 'Licence', 'GAE', 2018, 2021, 'Achevé', null, '15/07/2021', null, null],
                ['12ING0001', 'Master', 'CE', null, null, 'En cours', null, null, null, null],
                ['99XX', 'Licence', 'GAE', null, null, 'Achevé', null, null, null, null],
            ],
            'Stages' => [['Matricule', 'Structure', 'Lieu', 'Durée', 'Début', 'Fin'], ['12ING0001', 'SOFITEX', null, '3 mois', null, null]],
            'A corriger' => [['Fichier', 'Problème'], ['Base', 'Matricule absent']],
        ]);

        $this->actingAs($admin)->post(route('gestion.etudiants.import-suivi'), ['fichier' => $fichier])
            ->assertRedirect(route('gestion.etudiants.import.formulaire').'#rapport-suivi')
            ->assertSessionHas('resultatImportSuivi', fn ($r) => $r['resultat']['etudiants_crees'] === 1
                && $r['resultat']['parcours_crees'] === 2
                && $r['resultat']['stages_crees'] === 1
                && $r['resultat']['pv_rattaches'] === 1
                && $r['filieres_inconnues'] === ['CE']
                && count($r['erreurs']) === 1);

        $etudiant = Etudiant::query()->where('matricule', '12ING0001')->firstOrFail();
        $this->assertSame('F', $etudiant->sexe);
        $this->assertSame('1998-04-12', $etudiant->date_naissance->format('Y-m-d'));
        $this->assertSame('etudiant', $etudiant->statut_entree);
        $this->assertSame('emploi', $etudiant->situation_actuelle);
        $this->assertSame('acheve', $etudiant->parcours()->where('diplome', 'licence')->value('statut'));
        $this->assertStringContainsString('CE', $etudiant->parcours()->where('diplome', 'master')->value('observation'));
        $this->assertSame($etudiant->id, $pv->fresh()->etudiant_id);

        // Bilan : message en haut de page, notification dans la cloche, et
        // rapport du dernier import toujours visible ensuite.
        $this->assertSame(1, $admin->notifications()->count());
        $this->actingAs($admin)->get(route('gestion.etudiants.import.formulaire'))
            ->assertOk()
            ->assertSee('Dernier import du suivi')
            ->assertSee('aucun dossier étudiant pour le matricule 99XX');
    }

    public function test_un_fichier_illisible_affiche_une_erreur(): void
    {
        $admin = User::factory()->admin()->create();
        $chemin = tempnam(sys_get_temp_dir(), 'suivi-').'.xlsx';
        file_put_contents($chemin, "PK\x03\x04 pas un vrai classeur");

        $this->actingAs($admin)->post(route('gestion.etudiants.import-suivi'), [
            'fichier' => new UploadedFile($chemin, 'suivi.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])->assertSessionHasErrors('fichier');
    }

    public function test_limport_ne_remplace_rien_et_ne_cree_pas_de_doublon(): void
    {
        $admin = User::factory()->admin()->create();
        Filiere::factory()->create(['code' => 'GAE']);
        $etudiant = Etudiant::factory()->create(['matricule' => 'M-1', 'nom' => 'ZONGO', 'prenoms' => 'Paul', 'telephone' => '76 11 11 11']);

        $onglets = [
            'Etudiants' => [$this->entetesEtudiants(),
                ['M-1', 'AUTRE', 'Nom', 'M', null, null, 'Burkinabè', '70 99 99 99', null, null, null, 2019, null, null, null]],
            'Parcours' => [
                ['Matricule', 'Diplôme', 'Filière', 'Année de début', 'Année de fin', 'Statut', 'Diplôme obtenu', 'Date de soutenance', 'Date de retrait du diplôme', 'Observation'],
                ['M-1', 'Licence', 'GAE', null, null, 'Achevé', null, null, null, null],
            ],
            'Stages' => [['Matricule', 'Structure', 'Lieu', 'Durée', 'Début', 'Fin'], ['M-1', 'ONEA', null, null, null, null]],
        ];

        $this->actingAs($admin)->post(route('gestion.etudiants.import-suivi'), ['fichier' => $this->classeur($onglets)]);
        $this->actingAs($admin)->post(route('gestion.etudiants.import-suivi'), ['fichier' => $this->classeur($onglets)])
            ->assertSessionHas('resultatImportSuivi', fn ($r) => $r['resultat']['parcours_crees'] === 0 && $r['resultat']['stages_crees'] === 0
                && $r['resultat']['etudiants_inchanges'] === 1 && $r['resultat']['parcours_inchanges'] === 1 && $r['resultat']['stages_inchanges'] === 1);

        $etudiant->refresh();
        $this->assertSame('ZONGO', $etudiant->nom);
        $this->assertSame('76 11 11 11', $etudiant->telephone);
        $this->assertSame('Burkinabè', $etudiant->nationalite);
        $this->assertSame(2019, $etudiant->annee_entree);
        $this->assertSame(1, $etudiant->parcours()->count());
        $this->assertSame(1, $etudiant->stages()->count());
        $this->assertSame(1, Etudiant::query()->count());
    }

    public function test_un_matricule_dans_la_corbeille_nest_pas_restaure(): void
    {
        $admin = User::factory()->admin()->create();
        Etudiant::factory()->create(['matricule' => 'M-2'])->delete();

        $this->actingAs($admin)->post(route('gestion.etudiants.import-suivi'), ['fichier' => $this->classeur([
            'Etudiants' => [$this->entetesEtudiants(), ['M-2', 'X', 'Y']],
        ])])->assertSessionHas('resultatImportSuivi', fn ($r) => $r['resultat']['etudiants_crees'] === 0 && count($r['erreurs']) === 1);

        $this->assertSame(1, Etudiant::onlyTrashed()->count());
        $this->assertSame(0, Etudiant::query()->count());
    }

    public function test_limport_exige_le_droit_de_creation(): void
    {
        \App\Models\Role::query()->create([
            'slug' => 'etudiants_lecture_import',
            'name' => 'Lecture',
            'permissions' => ['etudiants' => ['view' => true, 'create' => false]],
        ]);
        $utilisateur = User::factory()->create(['role' => 'etudiants_lecture_import']);

        $this->actingAs($utilisateur)->post(route('gestion.etudiants.import-suivi'), ['fichier' => $this->classeur(['Etudiants' => [['Matricule']]])])
            ->assertForbidden();
    }

    public function test_apercu_puis_confirmation(): void
    {
        $admin = User::factory()->admin()->create();
        Filiere::factory()->create(['code' => 'GAE']);
        $fichier = $this->classeur([
            'Etudiants' => [$this->entetesEtudiants(), ['A-1', 'OUEDRAOGO', 'Paul', 'M']],
            'Parcours' => [
                ['Matricule', 'Diplôme', 'Filière', 'Année de début', 'Année de fin', 'Statut', 'Diplôme obtenu', 'Date de soutenance', 'Date de retrait du diplôme', 'Observation'],
                ['A-1', 'Licence', 'GAE', null, null, 'Achevé', null, null, null, null],
                ['A-1', 'Bidule', 'GAE', null, null, 'Achevé', null, null, null, null],
            ],
        ]);

        $reponse = $this->actingAs($admin)->post(route('gestion.etudiants.import-suivi.envoyer'), ['fichier' => $fichier]);
        $reponse->assertRedirect();
        $this->assertSame(0, Etudiant::query()->count(), "L'aperçu n'enregistre rien.");

        $adresse = $reponse->headers->get('Location');
        $jeton = basename(parse_url($adresse, PHP_URL_PATH));

        $this->actingAs($admin)->get($adresse)
            ->assertOk()
            ->assertSee("Aperçu de l'import du suivi")
            ->assertSee('OUEDRAOGO Paul')
            ->assertSee('Licence GAE')
            ->assertSee('Bidule')
            ->assertViewHas('rapport', fn ($r) => $r['resultat']['etudiants_crees'] === 1 && $r['resultat']['parcours_crees'] === 1 && count($r['erreurs']) === 1);

        $this->actingAs($admin)->post(route('gestion.etudiants.import-suivi.confirmer', $jeton))
            ->assertRedirect(route('gestion.etudiants.import.formulaire').'#rapport-suivi');

        $this->assertSame(1, Etudiant::query()->count());
        $this->actingAs($admin)->get($adresse)->assertNotFound();
    }

    public function test_apercu_annule(): void
    {
        $admin = User::factory()->admin()->create();
        $reponse = $this->actingAs($admin)->post(route('gestion.etudiants.import-suivi.envoyer'), ['fichier' => $this->classeur([
            'Etudiants' => [$this->entetesEtudiants(), ['A-2', 'ZONGO', 'Awa']],
        ])]);
        $jeton = basename(parse_url($reponse->headers->get('Location'), PHP_URL_PATH));

        $this->actingAs($admin)->post(route('gestion.etudiants.import-suivi.annuler', $jeton))->assertRedirect();
        $this->assertSame(0, Etudiant::query()->count());
        $this->actingAs($admin)->get(route('gestion.etudiants.import-suivi.apercu', $jeton))->assertNotFound();
    }

    public function test_une_soutenance_passe_un_parcours_en_cours_a_acheve(): void
    {
        $admin = User::factory()->admin()->create();
        $filiere = Filiere::factory()->create(['code' => 'GAE']);
        $etudiant = Etudiant::factory()->create(['matricule' => 'M-2', 'nom' => 'OUEDRAOGO', 'prenoms' => 'Julie']);
        $parcours = $etudiant->parcours()->create(['diplome' => 'licence', 'filiere_id' => $filiere->id, 'statut' => 'en_cours', 'observation' => 'Saisie manuelle']);
        $entetes = ['Matricule', 'Diplôme', 'Filière', 'Année de début', 'Année de fin', 'Statut', 'Diplôme obtenu', 'Date de soutenance', 'Date de retrait du diplôme', 'Observation'];

        $this->actingAs($admin)->post(route('gestion.etudiants.import-suivi'), ['fichier' => $this->classeur([
            'Parcours' => [$entetes, ['M-2', 'Licence', 'GAE', null, null, 'Achevé', null, '15/07/2024', null, 'Mémoire : test']],
        ])])->assertSessionHas('resultatImportSuivi', fn ($r) => $r['resultat']['parcours_completes'] === 1);

        $parcours->refresh();
        $this->assertSame('acheve', $parcours->statut);
        $this->assertSame('2024-07-15', $parcours->date_soutenance->toDateString());
        $this->assertSame('Saisie manuelle', $parcours->observation);

        // Un fichier sans statut ne touche pas à un parcours achevé ni n'en recrée un.
        $this->actingAs($admin)->post(route('gestion.etudiants.import-suivi'), ['fichier' => $this->classeur([
            'Parcours' => [$entetes, ['M-2', 'Licence', 'GAE', null, null, 'En cours', null, null, null, null]],
        ])]);
        $this->assertSame('acheve', $parcours->fresh()->statut);
        $this->assertSame(1, $etudiant->parcours()->count());
    }
}
