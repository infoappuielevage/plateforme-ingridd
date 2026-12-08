<?php

namespace App\Support;

use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Petit point de passage unique pour l'export/import Excel (.xlsx), demandé
 * par le client pour les Étudiants, Documents, Référentiels et écrans
 * dédiés — s'appuie sur phpoffice/phpspreadsheet, déjà une dépendance du
 * projet (voir composer.json), pour ne jamais répéter sa mécanique dans
 * chaque contrôleur qui exporte ou importe un écran.
 *
 * Volontairement minimal : une seule feuille par fichier, pas de mise en
 * forme avancée (couleurs, formules, figer les volets...) au-delà de l'en-
 * tête en gras et des colonnes ajustées à leur contenu — ces fichiers
 * servent à retravailler des données dans Excel, pas à produire un document
 * présentable.
 */
class FichiersExcel
{
    /**
     * Construit et renvoie en téléchargement un fichier .xlsx à partir d'une
     * simple liste d'en-têtes (ligne 1, en gras) et de lignes de données.
     *
     * @param  array<int, string>  $entetes
     * @param  iterable<int, array<int, mixed>>  $lignes
     */
    public static function exporter(string $nomFichier, array $entetes, iterable $lignes): StreamedResponse
    {
        $feuille = new Spreadsheet;
        $sheet = $feuille->getActiveSheet();

        $sheet->fromArray($entetes, null, 'A1');

        $ligneCourante = 2;
        foreach ($lignes as $ligne) {
            $sheet->fromArray($ligne, null, 'A'.$ligneCourante);
            $ligneCourante++;
        }

        $derniereColonne = $sheet->getHighestColumn();
        $sheet->getStyle('A1:'.$derniereColonne.'1')->getFont()->setBold(true);

        foreach (range('A', $derniereColonne) as $colonne) {
            $sheet->getColumnDimension($colonne)->setAutoSize(true);
        }

        $writer = new Xlsx($feuille);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $nomFichier, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Lit un fichier de tableur déjà envoyé (voir chaque import()) et
     * renvoie ses lignes de DONNÉES, chacune indexée par position de colonne
     * (0, 1, 2...) dans l'ordre du modèle d'import de l'appelant, avec pour
     * clé le numéro de ligne réel dans Excel (pour des messages d'erreur
     * qui correspondent à ce que l'utilisateur voit).
     *
     * Rendu tolérant le 07/12/2026 (les vrais fichiers du client étaient
     * refusés ou mal lus) :
     *  - BONNE FEUILLE : la feuille ouverte à l'enregistrement n'est plus
     *    forcément celle lue (un classeur ouvert sur un onglet de tableau de
     *    bord vide n'importait rien) — avec $colonnes, la feuille dont
     *    l'en-tête correspond le mieux est choisie ; sinon la feuille active
     *    si elle contient des données, ou la première qui en contient ;
     *  - EN-TÊTE PAS FORCÉMENT EN LIGNE 1 : les lignes de titre au-dessus
     *    (titre fusionné, ligne vide...) sont sautées ;
     *  - COLONNES DANS N'IMPORTE QUEL ORDRE : avec $colonnes (alias
     *    d'en-tête par colonne attendue), les colonnes sont retrouvées par
     *    leur NOM, même déplacées ou entourées de colonnes en plus ; sans
     *    correspondance suffisante, lecture par position comme avant ;
     *  - VALEURS PROPRES : une cellule au format date devient « jj/mm/aaaa »
     *    (au lieu d'un nombre de série Excel ou d'un format américain
     *    « 2/1/2018 ») ; un nombre entier devient du texte sans « .0 »
     *    (matricule 1234 → "1234") ; texte débarrassé des espaces en trop ;
     *    une formule qu'il est impossible de recalculer garde sa dernière
     *    valeur enregistrée.
     *
     * Les lignes entièrement vides sont ignorées.
     *
     * $feuille (facultatif) : ne lire QUE l'onglet portant ce nom (casse,
     * accents et espaces ignorés) — classeurs à plusieurs onglets, comme
     * l'import du suivi des étudiants (Etudiants / Parcours / Stages) ;
     * onglet absent = aucune ligne.
     *
     * @param  array<int, array<int, string>>  $colonnes  pour chaque colonne attendue (dans l'ordre du modèle), ses en-têtes possibles
     * @return array<int, array<int, mixed>>
     */
    public static function lireLignes(string $cheminFichier, array $colonnes = [], ?string $feuille = null): array
    {
        $classeur = IOFactory::load($cheminFichier);

        return self::lireClasseur($classeur, $colonnes, $feuille);
    }

    /**
     * Comme lireLignes(), sur un classeur déjà ouvert (pour lire plusieurs
     * onglets sans recharger le fichier à chaque fois).
     *
     * @param  array<int, array<int, string>>  $colonnes
     * @return array<int, array<int, mixed>>
     */
    public static function lireClasseur(Spreadsheet $classeur, array $colonnes = [], ?string $nomFeuille = null): array
    {
        [$feuille, $ligneEntete, $correspondance] = self::choisirFeuille($classeur, $colonnes, $nomFeuille);

        if ($feuille === null) {
            return [];
        }

        $derniereLigne = $feuille->getHighestDataRow();
        $derniereColonne = Coordinate::columnIndexFromString($feuille->getHighestDataColumn());
        $resultat = [];

        for ($numero = $ligneEntete + 1; $numero <= $derniereLigne; $numero++) {
            $brute = [];

            for ($colonne = 1; $colonne <= $derniereColonne; $colonne++) {
                $brute[$colonne - 1] = self::valeurCellule($feuille, $colonne, $numero);
            }

            if (! array_filter($brute, fn ($valeur) => $valeur !== null && $valeur !== '')) {
                continue;
            }

            if ($correspondance !== null) {
                $ligne = [];
                foreach (array_keys($colonnes) as $position) {
                    $ligne[$position] = isset($correspondance[$position]) ? ($brute[$correspondance[$position]] ?? null) : null;
                }
                $resultat[$numero] = $ligne;
            } else {
                $resultat[$numero] = $brute;
            }
        }

        return $resultat;
    }

    /**
     * Convertit une date lue dans un import (texte « jj/mm/aaaa », « j/m/aaaa »,
     * « aaaa-mm-jj », « jj-mm-aaaa », « jj.mm.aaaa », ou numéro de série
     * Excel) en « aaaa-mm-jj » ; null si vide ou illisible.
     */
    public static function date(mixed $valeur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }

        if (is_numeric($valeur) && (float) $valeur > 59 && (float) $valeur < 2958466) {
            return ExcelDate::excelToDateTimeObject((float) $valeur)->format('Y-m-d');
        }

        $valeur = trim((string) $valeur);

        foreach (['d/m/Y', 'j/n/Y', 'Y-m-d', 'd-m-Y', 'j-n-Y', 'd.m.Y', 'j.n.Y'] as $format) {
            $date = \DateTime::createFromFormat('!'.$format, $valeur);
            $erreurs = \DateTime::getLastErrors();

            if ($date !== false && ($erreurs === false || ($erreurs['warning_count'] === 0 && $erreurs['error_count'] === 0))
                && $date->format($format) === $valeur) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /** En-tête simplifié pour comparer : minuscules, sans accents, sans parenthèses ni ponctuation. */
    public static function normaliserEntete(mixed $texte): string
    {
        $texte = preg_replace('/\(.*?\)/u', ' ', (string) $texte);
        $texte = strtolower(Str::ascii((string) $texte));
        $texte = preg_replace('/[^a-z0-9]+/', ' ', $texte);

        return trim(preg_replace('/\s+/', ' ', $texte));
    }

    /**
     * @param  array<int, array<int, string>>  $colonnes
     * @return array{0: Worksheet|null, 1: int, 2: array<int, int>|null} feuille, n° de ligne d'en-tête, position attendue => colonne réelle (null : lecture par position)
     */
    protected static function choisirFeuille(Spreadsheet $classeur, array $colonnes, ?string $nomFeuille = null): array
    {
        $active = $classeur->getActiveSheet();
        $feuilles = array_merge([$active], array_filter($classeur->getAllSheets(), fn ($f) => $f !== $active));

        if ($nomFeuille !== null) {
            $feuilles = array_values(array_filter($feuilles, fn ($f) => self::normaliserEntete($f->getTitle()) === self::normaliserEntete($nomFeuille)));
        }

        // 1. Par les noms de colonnes : la meilleure correspondance, toutes feuilles confondues.
        if ($colonnes !== []) {
            $alias = [];
            foreach ($colonnes as $position => $noms) {
                foreach ($noms as $nom) {
                    $alias[self::normaliserEntete($nom)] = $position;
                }
            }

            $meilleure = [null, 0, null, 0];

            foreach ($feuilles as $feuille) {
                $limite = min($feuille->getHighestDataRow(), 15);
                $largeur = Coordinate::columnIndexFromString($feuille->getHighestDataColumn());

                for ($ligne = 1; $ligne <= $limite; $ligne++) {
                    $correspondance = [];

                    for ($colonne = 1; $colonne <= $largeur; $colonne++) {
                        $entete = self::normaliserEntete(self::valeurCellule($feuille, $colonne, $ligne));

                        if ($entete !== '' && isset($alias[$entete]) && ! isset($correspondance[$alias[$entete]])) {
                            $correspondance[$alias[$entete]] = $colonne - 1;
                        }
                    }

                    if (count($correspondance) > $meilleure[3]) {
                        $meilleure = [$feuille, $ligne, $correspondance, count($correspondance)];
                    }
                }
            }

            // Assez de colonnes reconnues (au moins 2, et au moins la moitié) : lecture par nom.
            if ($meilleure[0] !== null && $meilleure[3] >= max(2, (int) ceil(count($colonnes) / 2))) {
                return [$meilleure[0], $meilleure[1], $meilleure[2]];
            }
        }

        // 2. Par position : feuille active si elle a des données, sinon la première qui en a ;
        //    en-tête = première ligne avec au moins deux cellules remplies (titres au-dessus sautés),
        //    ou une seule pour un fichier d'une seule colonne.
        foreach ($feuilles as $feuille) {
            $limite = min($feuille->getHighestDataRow(), 15);
            $largeur = Coordinate::columnIndexFromString($feuille->getHighestDataColumn());

            for ($ligne = 1; $ligne <= $limite; $ligne++) {
                $remplies = 0;
                for ($colonne = 1; $colonne <= $largeur; $colonne++) {
                    $valeur = self::valeurCellule($feuille, $colonne, $ligne);
                    if ($valeur !== null && $valeur !== '') {
                        $remplies++;
                    }
                }

                if ($remplies >= min(2, $largeur)) {
                    if ($feuille->getHighestDataRow() > $ligne) {
                        return [$feuille, $ligne, null];
                    }

                    break; // en-tête sans données : feuille suivante
                }
            }
        }

        return [null, 1, null];
    }

    protected static function valeurCellule(Worksheet $feuille, int $colonne, int $ligne): mixed
    {
        $coordonnee = Coordinate::stringFromColumnIndex($colonne).$ligne;

        if (! $feuille->cellExists($coordonnee)) {
            return null;
        }

        $cellule = $feuille->getCell($coordonnee);

        try {
            $valeur = $cellule->getCalculatedValue();
        } catch (\Throwable) {
            $valeur = $cellule->getOldCalculatedValue();
        }

        if ($valeur === null) {
            return null;
        }

        if ($valeur instanceof RichText) {
            $valeur = $valeur->getPlainText();
        }

        if (is_bool($valeur)) {
            return $valeur ? '1' : '0';
        }

        if (is_int($valeur) || is_float($valeur)) {
            if (ExcelDate::isDateTime($cellule) && $valeur > 0) {
                try {
                    return ExcelDate::excelToDateTimeObject((float) $valeur)->format('d/m/Y');
                } catch (\Throwable) {
                    // pas une vraie date : traité comme un nombre ci-dessous
                }
            }

            if (is_float($valeur) && floor($valeur) === $valeur && abs($valeur) < 1e15) {
                return (string) (int) $valeur;
            }

            return is_int($valeur) ? (string) $valeur : $valeur;
        }

        $texte = trim(preg_replace('/[\h\x{00A0}]+/u', ' ', (string) $valeur));

        return $texte === '' ? null : $texte;
    }
}
