<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Notifications\CompteCreeNotification;
use App\Support\LienMotDePasse;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** E-mails d'invitation et de réinitialisation du mot de passe (08/12/2026). */
class InvitationCompteTest extends TestCase
{
    use RefreshDatabase;

    public function test_creer_un_compte_avec_invitation_sans_mot_de_passe(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        Role::query()->firstOrCreate(['slug' => 'secretariat'], ['name' => 'Secrétariat', 'permissions' => []]);

        $this->actingAs($admin)->post(route('gestion.utilisateurs.store'), [
            'name' => 'Nouvelle Secrétaire',
            'email' => 'nouvelle@ingridd.test',
            'role' => 'secretariat',
            'envoyer_invitation' => '1',
        ])->assertRedirect(route('gestion.utilisateurs.index'))->assertSessionHas('succes');

        $compte = User::query()->where('email', 'nouvelle@ingridd.test')->firstOrFail();
        Notification::assertSentTo($compte, ResetPassword::class);
        Notification::assertSentTo($compte, CompteCreeNotification::class);
    }

    public function test_sans_invitation_le_mot_de_passe_reste_obligatoire(): void
    {
        $admin = User::factory()->admin()->create();
        Role::query()->firstOrCreate(['slug' => 'secretariat'], ['name' => 'Secrétariat', 'permissions' => []]);

        $this->actingAs($admin)->post(route('gestion.utilisateurs.store'), [
            'name' => 'Sans Invitation', 'email' => 'sans@ingridd.test', 'role' => 'secretariat',
        ])->assertSessionHasErrors('password');
    }

    public function test_le_message_est_en_francais_et_adapte(): void
    {
        $nouveau = User::factory()->create(['name' => 'Awa', 'derniere_connexion_at' => null]);
        $ancien = User::factory()->create(['name' => 'Paul', 'derniere_connexion_at' => now()]);

        $invitation = LienMotDePasse::message($nouveau, 'https://exemple.test/lien');
        $this->assertStringContainsString('est prêt', $invitation->subject);
        $this->assertSame('Choisir mon mot de passe', $invitation->actionText);
        $this->assertStringContainsString('1 jour', implode(' ', $invitation->outroLines));

        $reinitialisation = LienMotDePasse::message($ancien, 'https://exemple.test/lien');
        $this->assertStringContainsString('Réinitialisation', $reinitialisation->subject);
    }

    public function test_une_messagerie_en_panne_ne_bloque_pas_la_creation(): void
    {
        $admin = User::factory()->admin()->create();
        Role::query()->firstOrCreate(['slug' => 'secretariat'], ['name' => 'Secrétariat', 'permissions' => []]);
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);

        $this->actingAs($admin)->post(route('gestion.utilisateurs.store'), [
            'name' => 'Messagerie En Panne', 'email' => 'panne@ingridd.test', 'role' => 'secretariat', 'envoyer_invitation' => '1',
        ])->assertRedirect(route('gestion.utilisateurs.index'))->assertSessionHas('avertissement');

        $this->assertTrue(User::query()->where('email', 'panne@ingridd.test')->exists());
    }
}
