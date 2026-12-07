<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\ReleveBancaire;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Finances > Relevés bancaires (07/12/2026) — voir ReleveBancaireController.
 */
class ReleveBancaireControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_admin_accede_a_la_liste(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('gestion.releves-bancaires.index'))
            ->assertOk()
            ->assertSee('Relevés bancaires');
    }

    public function test_un_role_sans_permission_ne_peut_pas_voir_la_liste(): void
    {
        Role::query()->create(['slug' => 'sans_releves', 'name' => 'Sans droits', 'permissions' => ['releves_bancaires' => ['view' => false]]]);

        $this->actingAs(User::factory()->create(['role' => 'sans_releves']))
            ->get(route('gestion.releves-bancaires.index'))
            ->assertForbidden();
    }

    public function test_plusieurs_releves_peuvent_etre_ajoutes_la_meme_annee(): void
    {
        Storage::fake('documents');
        $admin = User::factory()->admin()->create();

        foreach ([1, 2] as $mois) {
            $this->actingAs($admin)
                ->post(route('gestion.releves-bancaires.store'), [
                    'annee' => 2025,
                    'mois' => $mois,
                    'observation' => 'Compte principal',
                    'fichier' => UploadedFile::fake()->create("releve-{$mois}.pdf", 50, 'application/pdf'),
                ])
                ->assertRedirect(route('gestion.releves-bancaires.index', ['annee' => 2025]));
        }

        $this->assertSame(2, ReleveBancaire::query()->where('annee', 2025)->count());
        $releve = ReleveBancaire::query()->where('mois', 2)->firstOrFail();
        $this->assertSame('Février 2025', $releve->periodeLibelle());
        $this->assertNotNull($releve->document_id);
        $this->assertSame('RELEVE_BANCAIRE', Document::query()->find($releve->document_id)->typeDocument->code);
    }

    public function test_le_fichier_est_obligatoire_a_la_creation(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('gestion.releves-bancaires.store'), ['annee' => 2025])
            ->assertSessionHasErrors('fichier');

        $this->assertSame(0, ReleveBancaire::query()->count());
    }

    public function test_le_filtre_par_annee(): void
    {
        $admin = User::factory()->admin()->create();
        ReleveBancaire::query()->create(['annee' => 2024, 'mois' => 3, 'observation' => 'releve-2024']);
        ReleveBancaire::query()->create(['annee' => 2025, 'mois' => 3, 'observation' => 'releve-2025']);

        $this->actingAs($admin)
            ->get(route('gestion.releves-bancaires.index', ['annee' => 2025]))
            ->assertOk()
            ->assertSee('releve-2025')
            ->assertDontSee('releve-2024');
    }

    public function test_corbeille_puis_restauration(): void
    {
        $admin = User::factory()->admin()->create();
        $releve = ReleveBancaire::query()->create(['annee' => 2025, 'mois' => 5]);

        $this->actingAs($admin)->delete(route('gestion.releves-bancaires.destroy', $releve->id))->assertRedirect();
        $this->assertSoftDeleted($releve);

        $this->actingAs($admin)->post(route('gestion.releves-bancaires.restore', $releve->id))->assertRedirect();
        $this->assertNotSoftDeleted($releve);
    }

    public function test_la_fiche_et_la_modification(): void
    {
        $admin = User::factory()->admin()->create();
        $releve = ReleveBancaire::query()->create(['annee' => 2025, 'mois' => 5]);

        $this->actingAs($admin)->get(route('gestion.releves-bancaires.show', $releve->id))->assertOk()->assertSee('Mai 2025');

        $this->actingAs($admin)
            ->put(route('gestion.releves-bancaires.update', $releve->id), ['annee' => 2025, 'mois' => 6, 'observation' => 'Corrigé'])
            ->assertRedirect(route('gestion.releves-bancaires.show', $releve->id));

        $this->assertSame(6, $releve->fresh()->mois);
    }
}
