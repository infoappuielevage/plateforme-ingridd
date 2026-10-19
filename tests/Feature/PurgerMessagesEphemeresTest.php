<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Parametre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App\Console\Commands\PurgerMessagesEphemeres — purge automatique des
 * messages de la messagerie ("messages éphémères", voir Administration >
 * Paramètres > Messagerie). MÊME PRINCIPE que
 * tests/Feature/PurgerCorbeillesTest.php : réglage désactivé par défaut,
 * filtre par ancienneté (`created_at`), et la même transformation que
 * MessagerieController::supprimerMessage() (contenu/titre vidés,
 * `supprime_le` renseigné — jamais la ligne supprimée).
 */
class PurgerMessagesEphemeresTest extends TestCase
{
    use RefreshDatabase;

    /** Réglage par défaut (purge_messagerie_jours NULL) : aucun message n'est jamais purgé tant que l'administrateur ne l'a pas explicitement activé. */
    public function test_ne_fait_rien_si_la_purge_automatique_est_desactivee(): void
    {
        $utilisateur = User::factory()->create();
        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $message = $conversation->messages()->create(['auteur_id' => $utilisateur->id, 'contenu' => 'Très ancien message.']);
        $message->forceFill(['created_at' => now()->subYears(2)])->saveQuietly();

        $this->artisan('ingridd:purger-messages-ephemeres')->assertSuccessful();

        $this->assertNull($message->fresh()->supprime_le);
        $this->assertSame('Très ancien message.', $message->fresh()->contenu);
    }

    /** Une fois le réglage activé : un message plus ancien que le seuil est "supprimé" (texte de substitution), un message plus récent est épargné. */
    public function test_purge_les_messages_plus_anciens_que_le_seuil(): void
    {
        Parametre::actuel()->fill(['purge_messagerie_jours' => 7])->save();

        $utilisateur = User::factory()->create();
        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);

        $messageAncien = $conversation->messages()->create(['auteur_id' => $utilisateur->id, 'titre' => 'Objet', 'contenu' => 'Ancien.']);
        $messageAncien->forceFill(['created_at' => now()->subDays(10)])->saveQuietly();

        $messageRecent = $conversation->messages()->create(['auteur_id' => $utilisateur->id, 'contenu' => 'Récent.']);
        $messageRecent->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();

        $this->artisan('ingridd:purger-messages-ephemeres')->assertSuccessful();

        $messageAncien->refresh();
        $this->assertNotNull($messageAncien->supprime_le);
        $this->assertSame('', $messageAncien->contenu);
        $this->assertNull($messageAncien->titre);

        $messageRecent->refresh();
        $this->assertNull($messageRecent->supprime_le);
        $this->assertSame('Récent.', $messageRecent->contenu);
    }

    /** Un message déjà supprimé (manuellement ou par une purge précédente) n'est jamais touché deux fois. */
    public function test_un_message_deja_supprime_nest_pas_retouche(): void
    {
        Parametre::actuel()->fill(['purge_messagerie_jours' => 7])->save();

        $utilisateur = User::factory()->create();
        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $message = $conversation->messages()->create(['auteur_id' => $utilisateur->id, 'contenu' => '']);
        $dateSuppressionManuelle = now()->subDay();
        $message->forceFill(['created_at' => now()->subDays(30), 'supprime_le' => $dateSuppressionManuelle])->saveQuietly();

        $this->artisan('ingridd:purger-messages-ephemeres')->assertSuccessful();

        $this->assertEquals($dateSuppressionManuelle->timestamp, $message->fresh()->supprime_le->timestamp);
    }
}
