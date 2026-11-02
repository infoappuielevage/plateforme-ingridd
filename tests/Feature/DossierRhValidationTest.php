<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Enseignant;
use App\Models\EnseignantFichier;
use App\Models\Personnel;
use App\Models\PersonnelFichier;
use App\Models\User;
use App\Notifications\DossierRhValideNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Validation des dossiers Personnel/Enseignant (demande explicite du
 * client : "permettre à l'administrateur de valider le dossier d'un agent
 * ou d'un enseignant si le dossier est complet") — voir
 * PersonnelController::valider()/invalider(), le MIROIR dans
 * EnseignantController, et App\Support\AlerteDossierRh::apresModificationDossier()
 * pour l'annulation automatique de la validation après modification.
 */
class DossierRhValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_estComplet_est_faux_tant_quune_case_na_pas_de_document(): void
    {
        $personnel = Personnel::factory()->create();
        PersonnelFichier::factory()->for($personnel)->create(['document_id' => null]);

        $this->assertFalse($personnel->estComplet());

        $personnel->fichiers()->first()->update(['document_id' => Document::factory()->create()->id]);

        $this->assertTrue($personnel->fresh()->estComplet());
    }

    public function test_un_dossier_personnel_incomplet_ne_peut_pas_etre_valide(): void
    {
        $admin = User::factory()->admin()->create();
        $personnel = Personnel::factory()->create();
        PersonnelFichier::factory()->for($personnel)->create(['document_id' => null]);

        $this->actingAs($admin)
            ->post(route('gestion.personnel.valider', $personnel))
            ->assertSessionHasErrors('dossier');

        $this->assertFalse($personnel->fresh()->estValide());
    }

    public function test_un_dossier_personnel_complet_peut_etre_valide_et_notifie_le_proprietaire(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $compte = User::factory()->create(['role' => 'consultation']);
        $personnel = Personnel::factory()->create(['user_id' => $compte->id]);
        PersonnelFichier::factory()->for($personnel)->create(['document_id' => Document::factory()->create()->id]);

        $this->actingAs($admin)
            ->post(route('gestion.personnel.valider', $personnel))
            ->assertRedirect();

        $personnel->refresh();
        $this->assertTrue($personnel->estValide());
        $this->assertSame($admin->id, $personnel->valide_par_id);

        Notification::assertSentTo($compte, DossierRhValideNotification::class);
    }

    public function test_invalider_annule_la_validation_dun_dossier_personnel(): void
    {
        $admin = User::factory()->admin()->create();
        $personnel = Personnel::factory()->create([
            'valide_le' => now(),
            'valide_par_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->post(route('gestion.personnel.invalider', $personnel))
            ->assertRedirect();

        $personnel->refresh();
        $this->assertFalse($personnel->estValide());
        $this->assertNull($personnel->valide_par_id);
    }

    /**
     * Demande implicite (cohérence) : une validation ne doit pas survivre à
     * une modification du contenu du dossier qu'elle couvrait — voir
     * App\Support\AlerteDossierRh::apresModificationDossier(), appelée
     * depuis PersonnelController::supprimerFichier().
     */
    public function test_retirer_une_piece_annule_automatiquement_la_validation(): void
    {
        $admin = User::factory()->admin()->create();
        $personnel = Personnel::factory()->create([
            'valide_le' => now(),
            'valide_par_id' => $admin->id,
        ]);
        $fichier = PersonnelFichier::factory()->for($personnel)->create([
            'document_id' => Document::factory()->create()->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('gestion.personnel.fichiers.destroy', [$personnel, $fichier]))
            ->assertRedirect();

        $this->assertFalse($personnel->fresh()->estValide());
    }

    public function test_un_dossier_enseignant_incomplet_ne_peut_pas_etre_valide(): void
    {
        $admin = User::factory()->admin()->create();
        $enseignant = Enseignant::factory()->create();
        EnseignantFichier::create([
            'enseignant_id' => $enseignant->id,
            'numero' => 1,
            'document_id' => null,
        ]);

        $this->actingAs($admin)
            ->post(route('gestion.enseignants.valider', $enseignant))
            ->assertSessionHasErrors('dossier');

        $this->assertFalse($enseignant->fresh()->estValide());
    }

    /**
     * MIROIR du test Personnel ci-dessus, SANS l'assertion de notification :
     * un enseignant n'a plus aucun compte de connexion à notifier (demande
     * explicite du client, voir le docblock de App\Models\Enseignant) —
     * EnseignantController::valider() ne notifie donc plus personne.
     */
    public function test_un_dossier_enseignant_complet_peut_etre_valide(): void
    {
        $admin = User::factory()->admin()->create();
        $enseignant = Enseignant::factory()->create();
        EnseignantFichier::create([
            'enseignant_id' => $enseignant->id,
            'numero' => 1,
            'document_id' => Document::factory()->create()->id,
        ]);

        $this->actingAs($admin)
            ->post(route('gestion.enseignants.valider', $enseignant))
            ->assertRedirect();

        $enseignant->refresh();
        $this->assertTrue($enseignant->estValide());
    }
}
