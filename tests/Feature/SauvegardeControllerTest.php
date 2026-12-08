<?php

namespace Tests\Feature;

use App\Models\Parametre;
use App\Models\User;
use App\Support\Sauvegardes\ServiceSauvegarde;
use App\Support\Sauvegardes\SuiviCopiesExternes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Écran Administration > Sauvegardes — reconstruit le 07/12/2026 (voir le
 * docblock de App\Http\Controllers\SauvegardeController) : opérations en
 * arrière-plan, restauration au choix, import, vérification, suivi des
 * copies hors serveur.
 */
class SauvegardeControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('sauvegardes');
        Storage::fake('documents');
        Storage::fake('public');
    }

    /** @return array<int, string> */
    protected function archives(string $prefixe = ''): array
    {
        return collect(Storage::disk('sauvegardes')->files())
            ->filter(fn (string $f) => str_ends_with($f, '.zip') && str_starts_with($f, $prefixe))
            ->values()
            ->all();
    }

    public function test_un_admin_lance_une_sauvegarde_qui_sexecute_apres_la_reponse(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.store'), ['type' => 'base'])
            ->assertRedirect(route('gestion.sauvegardes.index'))
            ->assertSessionHas('succes');

        $this->assertCount(1, $this->archives('sauvegarde-base-'));

        $etat = $this->actingAs($admin)->getJson(route('gestion.sauvegardes.etat'))->assertOk()->json();
        $this->assertSame('reussi', $etat['statut']);
    }

    public function test_une_seconde_operation_est_refusee_pendant_quune_autre_tourne(): void
    {
        $admin = User::factory()->admin()->create();
        $etat = app(ServiceSauvegarde::class)->etat();
        $etat->demarrer('sauvegarde', 'Sauvegarde en test', null);

        try {
            $this->actingAs($admin)
                ->post(route('gestion.sauvegardes.store'), ['type' => 'base'])
                ->assertSessionHasErrors('sauvegarde');
        } finally {
            $etat->liberer();
        }

        $this->assertCount(0, $this->archives());
    }

    public function test_un_type_de_sauvegarde_inconnu_est_refuse(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.store'), ['type' => 'nimporte'])
            ->assertStatus(422);
    }

    public function test_un_non_admin_ne_peut_rien_faire(): void
    {
        $utilisateur = User::factory()->gestionnaire()->create();

        $this->actingAs($utilisateur)->get(route('gestion.sauvegardes.index'))->assertForbidden();
        $this->actingAs($utilisateur)->post(route('gestion.sauvegardes.store'))->assertForbidden();
        $this->actingAs($utilisateur)->post(route('gestion.sauvegardes.store-projet'))->assertForbidden();
        $this->actingAs($utilisateur)->getJson(route('gestion.sauvegardes.etat'))->assertForbidden();
        $this->actingAs($utilisateur)->post(route('gestion.sauvegardes.importer'))->assertForbidden();
        $this->actingAs($utilisateur)->get(route('sauvegardes.telecharger', 'x.zip'))->assertForbidden();
    }

    public function test_lecran_saffiche_avec_la_liste_paginee_et_filtrable(): void
    {
        foreach (range(1, 10) as $i) {
            Storage::disk('sauvegardes')->put("sauvegarde-base-2026-01-{$i}-000000-abcdef.zip", 'contenu');
        }
        Storage::disk('sauvegardes')->put('projet-2026-01-01-000000-abcdef.zip', 'contenu');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('gestion.sauvegardes.index'))
            ->assertOk()
            ->assertViewHas('sauvegardes', fn ($s) => $s->perPage() === 8 && $s->total() === 11);

        $this->actingAs($admin)
            ->get(route('gestion.sauvegardes.index', ['type' => 'projet']))
            ->assertOk()
            ->assertViewHas('sauvegardes', fn ($s) => $s->total() === 1 && $s->items()[0]['type'] === 'projet');
    }

    public function test_les_anciennes_sauvegardes_sont_reconnues_comme_completes(): void
    {
        $this->assertSame('complete', ServiceSauvegarde::typeDuFichier('sauvegarde-2026-01-01-000000-abcdef.zip'));
        $this->assertSame('base', ServiceSauvegarde::typeDuFichier('sauvegarde-base-avant-maj-2026-01-01-000000-abcdef.zip'));
        $this->assertSame('projet', ServiceSauvegarde::typeDuFichier('projet-2026-01-01-000000-abcdef.zip'));
        $this->assertSame('inconnu', ServiceSauvegarde::typeDuFichier('autre.zip'));
    }

    public function test_un_admin_peut_supprimer_une_sauvegarde_mais_pas_une_verrouillee(): void
    {
        Storage::disk('sauvegardes')->put('a_supprimer.zip', 'contenu');
        Storage::disk('sauvegardes')->put('protegee.zip', 'contenu');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('gestion.sauvegardes.verrouiller', 'protegee.zip'))->assertRedirect();
        $this->actingAs($admin)->delete(route('gestion.sauvegardes.destroy', 'a_supprimer.zip'))->assertRedirect();
        $this->actingAs($admin)->delete(route('gestion.sauvegardes.destroy', 'protegee.zip'))->assertSessionHasErrors('sauvegarde');

        Storage::disk('sauvegardes')->assertMissing('a_supprimer.zip');
        Storage::disk('sauvegardes')->assertExists('protegee.zip');
    }

    public function test_un_nom_de_fichier_contenant_un_chemin_est_refuse(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete(route('gestion.sauvegardes.destroy', ['nom' => '..\\.env']))->assertForbidden();
        $this->actingAs($admin)->get(route('sauvegardes.telecharger', ['nom' => '..\\.env']))->assertForbidden();
        $this->actingAs($admin)->post(route('gestion.sauvegardes.verifier', ['nom' => '.operation.json']))->assertForbidden();
    }

    public function test_le_telechargement_est_note_comme_copie_hors_serveur(): void
    {
        Storage::disk('sauvegardes')->put('sauvegarde-base-2026-01-01-000000-abcdef.zip', 'contenu');
        $admin = User::factory()->admin()->create();

        $this->assertNotNull(SuiviCopiesExternes::rappel());

        $this->actingAs($admin)
            ->get(route('sauvegardes.telecharger', 'sauvegarde-base-2026-01-01-000000-abcdef.zip'))
            ->assertOk();

        $this->assertNotNull(SuiviCopiesExternes::derniere());
        $this->assertNull(SuiviCopiesExternes::rappel());
    }

    public function test_le_rappel_de_copie_externe_peut_etre_desactive(): void
    {
        Storage::disk('sauvegardes')->put('sauvegarde-base-2026-01-01-000000-abcdef.zip', 'contenu');
        Parametre::actuel()->fill(['rappel_copie_externe_jours' => 0])->save();

        $this->assertNull(SuiviCopiesExternes::rappel());
    }

    public function test_verifier_signale_une_archive_endommagee(): void
    {
        Storage::disk('sauvegardes')->put('sauvegarde-base-2026-01-01-000000-abcdef.zip', 'ceci nest pas un zip');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.verifier', 'sauvegarde-base-2026-01-01-000000-abcdef.zip'))
            ->assertSessionHasErrors('sauvegarde');
    }

    public function test_verifier_confirme_une_vraie_sauvegarde(): void
    {
        $admin = User::factory()->admin()->create();
        $this->artisan('ingridd:sauvegarde', ['--type' => 'base'])->assertSuccessful();
        $nom = $this->archives()[0];

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.verifier', $nom))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('succes');
    }

    /**
     * Cœur de la refonte : sauvegarde → modification → restauration de la
     * base → la modification a disparu, le compte connecté reste connecté
     * (table des sessions jamais écrasée), et une sauvegarde de sécurité a
     * été créée.
     */
    public function test_restauration_de_la_base_aller_retour(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Nom avant']);
        $this->artisan('ingridd:sauvegarde', ['--type' => 'base'])->assertSuccessful();
        $nom = $this->archives()[0];

        $admin->forceFill(['name' => 'Nom après'])->save();
        User::factory()->create(['email' => 'ajoute.apres@exemple.test']);

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.restaurer', $nom), ['base' => 1, 'confirmation' => 'RESTAURER'])
            ->assertRedirect(route('gestion.sauvegardes.index'));

        $etat = app(ServiceSauvegarde::class)->etat()->etat();
        $this->assertSame('reussi', $etat['statut'], $etat['message'] ?? '');

        $this->assertSame('Nom avant', DB::table('users')->where('id', $admin->id)->value('name'));
        $this->assertFalse(DB::table('users')->where('email', 'ajoute.apres@exemple.test')->exists());
        $this->assertCount(1, $this->archives('sauvegarde-base-securite-'));
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_la_commande_restaure_et_recree_les_tables_techniques(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Nom avant']);
        $this->artisan('ingridd:sauvegarde', ['--type' => 'base'])->assertSuccessful();
        $nom = $this->archives()[0];

        // Base abîmée : une donnée modifiée et la table des sessions perdue
        // (jamais présente dans une sauvegarde).
        $admin->forceFill(['name' => 'Nom après'])->save();
        \Illuminate\Support\Facades\Schema::drop('sessions');

        $this->artisan('ingridd:restaurer', ['fichier' => $nom, '--force' => true])->assertSuccessful();

        $this->assertSame('Nom avant', DB::table('users')->where('id', $admin->id)->value('name'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('sessions'));
    }

    public function test_la_commande_sans_sauvegarde_echoue_proprement(): void
    {
        $this->artisan('ingridd:restaurer', ['--derniere' => true, '--force' => true])->assertFailed();
    }

    public function test_restauration_des_documents(): void
    {
        $admin = User::factory()->admin()->create();
        Storage::disk('documents')->put('uploads/garde.pdf', 'version sauvegardée');
        $this->artisan('ingridd:sauvegarde', ['--type' => 'documents'])->assertSuccessful();
        $nom = $this->archives()[0];

        Storage::disk('documents')->put('uploads/garde.pdf', 'version modifiée');
        Storage::disk('documents')->put('uploads/ajoute.pdf', 'nouveau');

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.restaurer', $nom), ['documents' => 1, 'confirmation' => 'RESTAURER'])
            ->assertRedirect();

        $this->assertSame('version sauvegardée', Storage::disk('documents')->get('uploads/garde.pdf'));
        Storage::disk('documents')->assertMissing('uploads/ajoute.pdf');
    }

    public function test_la_restauration_exige_la_confirmation_et_un_choix(): void
    {
        $admin = User::factory()->admin()->create();
        Storage::disk('sauvegardes')->put('sauvegarde-base-2026-01-01-000000-abcdef.zip', 'x');

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.restaurer', 'sauvegarde-base-2026-01-01-000000-abcdef.zip'), ['base' => 1])
            ->assertSessionHasErrors('confirmation');

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.restaurer', 'sauvegarde-base-2026-01-01-000000-abcdef.zip'), ['confirmation' => 'RESTAURER'])
            ->assertSessionHasErrors('sauvegarde');
    }

    public function test_une_archive_endommagee_nest_jamais_restauree(): void
    {
        $admin = User::factory()->admin()->create();
        Storage::disk('sauvegardes')->put('sauvegarde-base-2026-01-01-000000-abcdef.zip', 'pas un zip');
        $avant = DB::table('users')->count();

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.restaurer', 'sauvegarde-base-2026-01-01-000000-abcdef.zip'), ['base' => 1, 'confirmation' => 'RESTAURER'])
            ->assertRedirect();

        $this->assertSame('echec', app(ServiceSauvegarde::class)->etat()->etat()['statut']);
        $this->assertSame($avant, DB::table('users')->count());
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_import_dune_sauvegarde_zip(): void
    {
        $admin = User::factory()->admin()->create();
        $this->artisan('ingridd:sauvegarde', ['--type' => 'base'])->assertSuccessful();
        $source = Storage::disk('sauvegardes')->path($this->archives()[0]);
        $copie = sys_get_temp_dir().'/import-test-'.uniqid().'.zip';
        copy($source, $copie);

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.importer'), ['archive' => new UploadedFile($copie, 'ma-sauvegarde.zip', 'application/zip', null, true)])
            ->assertSessionHasNoErrors();

        $this->assertCount(1, $this->archives('sauvegarde-base-importee-'));
    }

    public function test_import_dun_fichier_qui_nest_pas_une_sauvegarde_est_refuse(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.importer'), ['archive' => UploadedFile::fake()->createWithContent('photo.zip', 'pas un zip')])
            ->assertSessionHasErrors('sauvegarde');

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.importer'), ['archive' => UploadedFile::fake()->createWithContent('virus.exe', 'MZ')])
            ->assertSessionHasErrors('sauvegarde');

        $this->assertCount(0, $this->archives());
    }

    public function test_sauvegarde_du_projet_depuis_lecran(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.store-projet'))
            ->assertRedirect();

        $this->assertCount(1, $this->archives('projet-'));
    }

    /** Photos et logo (storage/app/public) : sauvegardés et restaurés avec les documents depuis le 08/12/2026. */
    public function test_les_photos_et_le_logo_sont_sauvegardes_et_restaures(): void
    {
        $admin = User::factory()->admin()->create();
        Storage::disk('documents')->put('uploads/piece.pdf', 'piece');
        Storage::disk('public')->put('pv-soutenances-photos/photo.jpg', 'photo sauvegardée');
        $this->artisan('ingridd:sauvegarde', ['--type' => 'complete'])->assertSuccessful();
        $nom = $this->archives()[0];

        $zip = new \ZipArchive;
        $zip->open(Storage::disk('sauvegardes')->path($nom));
        $this->assertNotFalse($zip->locateName('fichiers-publics/pv-soutenances-photos/photo.jpg'));
        $zip->close();

        Storage::disk('public')->delete('pv-soutenances-photos/photo.jpg');
        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.restaurer', $nom), ['documents' => 1, 'confirmation' => 'RESTAURER'])
            ->assertRedirect();

        $this->assertSame('photo sauvegardée', Storage::disk('public')->get('pv-soutenances-photos/photo.jpg'));
    }

    public function test_une_ancienne_sauvegarde_sans_photos_ne_les_efface_pas(): void
    {
        $admin = User::factory()->admin()->create();
        Storage::disk('documents')->put('uploads/piece.pdf', 'piece');
        $this->artisan('ingridd:sauvegarde', ['--type' => 'documents'])->assertSuccessful();
        $nom = $this->archives()[0];

        // Ajoutée après la sauvegarde (qui n'a donc aucune photo).
        Storage::disk('public')->put('avatars/moi.png', 'avatar');
        $this->actingAs($admin)
            ->post(route('gestion.sauvegardes.restaurer', $nom), ['documents' => 1, 'confirmation' => 'RESTAURER'])
            ->assertRedirect();

        Storage::disk('public')->assertExists('avatars/moi.png');
    }
}
