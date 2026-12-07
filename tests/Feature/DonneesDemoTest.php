<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\EtatFinancier;
use App\Models\Reunion;
use App\Models\ReunionFichier;
use App\Models\User;
use App\Support\DonneesDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Écran Données de démonstration (07/12/2026) — voir App\Support\DonneesDemo.
 * Garantie principale : seules les données marquées « démonstration » sont
 * touchées, jamais les vraies.
 */
class DonneesDemoTest extends TestCase
{
    use RefreshDatabase;

    protected const DESCRIPTION = 'Document de démonstration (généré par DocumentSeeder, à supprimer avant la mise en production réelle).';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        Storage::fake('sauvegardes');
    }

    protected function admin(): User
    {
        return User::factory()->admin()->create(['password' => Hash::make('un-vrai-mot-de-passe')]);
    }

    public function test_les_contenus_de_demo_sont_supprimes_et_les_vrais_conserves(): void
    {
        $demo = Document::factory()->create(['description' => self::DESCRIPTION, 'chemin' => 'uploads/demo.pdf']);
        $vrai = Document::factory()->create(['description' => 'Vrai PV', 'chemin' => 'uploads/vrai.pdf']);
        Storage::disk('documents')->put('uploads/demo.pdf', 'demo');
        Storage::disk('documents')->put('uploads/vrai.pdf', 'vrai');

        $reunionDemo = Reunion::factory()->create();
        ReunionFichier::factory()->create(['reunion_id' => $reunionDemo->id, 'document_id' => $demo->id]);

        $reunionMixte = Reunion::factory()->create();
        ReunionFichier::factory()->create(['reunion_id' => $reunionMixte->id, 'document_id' => $vrai->id]);

        $etatDemo = EtatFinancier::factory()->create(['observation' => 'Exercice. (démonstration — généré par GestionFinanciereDemoSeeder, à supprimer avant la mise en production réelle)']);
        $etatVrai = EtatFinancier::factory()->create(['observation' => 'Exercice réel']);

        $this->actingAs($this->admin())
            ->post(route('gestion.donnees-demo.contenus'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('succes');

        $this->assertFalse(DB::table('documents')->where('id', $demo->id)->exists());
        $this->assertTrue(DB::table('documents')->where('id', $vrai->id)->exists());
        Storage::disk('documents')->assertMissing('uploads/demo.pdf');
        Storage::disk('documents')->assertExists('uploads/vrai.pdf');

        $this->assertFalse(DB::table('reunions')->where('id', $reunionDemo->id)->exists());
        $this->assertTrue(DB::table('reunions')->where('id', $reunionMixte->id)->exists());

        $this->assertFalse(DB::table('etats_financiers')->where('id', $etatDemo->id)->exists());
        $this->assertTrue(DB::table('etats_financiers')->where('id', $etatVrai->id)->exists());

        // Sauvegarde de la base faite juste avant.
        $this->assertNotEmpty(array_filter(
            Storage::disk('sauvegardes')->files(),
            fn ($f) => str_starts_with($f, 'sauvegarde-base-avant-nettoyage-demo-')
        ));
    }

    public function test_les_comptes_de_demo_sont_bloques_avec_un_nouveau_mot_de_passe(): void
    {
        $demo = User::factory()->create(['email' => 'gestionnaire@ingridd.local']);
        $vrai = User::factory()->create(['email' => 'secretaire@ingridd.bf']);

        $this->actingAs($this->admin())
            ->post(route('gestion.donnees-demo.comptes'), ['comptes' => [$demo->id, $vrai->id]])
            ->assertSessionHasNoErrors();

        $demo->refresh();
        $vrai->refresh();

        $this->assertTrue($demo->estBloque());
        $this->assertFalse(Hash::check('password', $demo->password));
        // Un compte hors domaine de démonstration n'est jamais touché, même coché.
        $this->assertFalse($vrai->estBloque());
    }

    public function test_ladministrateur_avec_le_mot_de_passe_dinstallation_est_signale(): void
    {
        User::factory()->admin()->create(['email' => 'admin@ingridd.local', 'password' => Hash::make('password')]);

        $this->assertCount(1, DonneesDemo::administrateursAvecMotDePasseParDefaut());

        $this->actingAs($this->admin())
            ->get(route('gestion.donnees-demo.index'))
            ->assertOk()
            ->assertSee('admin@ingridd.local');
    }

    public function test_les_fausses_sauvegardes_sont_supprimees(): void
    {
        Storage::disk('sauvegardes')->put('sauvegarde-demo-2026-01-01-000000.zip', 'factice');
        Storage::disk('sauvegardes')->put('sauvegarde-base-2026-01-01-000000-abcdef.zip', 'vraie');

        $this->actingAs($this->admin())->post(route('gestion.donnees-demo.sauvegardes'))->assertRedirect();

        Storage::disk('sauvegardes')->assertMissing('sauvegarde-demo-2026-01-01-000000.zip');
        Storage::disk('sauvegardes')->assertExists('sauvegarde-base-2026-01-01-000000-abcdef.zip');
    }

    public function test_reserve_a_ladministrateur(): void
    {
        $this->actingAs(User::factory()->gestionnaire()->create())
            ->get(route('gestion.donnees-demo.index'))
            ->assertForbidden();
    }
}
