<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Administration > Messagerie (App\Http\Controllers\MessagerieController) —
 * remplace l'ancien écran "Annonces" (demande explicite du client : "améliore
 * la gestion des annonces pour que ça soit comme une messagerie"). Voir le
 * docblock du contrôleur et de App\Models\Conversation pour le fonctionnement
 * complet (boîte de réception partagée entre administrateurs, une
 * conversation par utilisateur non-admin, lui seul peut y répondre).
 */
class MessagerieControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_non_admin_ne_peut_pas_acceder_a_lecran_nouveau_message(): void
    {
        $utilisateur = User::factory()->create();

        $this->actingAs($utilisateur)->get(route('gestion.messagerie.nouveau'))->assertForbidden();
    }

    public function test_un_non_admin_ne_peut_pas_envoyer_un_nouveau_message(): void
    {
        $utilisateur = User::factory()->create();

        $this->actingAs($utilisateur)
            ->post(route('gestion.messagerie.envoyer-nouveau'), [
                'destinataire_type' => 'tous',
                'titre' => 'Titre',
                'message' => 'Message',
            ])
            ->assertForbidden();
    }

    public function test_un_message_a_tout_le_monde_cree_une_conversation_par_utilisateur(): void
    {
        $admin = User::factory()->admin()->create();
        $autres = User::factory()->count(3)->create();

        $this->actingAs($admin)
            ->post(route('gestion.messagerie.envoyer-nouveau'), [
                'destinataire_type' => 'tous',
                'titre' => 'Maintenance prévue',
                'message' => 'La plateforme sera indisponible dimanche de 2h à 4h.',
            ])
            ->assertRedirect(route('gestion.messagerie.index'));

        $this->assertSame(4, Conversation::query()->count());

        // Admin inclus (4 comptes au total) : "tout le monde" ne doit exclure personne.
        foreach ($autres->push($admin) as $destinataire) {
            $conversation = Conversation::query()->where('utilisateur_id', $destinataire->id)->firstOrFail();

            $this->assertSame(1, $conversation->messages()->count());
            $this->assertSame('Maintenance prévue', $conversation->messages()->first()->titre);
            $this->assertSame(1, $destinataire->notifications()->count());
        }
    }

    public function test_un_message_a_un_role_ne_cree_une_conversation_que_pour_ce_role(): void
    {
        $admin = User::factory()->admin()->create();

        Role::query()->create([
            'slug' => 'secretariat_messagerie',
            'name' => 'Secrétariat',
            'permissions' => [],
        ]);
        $membreSecretariat = User::factory()->create(['role' => 'secretariat_messagerie']);
        $membreAutreRole = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.messagerie.envoyer-nouveau'), [
                'destinataire_type' => 'role',
                'role' => 'secretariat_messagerie',
                'titre' => 'Pour le secrétariat',
                'message' => 'Message ciblé.',
            ])
            ->assertRedirect(route('gestion.messagerie.index'));

        $this->assertNotNull(Conversation::query()->where('utilisateur_id', $membreSecretariat->id)->first());
        $this->assertNull(Conversation::query()->where('utilisateur_id', $membreAutreRole->id)->first());
    }

    public function test_un_message_a_un_utilisateur_precis_ne_cree_une_conversation_que_pour_lui(): void
    {
        $admin = User::factory()->admin()->create();
        $destinataire = User::factory()->create();
        $autre = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('gestion.messagerie.envoyer-nouveau'), [
                'destinataire_type' => 'utilisateur',
                'utilisateur_id' => $destinataire->id,
                'titre' => 'Message personnel',
                'message' => 'Juste pour vous.',
            ])
            ->assertRedirect(route('gestion.messagerie.index'));

        $this->assertNotNull(Conversation::query()->where('utilisateur_id', $destinataire->id)->first());
        $this->assertNull(Conversation::query()->where('utilisateur_id', $autre->id)->first());
    }

    public function test_le_role_est_obligatoire_quand_le_destinataire_est_un_role(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.messagerie.envoyer-nouveau'), [
                'destinataire_type' => 'role',
                'titre' => 'Titre',
                'message' => 'Message',
            ])
            ->assertSessionHasErrors('role');
    }

    public function test_lutilisateur_est_obligatoire_quand_le_destinataire_est_un_utilisateur_precis(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.messagerie.envoyer-nouveau'), [
                'destinataire_type' => 'utilisateur',
                'titre' => 'Titre',
                'message' => 'Message',
            ])
            ->assertSessionHasErrors('utilisateur_id');
    }

    public function test_un_second_message_au_meme_utilisateur_poursuit_la_meme_conversation(): void
    {
        $admin = User::factory()->admin()->create();
        $destinataire = User::factory()->create();

        $this->actingAs($admin)->post(route('gestion.messagerie.envoyer-nouveau'), [
            'destinataire_type' => 'utilisateur',
            'utilisateur_id' => $destinataire->id,
            'titre' => 'Premier message',
            'message' => 'Bonjour.',
        ]);

        $this->actingAs($admin)->post(route('gestion.messagerie.envoyer-nouveau'), [
            'destinataire_type' => 'utilisateur',
            'utilisateur_id' => $destinataire->id,
            'titre' => 'Second message',
            'message' => 'Un rappel.',
        ]);

        $this->assertSame(1, Conversation::query()->where('utilisateur_id', $destinataire->id)->count());
        $this->assertSame(2, Conversation::query()->where('utilisateur_id', $destinataire->id)->first()->messages()->count());
    }

    public function test_un_utilisateur_peut_consulter_et_repondre_a_sa_propre_conversation(): void
    {
        $admin = User::factory()->admin()->create();
        $utilisateur = User::factory()->create();

        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $conversation->messages()->create(['auteur_id' => $admin->id, 'titre' => 'Bienvenue', 'contenu' => 'Bonjour.']);
        $conversation->update(['dernier_message_a' => now()]);

        $this->actingAs($utilisateur)
            ->get(route('gestion.messagerie.afficher', $conversation))
            ->assertOk()
            ->assertSee('Bonjour.');

        $this->actingAs($utilisateur)
            ->post(route('gestion.messagerie.repondre', $conversation), ['contenu' => 'Merci, bien reçu.'])
            ->assertRedirect(route('gestion.messagerie.afficher', $conversation));

        $this->assertSame(2, $conversation->messages()->count());
        $this->assertSame('Merci, bien reçu.', $conversation->messages()->latest('id')->first()->contenu);

        // La réponse de l'utilisateur doit prévenir l'administrateur
        // (boîte de réception partagée entre TOUS les administrateurs, voir
        // le docblock du contrôleur).
        $this->assertSame(1, $admin->notifications()->count());
    }

    public function test_un_utilisateur_ne_peut_pas_consulter_la_conversation_dun_autre(): void
    {
        $admin = User::factory()->admin()->create();
        $utilisateur = User::factory()->create();
        $intrus = User::factory()->create();

        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $conversation->messages()->create(['auteur_id' => $admin->id, 'contenu' => 'Privé.']);

        $this->actingAs($intrus)->get(route('gestion.messagerie.afficher', $conversation))->assertForbidden();
        $this->actingAs($intrus)->post(route('gestion.messagerie.repondre', $conversation), ['contenu' => 'Intrusion.'])->assertForbidden();
    }

    public function test_un_administrateur_peut_consulter_et_repondre_a_nimporte_quelle_conversation(): void
    {
        $admin = User::factory()->admin()->create();
        $utilisateur = User::factory()->create();

        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $conversation->messages()->create(['auteur_id' => $utilisateur->id, 'contenu' => 'Question ?']);
        $conversation->update(['dernier_message_a' => now()]);

        $this->actingAs($admin)
            ->get(route('gestion.messagerie.afficher', $conversation))
            ->assertOk()
            ->assertSee('Question ?');

        $this->actingAs($admin)
            ->post(route('gestion.messagerie.repondre', $conversation), ['contenu' => 'Voici la réponse.'])
            ->assertRedirect(route('gestion.messagerie.afficher', $conversation));

        $this->assertSame(1, $utilisateur->notifications()->count());
    }

    public function test_un_utilisateur_sans_conversation_voit_lecran_vide(): void
    {
        $utilisateur = User::factory()->create();

        $this->actingAs($utilisateur)
            ->get(route('gestion.messagerie.index'))
            ->assertOk()
            ->assertSee('Aucune conversation');
    }

    public function test_messages_recents_ne_renvoie_que_les_messages_posterieurs(): void
    {
        $admin = User::factory()->admin()->create();
        $utilisateur = User::factory()->create();

        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $premier = $conversation->messages()->create(['auteur_id' => $admin->id, 'contenu' => 'Ancien message.']);
        $conversation->update(['dernier_message_a' => now()]);

        $reponseInitiale = $this->actingAs($utilisateur)
            ->getJson(route('gestion.messagerie.messages-recents', $conversation).'?apres_id='.$premier->id)
            ->assertOk();

        $this->assertStringNotContainsString('Ancien message.', $reponseInitiale->json('html'));

        $second = $conversation->messages()->create(['auteur_id' => $admin->id, 'contenu' => 'Nouveau message.']);

        $reponse = $this->actingAs($utilisateur)
            ->getJson(route('gestion.messagerie.messages-recents', $conversation).'?apres_id='.$premier->id)
            ->assertOk();

        $reponse->assertJson(['dernier_id' => $second->id]);
        $this->assertStringContainsString('Nouveau message.', $reponse->json('html'));
        $this->assertStringNotContainsString('Ancien message.', $reponse->json('html'));
    }

    public function test_le_nombre_de_non_lus_diminue_apres_consultation(): void
    {
        $admin = User::factory()->admin()->create();
        $utilisateur = User::factory()->create();

        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $conversation->messages()->create(['auteur_id' => $admin->id, 'contenu' => 'Bonjour.']);
        $conversation->update(['dernier_message_a' => now()]);

        $this->actingAs($utilisateur)
            ->getJson(route('gestion.messagerie.nombre-non-lus'))
            ->assertOk()
            ->assertJson(['nombre' => 1]);

        $this->actingAs($utilisateur)->get(route('gestion.messagerie.afficher', $conversation));

        $this->actingAs($utilisateur)
            ->getJson(route('gestion.messagerie.nombre-non-lus'))
            ->assertOk()
            ->assertJson(['nombre' => 0]);
    }

    // --- Suppression d'un message ------------------------------------------
    // Voir App\Http\Controllers\MessagerieController::supprimerMessage() :
    // jamais la ligne supprimée, seulement contenu/titre vidés et
    // `supprime_le` renseigné (voir le docblock de la migration
    // 2026_10_26_000001_add_supprime_le_to_messages_table.php).

    public function test_lauteur_peut_supprimer_son_propre_message(): void
    {
        $utilisateur = User::factory()->create();
        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $message = $conversation->messages()->create(['auteur_id' => $utilisateur->id, 'contenu' => 'Oups, erreur de frappe.']);

        $this->actingAs($utilisateur)
            ->delete(route('gestion.messagerie.message.destroy', ['conversation' => $conversation->id, 'message' => $message->id]))
            ->assertRedirect();

        $message->refresh();
        $this->assertNotNull($message->supprime_le);
        $this->assertSame('', $message->contenu);
    }

    public function test_un_utilisateur_ne_peut_pas_supprimer_le_message_dun_autre(): void
    {
        $admin = User::factory()->admin()->create();
        $utilisateur = User::factory()->create();
        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $message = $conversation->messages()->create(['auteur_id' => $admin->id, 'contenu' => 'Message de l\'administration.']);

        $this->actingAs($utilisateur)
            ->delete(route('gestion.messagerie.message.destroy', ['conversation' => $conversation->id, 'message' => $message->id]))
            ->assertForbidden();

        $this->assertNull($message->fresh()->supprime_le);
    }

    /** Boîte de réception partagée (voir le docblock du contrôleur) : un admin peut supprimer n'importe quel message, même celui écrit par l'utilisateur ou par un autre admin. */
    public function test_un_admin_peut_supprimer_nimporte_quel_message(): void
    {
        $admin = User::factory()->admin()->create();
        $utilisateur = User::factory()->create();
        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $message = $conversation->messages()->create(['auteur_id' => $utilisateur->id, 'contenu' => 'Question.']);

        $this->actingAs($admin)
            ->delete(route('gestion.messagerie.message.destroy', ['conversation' => $conversation->id, 'message' => $message->id]))
            ->assertRedirect();

        $this->assertNotNull($message->fresh()->supprime_le);
    }

    /** Lien trafiqué : un message d'une autre conversation ne peut jamais être atteint via l'URL d'une conversation différente. */
    public function test_un_message_dune_autre_conversation_ne_peut_pas_etre_supprime(): void
    {
        $admin = User::factory()->admin()->create();
        $utilisateurA = User::factory()->create();
        $utilisateurB = User::factory()->create();
        $conversationA = Conversation::query()->create(['utilisateur_id' => $utilisateurA->id]);
        $conversationB = Conversation::query()->create(['utilisateur_id' => $utilisateurB->id]);
        $messageDeB = $conversationB->messages()->create(['auteur_id' => $utilisateurB->id, 'contenu' => 'Message de B.']);

        $this->actingAs($admin)
            ->delete(route('gestion.messagerie.message.destroy', ['conversation' => $conversationA->id, 'message' => $messageDeB->id]))
            ->assertNotFound();

        $this->assertNull($messageDeB->fresh()->supprime_le);
    }

    // --- Suppression d'une conversation entière ----------------------------

    public function test_un_admin_peut_supprimer_une_conversation_entiere(): void
    {
        $admin = User::factory()->admin()->create();
        $utilisateur = User::factory()->create();
        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $conversation->messages()->create(['auteur_id' => $utilisateur->id, 'contenu' => 'À supprimer.']);

        $this->actingAs($admin)
            ->delete(route('gestion.messagerie.destroy', $conversation))
            ->assertRedirect(route('gestion.messagerie.index'));

        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('messages', ['conversation_id' => $conversation->id]);
    }

    /** Réservé à un administrateur : l'utilisateur concerné perdrait sinon tout son canal avec l'administration. */
    public function test_un_non_admin_ne_peut_pas_supprimer_une_conversation(): void
    {
        $utilisateur = User::factory()->create();
        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);

        $this->actingAs($utilisateur)
            ->delete(route('gestion.messagerie.destroy', $conversation))
            ->assertForbidden();

        $this->assertDatabaseHas('conversations', ['id' => $conversation->id]);
    }

    // --- Recherche et pagination de la boîte de réception -------------------

    public function test_la_recherche_filtre_les_conversations_par_nom_dutilisateur(): void
    {
        $admin = User::factory()->admin()->create();
        $alice = User::factory()->create(['name' => 'Alice Dupont']);
        $bernard = User::factory()->create(['name' => 'Bernard Martin']);
        Conversation::query()->create(['utilisateur_id' => $alice->id, 'dernier_message_a' => now()]);
        Conversation::query()->create(['utilisateur_id' => $bernard->id, 'dernier_message_a' => now()]);

        $reponse = $this->actingAs($admin)
            ->get(route('gestion.messagerie.index', ['recherche' => 'Alice']))
            ->assertOk();

        $reponse->assertSee('Alice Dupont');
        $reponse->assertDontSee('Bernard Martin');
    }

    /** Même convention que le reste de la plateforme (8 lignes par page, voir UserController::index()). */
    public function test_la_boite_de_reception_est_paginee_a_huit_par_page(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->count(9)->create()->each(
            fn (User $utilisateur) => Conversation::query()->create(['utilisateur_id' => $utilisateur->id, 'dernier_message_a' => now()])
        );

        $reponse = $this->actingAs($admin)->get(route('gestion.messagerie.index'));

        $reponse->assertOk();
        $reponse->assertViewHas('conversations', fn ($conversations) => $conversations->count() === 8 && $conversations->total() === 9);
    }

    /**
     * Côté institution, "mine" unifie tous les messages administrateurs sur
     * la même bulle "à droite" (voir le docblock de partials/messages.blade.php)
     * — le nom de l'auteur réel, toujours affiché, est ce qui permet de
     * distinguer qui a écrit quoi quand plusieurs administrateurs se
     * partagent la même conversation.
     */
    public function test_le_nom_de_lauteur_est_visible_meme_quand_plusieurs_administrateurs_repondent(): void
    {
        $admin1 = User::factory()->admin()->create();
        $admin2 = User::factory()->admin()->create();
        $utilisateur = User::factory()->create();

        $conversation = Conversation::query()->create(['utilisateur_id' => $utilisateur->id]);
        $conversation->messages()->create(['auteur_id' => $utilisateur->id, 'contenu' => 'Bonjour.']);
        $conversation->messages()->create(['auteur_id' => $admin1->id, 'contenu' => 'Réponse 1.']);
        $conversation->messages()->create(['auteur_id' => $admin2->id, 'contenu' => 'Réponse 2.']);
        $conversation->update(['dernier_message_a' => now()]);

        // Vu par admin1 : sa propre réponse ("mine") ET celle d'admin2
        // (également "mine", côté institution) doivent toutes deux porter
        // le nom de leur auteur réel — jamais "Vous".
        $this->actingAs($admin1)
            ->get(route('gestion.messagerie.afficher', $conversation))
            ->assertOk()
            ->assertSee($utilisateur->name)
            ->assertSee($admin1->name)
            ->assertSee($admin2->name)
            ->assertDontSee('Vous');
    }
}
