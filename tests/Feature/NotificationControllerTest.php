<?php

namespace Tests\Feature;

use App\Models\Enseignant;
use App\Models\User;
use App\Notifications\AnnonceAdministrateurNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cloche de notifications (voir layouts/gestion.blade.php) et "Mes
 * notifications" (App\Http\Controllers\NotificationController) — demande
 * explicite du client. Chacun ne gère que SES PROPRES notifications : voir
 * test_un_utilisateur_ne_peut_pas_marquer_comme_lue_la_notification_dun_autre.
 */
class NotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_page_mes_notifications_affiche_les_notifications_de_lutilisateur_connecte(): void
    {
        $utilisateur = User::factory()->create();
        $utilisateur->notify(new AnnonceAdministrateurNotification('Bienvenue', 'Ceci est un test.'));

        $this->actingAs($utilisateur)
            ->get(route('gestion.notifications.index'))
            ->assertOk()
            ->assertSee('Bienvenue')
            ->assertSee('Ceci est un test.');
    }

    public function test_un_utilisateur_ne_voit_pas_les_notifications_dun_autre(): void
    {
        $utilisateur = User::factory()->create();
        $autre = User::factory()->create();
        $autre->notify(new AnnonceAdministrateurNotification('Message privé', 'Pas pour vous.'));

        $this->actingAs($utilisateur)
            ->get(route('gestion.notifications.index'))
            ->assertOk()
            ->assertDontSee('Message privé');
    }

    public function test_marquer_une_notification_comme_lue(): void
    {
        $utilisateur = User::factory()->create();
        $utilisateur->notify(new AnnonceAdministrateurNotification('Titre', 'Message'));
        $notification = $utilisateur->notifications()->firstOrFail();

        $this->assertNull($notification->read_at);

        $this->actingAs($utilisateur)
            ->post(route('gestion.notifications.marquer-comme-lue', $notification->id))
            ->assertRedirect();

        $this->assertNotNull($notification->fresh()->read_at);
    }

    /** Même un administrateur ne doit jamais pouvoir marquer comme lue la notification d'un autre compte depuis cet écran. */
    public function test_un_utilisateur_ne_peut_pas_marquer_comme_lue_la_notification_dun_autre(): void
    {
        $admin = User::factory()->admin()->create();
        $autre = User::factory()->create();
        $autre->notify(new AnnonceAdministrateurNotification('Titre', 'Message'));
        $notification = $autre->notifications()->firstOrFail();

        $this->actingAs($admin)
            ->post(route('gestion.notifications.marquer-comme-lue', $notification->id))
            ->assertForbidden();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_tout_marquer_comme_lu(): void
    {
        $utilisateur = User::factory()->create();
        $utilisateur->notify(new AnnonceAdministrateurNotification('Un', 'Message'));
        $utilisateur->notify(new AnnonceAdministrateurNotification('Deux', 'Message'));

        $this->assertSame(2, $utilisateur->unreadNotifications()->count());

        $this->actingAs($utilisateur)
            ->post(route('gestion.notifications.tout-marquer-comme-lu'))
            ->assertRedirect();

        $this->assertSame(0, $utilisateur->unreadNotifications()->count());
    }

    /**
     * Cloche de la barre de navigation — voir layouts/gestion.blade.php,
     * visible sur n'importe quelle page de l'espace de gestion, pas
     * seulement "Mes notifications". La pastille (#notifications-badge-
     * nonlues) est TOUJOURS présente dans le DOM, même à 0 (juste masquée
     * par la classe "d-none") : le script de sondage sitewide en bas du
     * layout doit pouvoir la faire réapparaître sans recharger la page,
     * même raisonnement que #messagerie-badge-nonlus dans la sidebar — d'où
     * l'extraction de la classe réellement rendue plutôt qu'un simple
     * assertSee/assertDontSee sur un fragment fixe de HTML.
     */
    public function test_la_cloche_affiche_le_nombre_de_notifications_non_lues_et_leur_contenu(): void
    {
        $utilisateur = User::factory()->create();
        $utilisateur->notify(new AnnonceAdministrateurNotification('Annonce test', 'Un message.'));

        $reponse = $this->actingAs($utilisateur)->get(route('gestion.dashboard'));

        $reponse->assertOk()
            ->assertSee('Annonce test')
            ->assertSee('id="notifications-badge-nonlues">1</span>', false);

        $this->assertStringNotContainsString('d-none', $this->classeDeLaPastille($reponse->getContent()));
    }

    /** Sans notification non lue, la pastille reste dans le DOM mais masquée ("d-none") — pas de "0" confus dans le coin de l'icône. */
    public function test_la_pastille_de_la_cloche_est_masquee_sans_notification_non_lue(): void
    {
        $utilisateur = User::factory()->create();

        $reponse = $this->actingAs($utilisateur)->get(route('gestion.dashboard'));

        $reponse->assertOk();
        $this->assertStringContainsString('d-none', $this->classeDeLaPastille($reponse->getContent()));
    }

    /** Sondé par le script sitewide (voir layouts/gestion.blade.php) pour tenir la pastille à jour et déclencher le son de notification. */
    public function test_lendpoint_nombre_de_notifications_non_lues_renvoie_le_compte(): void
    {
        $utilisateur = User::factory()->create();
        $utilisateur->notify(new AnnonceAdministrateurNotification('Un', 'Message'));
        $utilisateur->notify(new AnnonceAdministrateurNotification('Deux', 'Message'));

        $this->actingAs($utilisateur)
            ->getJson(route('gestion.notifications.nombre-non-lues'))
            ->assertOk()
            ->assertJson(['nombre' => 2]);
    }

    /** Comme le reste de l'écran "Mes notifications" : chacun ne voit que SON propre compte, jamais celui d'un autre. */
    public function test_lendpoint_nombre_de_notifications_non_lues_est_propre_a_chaque_utilisateur(): void
    {
        $utilisateur = User::factory()->create();
        $autre = User::factory()->create();
        $autre->notify(new AnnonceAdministrateurNotification('Pas pour vous', 'Message'));

        $this->actingAs($utilisateur)
            ->getJson(route('gestion.notifications.nombre-non-lues'))
            ->assertOk()
            ->assertJson(['nombre' => 0]);
    }

    /** Bouton son (voir le docblock de layouts/gestion.blade.php) — présent sur toute page de l'espace de gestion, pas seulement "Mes notifications". */
    public function test_le_bouton_son_des_notifications_est_present_dans_la_barre_du_haut(): void
    {
        $utilisateur = User::factory()->create();

        $this->actingAs($utilisateur)
            ->get(route('gestion.dashboard'))
            ->assertOk()
            ->assertSee('id="sonNotifToggle"', false);
    }

    /**
     * NotificationController::index() est partagé SANS DUPLICATION entre
     * `gestion.notifications.*` et `portail.notifications.*` (voir son
     * docblock) — ce test couvre spécifiquement le second cas (espace
     * enseignant, demande explicite du client "le tableau de bord
     * enseignant n'est pas assez riche"), pendant du premier déjà couvert
     * par test_la_page_mes_notifications_affiche_les_notifications_de_lutilisateur_connecte.
     */
    public function test_la_page_mes_notifications_du_portail_enseignant_affiche_les_notifications_et_le_bon_layout(): void
    {
        $compte = User::factory()->enseignant()->create();
        Enseignant::factory()->create(['user_id' => $compte->id]);
        $compte->notify(new AnnonceAdministrateurNotification('Bienvenue enseignant', 'Ceci est un test.'));

        $this->actingAs($compte)
            ->get(route('portail.notifications.index'))
            ->assertOk()
            ->assertSee('Bienvenue enseignant')
            ->assertSee('Ceci est un test.')
            // Layout dédié de l'espace enseignant (voir layouts/portail.blade.php) — pas la sidebar de layouts/gestion.blade.php.
            ->assertSee('Mon espace');
    }

    /** Marquer comme lu depuis la cloche/l'écran du portail enseignant — même route partagée, même contrôle de propriété que gestion.notifications.*. */
    public function test_marquer_une_notification_comme_lue_depuis_le_portail_enseignant(): void
    {
        $compte = User::factory()->enseignant()->create();
        Enseignant::factory()->create(['user_id' => $compte->id]);
        $compte->notify(new AnnonceAdministrateurNotification('Titre', 'Message'));
        $notification = $compte->notifications()->firstOrFail();

        $this->actingAs($compte)
            ->post(route('portail.notifications.marquer-comme-lue', $notification->id))
            ->assertRedirect();

        $this->assertNotNull($notification->fresh()->read_at);
    }

    /** Sondé par le script de la cloche dans layouts/portail.blade.php — même logique que le sondage de l'espace de gestion. */
    public function test_lendpoint_nombre_de_notifications_non_lues_fonctionne_aussi_depuis_le_portail_enseignant(): void
    {
        $compte = User::factory()->enseignant()->create();
        Enseignant::factory()->create(['user_id' => $compte->id]);
        $compte->notify(new AnnonceAdministrateurNotification('Un', 'Message'));

        $this->actingAs($compte)
            ->getJson(route('portail.notifications.nombre-non-lues'))
            ->assertOk()
            ->assertJson(['nombre' => 1]);
    }

    /** Extrait la classe CSS réellement rendue pour la pastille de la cloche, pour vérifier sa visibilité sans dépendre des espaces exacts autour de "notif-dot". */
    private function classeDeLaPastille(string $html): string
    {
        preg_match('/<span class="([^"]*)" id="notifications-badge-nonlues">/', $html, $correspondance);

        $this->assertNotEmpty($correspondance, 'Pastille #notifications-badge-nonlues introuvable dans la page.');

        return $correspondance[1];
    }
}
