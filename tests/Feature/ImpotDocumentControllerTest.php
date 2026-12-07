<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\ImpotDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Finances > Dossier impôts (07/12/2026) — voir ImpotDocumentController.
 */
class ImpotDocumentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_deux_volets_sont_accessibles(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.impots.index', ['volet' => 'attestations']))->assertOk()->assertSee('Attestations');
        $this->actingAs($admin)->get(route('gestion.impots.index', ['volet' => 'correspondances']))->assertOk()->assertSee('Correspondances');
        $this->actingAs($admin)->get('/gestion/impots/inconnu')->assertNotFound();
        $this->actingAs($admin)->get(route('gestion.impots'))->assertRedirect(route('gestion.impots.index', ['volet' => 'attestations']));
    }

    public function test_plusieurs_attestations_la_meme_annee(): void
    {
        Storage::fake('documents');
        $admin = User::factory()->admin()->create();

        foreach (['2025-02-10', '2025-09-15'] as $date) {
            $this->actingAs($admin)
                ->post(route('gestion.impots.store', ['volet' => 'attestations']), [
                    'annee' => 2025,
                    'date_document' => $date,
                    'fichier' => UploadedFile::fake()->create('attestation.pdf', 40, 'application/pdf'),
                ])
                ->assertRedirect();
        }

        $this->assertSame(2, ImpotDocument::query()->duType(ImpotDocument::TYPE_ATTESTATION)->where('annee', 2025)->count());
        $this->assertSame(0, ImpotDocument::query()->duType(ImpotDocument::TYPE_CORRESPONDANCE)->count());

        $impot = ImpotDocument::query()->firstOrFail();
        $this->assertSame('IMPOT_ATTESTATION', Document::query()->find($impot->document_id)->typeDocument->code);
    }

    public function test_une_correspondance_est_rangee_dans_son_volet(): void
    {
        Storage::fake('documents');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.impots.store', ['volet' => 'correspondances']), [
                'annee' => 2024,
                'date_document' => '2024-06-01',
                'observation' => 'Courrier DGI',
                'fichier' => UploadedFile::fake()->create('courrier.pdf', 40, 'application/pdf'),
            ])
            ->assertRedirect();

        $correspondance = ImpotDocument::query()->firstOrFail();
        $this->assertSame(ImpotDocument::TYPE_CORRESPONDANCE, $correspondance->type);

        $this->actingAs($admin)->get(route('gestion.impots.index', ['volet' => 'correspondances']))->assertSee('Courrier DGI');
        $this->actingAs($admin)->get(route('gestion.impots.index', ['volet' => 'attestations']))->assertDontSee('Courrier DGI');
    }

    public function test_un_document_ne_s_ouvre_pas_depuis_l_autre_volet(): void
    {
        $admin = User::factory()->admin()->create();
        $correspondance = ImpotDocument::query()->create(['type' => ImpotDocument::TYPE_CORRESPONDANCE, 'annee' => 2025, 'date_document' => '2025-01-01']);

        $this->actingAs($admin)->get(route('gestion.impots.show', ['volet' => 'correspondances', 'impot' => $correspondance->id]))->assertOk();
        $this->actingAs($admin)->get(route('gestion.impots.show', ['volet' => 'attestations', 'impot' => $correspondance->id]))->assertNotFound();
    }

    public function test_la_date_est_obligatoire(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('gestion.impots.store', ['volet' => 'attestations']), ['annee' => 2025])
            ->assertSessionHasErrors(['date_document', 'fichier']);
    }

    public function test_corbeille_puis_restauration(): void
    {
        $admin = User::factory()->admin()->create();
        $impot = ImpotDocument::query()->create(['type' => ImpotDocument::TYPE_ATTESTATION, 'annee' => 2025, 'date_document' => '2025-03-01']);

        $this->actingAs($admin)->delete(route('gestion.impots.destroy', ['volet' => 'attestations', 'impot' => $impot->id]))->assertRedirect();
        $this->assertSoftDeleted($impot);

        $this->actingAs($admin)->post(route('gestion.impots.restore', ['volet' => 'attestations', 'impot' => $impot->id]))->assertRedirect();
        $this->assertNotSoftDeleted($impot);
    }
}
