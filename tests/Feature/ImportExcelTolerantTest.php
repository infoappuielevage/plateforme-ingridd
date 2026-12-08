<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Niveau;
use App\Models\User;
use App\Support\FichiersExcel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Lecture tolérante des fichiers Excel importés (07/12/2026) — voir
 * App\Support\FichiersExcel::lireLignes(). Reproduit la forme des vrais
 * fichiers du client : classeur ouvert sur un onglet vide, titre fusionné et
 * ligne vide au-dessus de l'en-tête, colonnes dans un autre ordre avec des
 * colonnes en plus, matricule saisi comme nombre, vraie date Excel.
 */
class ImportExcelTolerantTest extends TestCase
{
    use RefreshDatabase;

    protected function classeurClient(): string
    {
        $classeur = new Spreadsheet;
        $classeur->getActiveSheet()->setTitle('Tdb'); // onglet vide, ouvert à l'enregistrement

        $feuille = $classeur->createSheet();
        $feuille->setTitle('Etudiants');
        $feuille->setCellValue('A1', 'BASE DE DONNEES SUIVI DES ETUDIANTS');
        $feuille->mergeCells('A1:H1');
        // ligne 2 vide
        $feuille->fromArray(['N°', 'NOMS', 'PRENOMS', 'Matricules', 'CONTACTS', 'CURSUS', 'Niveau', 'Année académique', "DATE D'ENTREE"], null, 'A3');
        $feuille->fromArray([1, ' BELEM ', 'Abdoul  Aziz', 1234, '76 75 88 15', 'INFO', 'L1', '2025-2026'], null, 'A4');
        $feuille->setCellValue('I4', ExcelDate::PHPToExcel(new \DateTime('2018-01-02')));
        $feuille->getStyle('I4')->getNumberFormat()->setFormatCode('m/d/yyyy'); // format américain
        $feuille->fromArray([2, 'CESSOUMA', 'Dramane', '12-15EG', null, 'INFO', 'L1', '2025-2026'], null, 'A5');

        $classeur->setActiveSheetIndex(0);

        $chemin = tempnam(sys_get_temp_dir(), 'import').'.xlsx';
        (new Xlsx($classeur))->save($chemin);

        return $chemin;
    }

    public function test_les_lignes_sont_lues_par_nom_de_colonne_sur_la_bonne_feuille(): void
    {
        $lignes = FichiersExcel::lireLignes($this->classeurClient(), [
            ['Matricule', 'Matricules'], ['Nom', 'Noms'], ['Prénoms'], ["Date d'entrée"],
        ]);

        // Numéros de ligne réels d'Excel (titre en ligne 1, en-tête en ligne 3).
        $this->assertSame([4, 5], array_keys($lignes));
        // Matricule saisi comme nombre → texte sans ".0" ; espaces nettoyés ;
        // date Excel au format américain → jj/mm/aaaa.
        $this->assertSame(['1234', 'BELEM', 'Abdoul Aziz', '02/01/2018'], $lignes[4]);
        $this->assertSame(['12-15EG', 'CESSOUMA', 'Dramane', null], $lignes[5]);
    }

    public function test_la_conversion_des_dates_accepte_les_formats_courants(): void
    {
        $this->assertSame('2018-01-02', FichiersExcel::date('02/01/2018'));
        $this->assertSame('2018-01-02', FichiersExcel::date('2/1/2018'));
        $this->assertSame('2018-01-02', FichiersExcel::date('2018-01-02'));
        $this->assertSame('2018-01-02', FichiersExcel::date(ExcelDate::PHPToExcel(new \DateTime('2018-01-02'))));
        $this->assertNull(FichiersExcel::date('32/13/2018'));
        $this->assertNull(FichiersExcel::date('pas une date'));
        $this->assertNull(FichiersExcel::date(null));
    }

    public function test_limport_des_etudiants_accepte_un_fichier_du_client(): void
    {
        $admin = User::factory()->admin()->create();
        AnneeAcademique::factory()->create(['libelle' => '2025-2026']);
        Niveau::factory()->create(['code' => 'L1']);
        Filiere::factory()->create(['code' => 'INFO']);

        $chemin = $this->classeurClient();

        $this->actingAs($admin)
            ->post(route('gestion.etudiants.import'), [
                'fichier' => new UploadedFile($chemin, 'Base-de-donnees-Etudiants.xlsx', null, null, true),
            ])
            ->assertSessionHas('resultatImport', fn ($resultat) => $resultat['crees'] === 2 && $resultat['erreurs'] === []);

        $this->assertSame('BELEM', Etudiant::query()->where('matricule', '1234')->value('nom'));
        $this->assertTrue(Etudiant::query()->where('matricule', '12-15EG')->exists());
    }
}
