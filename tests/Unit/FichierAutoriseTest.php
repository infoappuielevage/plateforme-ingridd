<?php

namespace Tests\Unit;

use App\Rules\FichierAutorise;
use App\Support\FichiersExcel;
use App\Support\TypesFichiers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * App\Rules\FichierAutorise — remplace la règle `mimetypes:` qui refusait
 * des fichiers Excel valides en production (voir son docblock).
 */
class FichierAutoriseTest extends TestCase
{
    protected function fichierReel(string $nom, string $contenu): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'test-fichier-');
        file_put_contents($chemin, $contenu);

        return new UploadedFile($chemin, $nom, null, null, true);
    }

    protected function xlsxReel(string $nom = 'releve.xlsx'): UploadedFile
    {
        $reponse = FichiersExcel::exporter($nom, ['Colonne'], [['valeur']]);
        ob_start();
        $reponse->sendContent();

        return $this->fichierReel($nom, ob_get_clean());
    }

    protected function valider(UploadedFile $fichier, FichierAutorise $regle): \Illuminate\Validation\Validator
    {
        return Validator::make(['fichier' => $fichier], ['fichier' => ['required', 'file', $regle]]);
    }

    public function test_un_vrai_fichier_excel_est_accepte(): void
    {
        $this->assertTrue($this->valider($this->xlsxReel(), TypesFichiers::regle(['tableurs']))->passes());
    }

    public function test_un_fichier_renomme_en_xlsx_est_refuse(): void
    {
        $validation = $this->valider($this->fichierReel('faux.xlsx', "MZ\x90\x00 binaire"), TypesFichiers::regle(['tableurs']));

        $this->assertTrue($validation->fails());
        $this->assertStringContainsString('ne correspond pas à son extension', $validation->errors()->first('fichier'));
    }

    public function test_une_extension_hors_liste_est_refusee_avec_un_message_lisible(): void
    {
        $validation = $this->valider($this->xlsxReel('releve.xlsx'), TypesFichiers::regle(['documents']));

        $this->assertTrue($validation->fails());
        $this->assertStringContainsString('Formats acceptés : PDF, DOC, DOCX, ODT', $validation->errors()->first('fichier'));
        $this->assertStringNotContainsString('application/', $validation->errors()->first('fichier'));
    }

    public function test_un_csv_contenant_du_code_php_est_refuse(): void
    {
        $this->assertTrue($this->valider($this->fichierReel('liste.csv', '<?php echo 1;'), TypesFichiers::regle(['texte']))->fails());
    }

    public function test_un_xls_exporte_en_html_par_un_logiciel_tiers_est_accepte(): void
    {
        $fichier = $this->fichierReel('releve-orange-money.xls', '<table><tr><td>Orange Money</td></tr></table>');

        $this->assertTrue($this->valider($fichier, TypesFichiers::regle(['tableurs']))->passes());
    }

    public function test_les_imports_acceptent_ods_et_xlsm_mais_pas_pdf(): void
    {
        $regle = FichierAutorise::pourExtensions(['xlsx', 'xls', 'xlsm', 'ods']);

        $this->assertSame('XLSX, XLS, XLSM, ODS', $regle->libelleFormats());
        $this->assertTrue($this->valider($this->fichierReel('notes.pdf', '%PDF-1.4'), $regle)->fails());
    }
}
