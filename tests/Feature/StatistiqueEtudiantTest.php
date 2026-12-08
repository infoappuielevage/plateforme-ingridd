<?php

namespace Tests\Feature;

use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Statistiques des étudiants (07/12/2026). */
class StatistiqueEtudiantTest extends TestCase
{
    use RefreshDatabase;

    protected function jeuDeDonnees(): Filiere
    {
        $gae = Filiere::factory()->create(['code' => 'GAE', 'libelle' => 'Gestion des Aspects Environnementaux']);
        $a = Etudiant::factory()->create(['sexe' => 'F', 'annee_entree' => 2018, 'situation_actuelle' => 'emploi', 'employeur_actuel' => 'SONABEL']);
        $a->parcours()->create(['diplome' => 'licence', 'filiere_id' => $gae->id, 'statut' => 'acheve', 'date_soutenance' => '2021-07-15']);
        $a->stages()->create(['structure' => 'SOFITEX']);
        $b = Etudiant::factory()->create(['sexe' => 'M', 'annee_entree' => 2020, 'situation_actuelle' => 'recherche']);
        $b->parcours()->create(['diplome' => 'master', 'statut' => 'abandon']);
        Etudiant::factory()->create(['sexe' => 'M', 'annee_entree' => 2020, 'situation_actuelle' => 'emploi', 'employeur_actuel' => 'Sonabel ']);

        return $gae;
    }

    public function test_lecran_affiche_les_chiffres(): void
    {
        $this->jeuDeDonnees();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.statistiques-etudiants.index'))
            ->assertOk()
            ->assertSee('Statistiques des étudiants')
            ->assertViewHas('kpis', fn ($k) => $k[0]['valeur'] === 3 && $k[2]['valeur'] === 1 && $k[3]['valeur'] === '50 %' && $k[4]['valeur'] === '66.7 %')
            ->assertViewHas('blocs', fn ($b) => $b[0]['total'] === 3 && $b[0]['parts'][2]['nombre'] === 0 && $b[1]['parts'][0]['pourcent'] == 50 && $b[3]['parts'][0]['nombre'] === 1)
            ->assertViewHas('employeurs', fn ($e) => $e->count() === 1 && $e->first() === 2)
            ->assertViewHas('diplomesParAnnee', fn ($d) => $d->get(2021) === 1)
            ->assertSee('SOFITEX');
    }

    public function test_les_filtres_sappliquent(): void
    {
        $gae = $this->jeuDeDonnees();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.statistiques-etudiants.index', ['filiere_id' => $gae->id]))
            ->assertOk()->assertViewHas('kpis', fn ($k) => $k[0]['valeur'] === 1 && $k[1]['valeur'] === 1);

        $this->actingAs($admin)->get(route('gestion.statistiques-etudiants.index', ['annee_entree' => 2020, 'sexe' => 'M']))
            ->assertOk()->assertViewHas('kpis', fn ($k) => $k[0]['valeur'] === 2);
    }

    public function test_lexport_excel_fonctionne(): void
    {
        $this->jeuDeDonnees();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.statistiques-etudiants.export'))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_reserve_a_qui_voit_les_dossiers_etudiants(): void
    {
        Role::query()->create(['slug' => 'sans_etudiants_stats', 'name' => 'Sans', 'permissions' => ['etudiants' => ['view' => false]]]);
        $utilisateur = User::factory()->create(['role' => 'sans_etudiants_stats']);

        $this->actingAs($utilisateur)->get(route('gestion.statistiques-etudiants.index'))->assertForbidden();
    }

    public function test_le_tableau_de_bord_resume_le_suivi(): void
    {
        $this->jeuDeDonnees();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.dashboard'))
            ->assertOk()
            ->assertSee('Suivi des étudiants')
            ->assertSee('Voir toutes les statistiques')
            ->assertViewHas('suiviEtudiants', fn ($s) => $s[1]['valeur'] === '1' && $s[3]['valeur'] === '67 %');
    }

    public function test_le_tableau_de_bord_masque_le_suivi_sans_etudiant(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.dashboard'))
            ->assertOk()
            ->assertViewHas('suiviEtudiants', fn ($s) => $s === null);
    }
}
