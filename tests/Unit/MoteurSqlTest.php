<?php

namespace Tests\Unit;

use App\Support\Sauvegardes\ArchiveSauvegarde;
use App\Support\Sauvegardes\EtatOperation;
use App\Support\Sauvegardes\MoteurSql;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Moteur d'export/import SQL en PHP et archives de sauvegarde (refonte des
 * sauvegardes, 07/12/2026) — testés seuls, sur de vraies bases SQLite et de
 * vrais fichiers.
 */
class MoteurSqlTest extends TestCase
{
    protected string $dossier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dossier = sys_get_temp_dir().'/moteur-sql-'.uniqid();
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        ArchiveSauvegarde::supprimerDossier($this->dossier);
        parent::tearDown();
    }

    protected function base(string $nom): PDO
    {
        $pdo = new PDO('sqlite:'.$this->dossier.'/'.$nom.'.db');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }

    protected function exporter(PDO $pdo, array $exclues = []): string
    {
        $chemin = $this->dossier.'/dump-'.uniqid().'.sql';
        $flux = fopen($chemin, 'wb');
        (new MoteurSql($pdo))->exporter($flux, $exclues);
        fclose($flux);

        return $chemin;
    }

    public function test_aller_retour_avec_valeurs_pieges(): void
    {
        $source = $this->base('source');
        $source->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, nom TEXT, bio TEXT, binaire BLOB, montant REAL, vide TEXT)');
        $source->exec('CREATE INDEX users_nom ON users(nom)');
        $insert = $source->prepare('INSERT INTO users (nom, bio, binaire, montant, vide) VALUES (?, ?, ?, ?, NULL)');

        for ($i = 0; $i < 450; $i++) {
            $insert->execute(["l'été; -- {$i}", "a\\b\n/* pas un commentaire */ \"q\" `t`;", "\0\x01\xff", 1.5]);
        }

        $dump = $this->exporter($source);

        $cible = $this->base('cible');
        $cible->exec('CREATE TABLE ancienne (x)');
        $moteur = new MoteurSql($cible);
        $moteur->viderBase();
        $moteur->importer($dump);

        $this->assertSame(['users'], $moteur->tables());
        $this->assertSame(450, (int) $cible->query('SELECT COUNT(*) FROM users')->fetchColumn());

        $ligne = $cible->query('SELECT * FROM users WHERE id = 7')->fetch(PDO::FETCH_ASSOC);
        $this->assertSame("l'été; -- 6", $ligne['nom']);
        $this->assertSame("a\\b\n/* pas un commentaire */ \"q\" `t`;", $ligne['bio']);
        $this->assertSame("\0\x01\xff", $ligne['binaire']);
        $this->assertNull($ligne['vide']);
        $this->assertSame(1, (int) $cible->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = 'users_nom'")->fetchColumn());
    }

    public function test_les_tables_exclues_ne_sont_ni_exportees_ni_ecrasees(): void
    {
        $source = $this->base('source');
        $source->exec('CREATE TABLE users (id INTEGER PRIMARY KEY)');
        $source->exec('CREATE TABLE sessions (id TEXT)');
        $source->exec("INSERT INTO sessions VALUES ('ancienne')");
        $dump = $this->exporter($source, ['sessions']);

        $this->assertStringNotContainsString('sessions', file_get_contents($dump));

        $cible = $this->base('cible');
        $cible->exec('CREATE TABLE sessions (id TEXT)');
        $cible->exec("INSERT INTO sessions VALUES ('connexion-en-cours')");
        $moteur = new MoteurSql($cible);
        $moteur->viderBase(['sessions']);
        $moteur->importer($dump, ['sessions']);

        $this->assertSame('connexion-en-cours', $cible->query('SELECT id FROM sessions')->fetchColumn());
    }

    public function test_le_decoupage_lit_un_dump_mysqldump(): void
    {
        $chemin = $this->dossier.'/mysqldump.sql';
        file_put_contents($chemin, "-- MySQL dump\n/*!40101 SET NAMES utf8 */;\nDROP TABLE IF EXISTS `t`;\nCREATE TABLE `t` (`a` text);\nINSERT INTO `t` VALUES ('it\\'s; ok'),('x\\\\');\n");

        $instructions = iterator_to_array(MoteurSql::instructions($chemin, true), false);

        $this->assertCount(4, $instructions);
        $this->assertSame("INSERT INTO `t` VALUES ('it\\'s; ok'),('x\\\\')", $instructions[3]);
    }

    public function test_analyser_refuse_un_script_sans_les_tables_attendues_ou_tronque(): void
    {
        $chemin = $this->dossier.'/autre.sql';
        file_put_contents($chemin, "CREATE TABLE clients (id int);\n");

        try {
            MoteurSql::analyser($chemin, ['users']);
            $this->fail('Une exception était attendue.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('users', $exception->getMessage());
        }

        file_put_contents($chemin, "CREATE TABLE users (id int);\nINSERT INTO users VALUES ('tronqué");
        $this->expectException(RuntimeException::class);
        MoteurSql::analyser($chemin, ['users']);
    }

    public function test_archive_creee_verifiee_et_documents_restaures(): void
    {
        $source = $this->base('source');
        $source->exec('CREATE TABLE users (id INTEGER PRIMARY KEY)');
        $source->exec('CREATE TABLE migrations (id INTEGER PRIMARY KEY)');
        $dump = $this->exporter($source);

        $documents = $this->dossier.'/documents';
        mkdir($documents.'/uploads/sous dossier', 0755, true);
        file_put_contents($documents.'/uploads/sous dossier/a..b.pdf', 'contenu A');
        file_put_contents($documents.'/uploads/image.png', 'PNG');

        $zip = $this->dossier.'/sauvegarde.zip';
        $manifeste = ArchiveSauvegarde::creer($zip, $dump, $documents, ['type' => 'complete']);

        $this->assertFileExists($zip);
        $this->assertFileDoesNotExist($zip.'.partiel');
        $this->assertSame(2, $manifeste['documents']['nombre']);

        $verification = ArchiveSauvegarde::verifier($zip, $this->dossier, ['users', 'migrations'], false);
        $this->assertTrue($verification['base']);
        $this->assertSame(2, $verification['documents']);

        file_put_contents($documents.'/uploads/image.png', 'modifiée');
        file_put_contents($documents.'/en-trop.pdf', 'à supprimer');

        $this->assertSame(2, ArchiveSauvegarde::restaurerDocuments($zip, $documents));
        $this->assertSame('PNG', file_get_contents($documents.'/uploads/image.png'));
        $this->assertSame('contenu A', file_get_contents($documents.'/uploads/sous dossier/a..b.pdf'));
        $this->assertFileDoesNotExist($documents.'/en-trop.pdf');
        $this->assertCount(0, glob($this->dossier.'/documents.*') ?: []);
    }

    public function test_une_archive_au_dump_modifie_est_refusee(): void
    {
        $chemin = $this->dossier.'/dump.sql';
        file_put_contents($chemin, "CREATE TABLE users (id int);\nCREATE TABLE migrations (id int);\n");
        $zip = $this->dossier.'/s.zip';
        ArchiveSauvegarde::creer($zip, $chemin, null, ['type' => 'base']);

        $archive = new \ZipArchive;
        $archive->open($zip);
        $archive->addFromString(ArchiveSauvegarde::ENTREE_DUMP, "CREATE TABLE users (id int);\nCREATE TABLE migrations (id int);\nDROP TABLE users;\n");
        $archive->close();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('endommagée');
        ArchiveSauvegarde::verifier($zip, $this->dossier, ['users'], false);
    }

    public function test_une_entree_qui_sort_du_dossier_est_refusee(): void
    {
        $zip = $this->dossier.'/piege.zip';
        $archive = new \ZipArchive;
        $archive->open($zip, \ZipArchive::CREATE);
        $archive->addFromString('documents/../../.env', 'APP_KEY=volee');
        $archive->close();

        $this->expectException(RuntimeException::class);
        ArchiveSauvegarde::verifier($zip, $this->dossier);
    }

    public function test_le_verrou_empeche_deux_operations_et_detecte_une_interruption(): void
    {
        $premiere = new EtatOperation($this->dossier);
        $premiere->demarrer('sauvegarde', 'Première', null);

        $seconde = new EtatOperation($this->dossier);
        $this->assertTrue($seconde->operationEnCours());

        try {
            $seconde->demarrer('sauvegarde', 'Seconde', null);
            $this->fail('Le verrou aurait dû refuser la seconde opération.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Première', $exception->getMessage());
        }

        // Processus "tué" : verrou libéré sans terminer().
        $premiere->liberer();
        $etat = $seconde->etat();

        $this->assertSame('echec', $etat['statut']);
        $this->assertTrue($etat['interrompue']);
        $this->assertFalse($seconde->operationEnCours());
    }
}
