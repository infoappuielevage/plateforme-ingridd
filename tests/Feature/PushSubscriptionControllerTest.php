<?php

namespace Tests\Feature;

use App\Models\Enseignant;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App\Http\Controllers\PushSubscriptionController — abonnement/désabonnement
 * "Web Push" (demande explicite du client, "intégrer des notifications
 * push"). Vérifie surtout que la route est bien joignable par les DEUX
 * publics (gestion ET portail enseignant, voir le docblock de routes/web.php).
 */
class PushSubscriptionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function donneesAbonnement(string $endpoint = 'https://push.exemple.test/abonnement-1'): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => 'clePublique', 'auth' => 'jetonAuth'],
            'navigateur' => 'Chrome/Test',
        ];
    }

    public function test_un_utilisateur_de_gestion_peut_sabonner(): void
    {
        $utilisateur = User::factory()->create(['role' => 'consultation']);

        $this->actingAs($utilisateur)
            ->postJson(route('notifications-push.abonner'), $this->donneesAbonnement())
            ->assertOk();

        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $utilisateur->id,
            'endpoint' => 'https://push.exemple.test/abonnement-1',
        ]);
    }

    /** Un même abonnement renvoyé deux fois (même navigateur qui se réabonne) ne doit pas créer de doublon. */
    public function test_reabonner_le_meme_endpoint_ne_cree_pas_de_doublon(): void
    {
        $utilisateur = User::factory()->create(['role' => 'consultation']);

        $this->actingAs($utilisateur)->postJson(route('notifications-push.abonner'), $this->donneesAbonnement())->assertOk();
        $this->actingAs($utilisateur)->postJson(route('notifications-push.abonner'), $this->donneesAbonnement())->assertOk();

        $this->assertSame(1, PushSubscription::where('user_id', $utilisateur->id)->count());
    }

    public function test_un_utilisateur_peut_se_desabonner(): void
    {
        $utilisateur = User::factory()->create(['role' => 'consultation']);
        $this->actingAs($utilisateur)->postJson(route('notifications-push.abonner'), $this->donneesAbonnement())->assertOk();

        $this->actingAs($utilisateur)
            ->postJson(route('notifications-push.desabonner'), ['endpoint' => 'https://push.exemple.test/abonnement-1'])
            ->assertOk();

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    /**
     * Demande implicite (même principe que la route partagée
     * "documents.telecharger") : un compte "enseignant", bloqué sur toutes
     * les routes `gestion.*`, doit malgré tout pouvoir s'abonner depuis son
     * propre espace restreint.
     */
    public function test_un_compte_enseignant_peut_aussi_sabonner(): void
    {
        $compte = User::factory()->enseignant()->create();
        Enseignant::factory()->create(['user_id' => $compte->id]);

        $this->actingAs($compte)
            ->postJson(route('notifications-push.abonner'), $this->donneesAbonnement())
            ->assertOk();

        $this->assertDatabaseHas('push_subscriptions', ['user_id' => $compte->id]);
    }
}
