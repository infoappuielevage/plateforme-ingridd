<?php

namespace Tests\Feature;

use App\Models\Parametre;
use App\Support\Sauvegardes\ArchiveSauvegarde;
use App\Support\SauvegardesVerrouillees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * Commande `ingridd:sauvegarde` — reconstruite le 07/12/2026 sur
 * App\Support\Sauvegardes\ServiceSauvegarde (export de la base en PHP,
 * trois types, rétention par type, verrou partagé avec l'écran).
 */
class CreerSauvegardeTest extends TestCase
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
    protected function archives(): array
    {
        return collect(Storage::disk('sauvegardes')->files())
            ->filter(fn (string $f) => str_ends_with($f, '.zip'))
            ->values()
            ->all();
    }

    public function test_la_commande_cree_une_archive_complete_avec_base_documents_et_manifeste(): void
    {
        Storage::disk('documents')->put('uploads/rapport.pdf', '%PDF-1.4 test');

        $this->artisan('ingridd:sauvegarde')->assertSuccessful();

        $archives = $this->archives();
        $this->assertCount(1, $archives);
        $this->assertStringStartsWith('sauvegarde-complete-', $archives[0]);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('sauvegardes')->path($archives[0])));
        $this->assertNotFalse($zip->locateName(ArchiveSauvegarde::ENTREE_DUMP));
        $this->assertNotFalse($zip->locateName('documents/uploads/rapport.pdf'));
        $manifeste = json_decode($zip->getFromName(ArchiveSauvegarde::ENTREE_MANIFESTE), true);
        $dump = $zip->getFromName(ArchiveSauvegarde::ENTREE_DUMP);
        $zip->close();

        $this->assertSame('complete', $manifeste['type']);
        $this->assertSame(1, $manifeste['documents']['nombre']);
        $this->assertSame('php', $manifeste['base']['moteur']);
        $this->assertStringContainsString('CREATE TABLE', $dump);
        $this->assertStringContainsString('`users`', $dump);
    }

    public function test_la_table_des_sessions_nest_jamais_sauvegardee(): void
    {
        $this->artisan('ingridd:sauvegarde', ['--type' => 'base'])->assertSuccessful();

        $zip = new ZipArchive;
        $zip->open(Storage::disk('sauvegardes')->path($this->archives()[0]));
        $dump = $zip->getFromName(ArchiveSauvegarde::ENTREE_DUMP);
        $zip->close();

        $this->assertStringNotContainsString('`sessions`', $dump);
        $this->assertStringNotContainsString('`cache`', $dump);
    }

    public function test_une_sauvegarde_de_la_base_ne_contient_pas_les_documents(): void
    {
        Storage::disk('documents')->put('uploads/rapport.pdf', '%PDF-1.4 test');

        $this->artisan('ingridd:sauvegarde', ['--type' => 'base'])->assertSuccessful();

        $archive = $this->archives()[0];
        $this->assertStringStartsWith('sauvegarde-base-', $archive);

        $zip = new ZipArchive;
        $zip->open(Storage::disk('sauvegardes')->path($archive));
        $this->assertFalse($zip->locateName('documents/uploads/rapport.pdf'));
        $zip->close();
    }

    public function test_une_sauvegarde_des_documents_ne_contient_pas_la_base(): void
    {
        Storage::disk('documents')->put('uploads/rapport.pdf', '%PDF-1.4 test');

        $this->artisan('ingridd:sauvegarde', ['--type' => 'documents'])->assertSuccessful();

        $zip = new ZipArchive;
        $zip->open(Storage::disk('sauvegardes')->path($this->archives()[0]));
        $this->assertFalse($zip->locateName(ArchiveSauvegarde::ENTREE_DUMP));
        $this->assertNotFalse($zip->locateName('documents/uploads/rapport.pdf'));
        $zip->close();
    }

    public function test_aucun_fichier_de_travail_ne_reste_apres_une_sauvegarde(): void
    {
        $this->artisan('ingridd:sauvegarde')->assertSuccessful();

        $restes = collect(glob(Storage::disk('sauvegardes')->path('').'{.travail-*,*.partiel}', GLOB_BRACE) ?: []);

        $this->assertCount(0, $restes);
    }

    public function test_un_type_inconnu_est_refuse(): void
    {
        $this->artisan('ingridd:sauvegarde', ['--type' => 'tout'])->assertFailed();

        $this->assertCount(0, $this->archives());
    }

    public function test_la_purge_garde_le_nombre_demande_par_type_et_epargne_les_verrouillees_et_importees(): void
    {
        $dossier = Storage::disk('sauvegardes')->path('');

        foreach (['sauvegarde-base-2026-01-01-000000-aaaaaa.zip', 'sauvegarde-base-2026-01-02-000000-bbbbbb.zip', 'sauvegarde-base-importee-2026-01-03-000000-cccccc.zip', 'sauvegarde-documents-2026-01-01-000000-dddddd.zip'] as $i => $nom) {
            Storage::disk('sauvegardes')->put($nom, 'x');
            touch($dossier.$nom, strtotime('2026-01-01') + $i * 3600);
        }
        SauvegardesVerrouillees::verrouiller('sauvegarde-base-2026-01-01-000000-aaaaaa.zip');

        $this->artisan('ingridd:sauvegarde', ['--type' => 'base', '--conserver' => 1])->assertSuccessful();

        $restantes = $this->archives();
        // Verrouillée, importée et documents épargnées ; parmi les autres "base", seule la nouvelle reste.
        $this->assertContains('sauvegarde-base-2026-01-01-000000-aaaaaa.zip', $restantes);
        $this->assertContains('sauvegarde-base-importee-2026-01-03-000000-cccccc.zip', $restantes);
        $this->assertContains('sauvegarde-documents-2026-01-01-000000-dddddd.zip', $restantes);
        $this->assertNotContains('sauvegarde-base-2026-01-02-000000-bbbbbb.zip', $restantes);
        $this->assertCount(4, $restantes);
    }

    public function test_un_chemin_mysqldump_renseigne_nempeche_pas_la_sauvegarde(): void
    {
        Parametre::actuel()->fill(['mysqldump_chemin' => '/chemin/qui/nexiste/pas/mysqldump'])->save();

        // Base "mysql" simulée par la connexion sqlite de test (voir l'ancien
        // test équivalent) : mysqldump échoue, le moteur PHP prend le relais.
        app('db')->extend('mysql', fn () => app('db')->connection('sqlite'));
        config(['database.default' => 'mysql']);

        $this->artisan('ingridd:sauvegarde', ['--type' => 'base'])->assertSuccessful();

        $this->assertCount(1, $this->archives());
    }

    public function test_une_operation_deja_en_cours_bloque_une_seconde_sauvegarde(): void
    {
        $etat = app(\App\Support\Sauvegardes\ServiceSauvegarde::class)->etat();
        $etat->demarrer('sauvegarde', 'Test', null);

        try {
            $this->artisan('ingridd:sauvegarde', ['--type' => 'base'])->assertFailed();
        } finally {
            $etat->liberer();
        }

        $this->assertCount(0, $this->archives());
    }

    public function test_une_exception_inattendue_est_rattrapee(): void
    {
        Storage::shouldReceive('disk')
            ->with('sauvegardes')
            ->andThrow(new \RuntimeException('Disque de sauvegarde inaccessible.'));

        $this->artisan('ingridd:sauvegarde')->assertFailed();
    }
}
