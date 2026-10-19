<?php

namespace Tests\Feature;

use App\Models\Personnel;
use App\Models\PersonnelFichier;
use App\Models\Role;
use App\Models\User;
use App\Notifications\DossierRhIncompletNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Alerte "dossier RH incomplet" déclenchée à la connexion (demande
 * explicite du client : "envoyer une alerte à l'utilisateur si son dossier
 * n'est pas complet", "Affichage à la connexion (recommandé)") — voir
 * App\Support\AlerteDossierRh et App\Listeners\JournaliserActiviteConnexion.
 */
class AlerteDossierRhTest extends TestCase
{
    use RefreshDatabase;

    protected function connecter(User $utilisateur, string $motDePasse = 'MotDePasse123'): void
    {
        $this->post(route('gestion.connexion.soumettre'), [
            'email' => $utilisateur->email,
            'password' => $motDePasse,
        ]);
    }

    public function test_la_connexion_avec_un_dossier_incomplet_alerte_le_proprietaire_et_ladministrateur(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $compte = User::factory()->create(['role' => 'consultation', 'password' => bcrypt('MotDePasse123')]);
        $personnel = Personnel::factory()->create(['user_id' => $compte->id]);
        PersonnelFichier::factory()->for($personnel)->create(['document_id' => null]);

        $this->connecter($compte);

        Notification::assertSentTo($compte, DossierRhIncompletNotification::class);
        Notification::assertSentTo($admin, DossierRhIncompletNotification::class);
    }

    public function test_la_connexion_avec_un_dossier_complet_nalerte_personne(): void
    {
        Notification::fake();

        User::factory()->admin()->create();
        $compte = User::factory()->create(['role' => 'consultation', 'password' => bcrypt('MotDePasse123')]);
        $personnel = Personnel::factory()->create(['user_id' => $compte->id]);
        PersonnelFichier::factory()->for($personnel)->create(['document_id' => \App\Models\Document::factory()->create()->id]);

        $this->connecter($compte);

        Notification::assertNotSentTo($compte, DossierRhIncompletNotification::class);
    }

    /**
     * Demande explicite du client : "intégrer également dans les rôles et
     * permissions" — un rôle personnalisé avec le droit "Voir" sur
     * "alertes_rh" doit recevoir l'alerte, un rôle sans ce droit ne doit pas
     * la recevoir (même si "admin" la reçoit toujours, voir le test
     * ci-dessus).
     */
    public function test_seuls_admin_et_les_roles_ayant_le_droit_alertes_rh_recoivent_lalerte(): void
    {
        Notification::fake();

        $roleAvecDroit = Role::query()->create([
            'slug' => 'secretariat',
            'name' => 'Secrétariat',
            'permissions' => ['alertes_rh' => ['view' => true]],
        ]);
        $roleSansDroit = Role::query()->create([
            'slug' => 'consultation',
            'name' => 'Consultation',
            'permissions' => [],
        ]);

        $destinataireAvecDroit = User::factory()->create(['role' => $roleAvecDroit->slug]);
        $destinataireSansDroit = User::factory()->create(['role' => $roleSansDroit->slug]);

        $compte = User::factory()->create(['role' => 'gestionnaire', 'password' => bcrypt('MotDePasse123')]);
        $personnel = Personnel::factory()->create(['user_id' => $compte->id]);
        PersonnelFichier::factory()->for($personnel)->create(['document_id' => null]);

        $this->connecter($compte);

        Notification::assertSentTo($destinataireAvecDroit, DossierRhIncompletNotification::class);
        Notification::assertNotSentTo($destinataireSansDroit, DossierRhIncompletNotification::class);
    }

    /**
     * Dédoublonnage (voir le docblock de
     * App\Support\AlerteDossierRh::verifierEtNotifier()) : ne pas renvoyer
     * l'alerte à chaque connexion tant que la précédente n'a pas été lue.
     */
    public function test_la_meme_alerte_nest_pas_renvoyee_a_chaque_connexion(): void
    {
        $admin = User::factory()->admin()->create();
        $compte = User::factory()->create(['role' => 'consultation', 'password' => bcrypt('MotDePasse123')]);
        $personnel = Personnel::factory()->create(['user_id' => $compte->id]);
        PersonnelFichier::factory()->for($personnel)->create(['document_id' => null]);

        $this->connecter($compte);
        $this->post(route('gestion.deconnexion'));
        $this->connecter($admin);
        $this->post(route('gestion.deconnexion'));
        $this->connecter($compte);

        $this->assertSame(
            1,
            $admin->notifications()->where('type', DossierRhIncompletNotification::class)->count()
        );
    }
}
