<?php

namespace App\Support\Sauvegardes;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Lecture / écriture des archives .zip de sauvegarde — refonte des
 * sauvegardes (07/12/2026). Sans dépendance à Laravel (testable seule) :
 * App\Support\Sauvegardes\ServiceSauvegarde s'occupe des chemins, des
 * réglages et des noms de fichiers.
 *
 * Contenu d'une archive :
 *   manifeste.json               description (type, date, version, nombre de
 *                                lignes/fichiers, empreinte SHA-256 du dump)
 *   base-de-donnees/dump.sql     script SQL (si la base est incluse)
 *   documents/...                fichiers déposés (si les documents sont inclus)
 *
 * Les anciennes archives (avant cette refonte : sans manifeste, ou avec
 * base-de-donnees/database.sqlite) restent lisibles et restaurables.
 */
class ArchiveSauvegarde
{
    public const ENTREE_DUMP = 'base-de-donnees/dump.sql';

    public const ENTREE_SQLITE = 'base-de-donnees/database.sqlite';

    public const ENTREE_MANIFESTE = 'manifeste.json';

    public const PREFIXE_DOCUMENTS = 'documents/';

    /**
     * Fichiers publics (08/12/2026) : photos des PV, du personnel et des
     * enseignants, avatars, logo — dossier storage/app/public, jusque-là
     * absent des sauvegardes (seul storage/app/documents y figurait).
     */
    public const PREFIXE_PUBLICS = 'fichiers-publics/';

    /**
     * Extensions déjà compressées : stockées telles quelles dans le zip
     * (sans recompression), ce qui divise fortement le temps de création
     * d'une sauvegarde des documents, sans grossir l'archive.
     */
    protected const DEJA_COMPRESSES = [
        'zip', 'docx', 'xlsx', 'xlsm', 'pptx', 'odt', 'ods', 'odp',
        'jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'mp3', 'rar', '7z', 'gz',
    ];

    /**
     * Crée l'archive. Écrit d'abord dans "<chemin>.partiel" puis renomme :
     * une archive inachevée (serveur arrêté en cours de route) n'apparaît
     * jamais dans la liste comme une sauvegarde valide.
     *
     * @param  string|null  $cheminDump  script SQL déjà produit (ou null : pas de base)
     * @param  string|null  $dossierDocuments  dossier des documents (ou null : pas de documents)
     * @param  array<string, mixed>  $manifeste
     * @param  string|null  $dossierPublics  dossier des fichiers publics (photos, logo) ou null
     * @return array<string, mixed> manifeste final
     */
    public static function creer(string $chemin, ?string $cheminDump, ?string $dossierDocuments, array $manifeste, ?callable $progression = null, ?string $dossierPublics = null): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException("L'extension PHP « zip » n'est pas installée sur ce serveur : impossible de créer une sauvegarde.");
        }

        $partiel = $chemin.'.partiel';
        self::supprimerFichier($partiel);

        $zip = new ZipArchive;

        if ($zip->open($partiel, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Impossible de créer le fichier de sauvegarde (droits d'écriture sur le dossier des sauvegardes ?).");
        }

        try {
            if ($cheminDump !== null) {
                $manifeste['base']['sha256'] = hash_file('sha256', $cheminDump);
                $manifeste['base']['octets'] = filesize($cheminDump);
                $zip->addFile($cheminDump, self::ENTREE_DUMP);
            }

            if ($dossierDocuments !== null) {
                $nombre = 0;
                $octets = 0;

                foreach (self::fichiersDuDossier($dossierDocuments) as $relatif => $absolu) {
                    $entree = self::PREFIXE_DOCUMENTS.$relatif;
                    $zip->addFile($absolu, $entree);

                    if (in_array(strtolower(pathinfo($relatif, PATHINFO_EXTENSION)), self::DEJA_COMPRESSES, true)) {
                        $zip->setCompressionName($entree, ZipArchive::CM_STORE);
                    }

                    $nombre++;
                    $octets += (int) @filesize($absolu);
                }

                $manifeste['documents'] = ['nombre' => $nombre, 'octets' => $octets];
            }

            if ($dossierPublics !== null) {
                $nombre = 0;

                foreach (self::fichiersDuDossier($dossierPublics) as $relatif => $absolu) {
                    // Lien symbolique ou fichier technique éventuels : ignorés.
                    if ($relatif === '.gitignore') {
                        continue;
                    }

                    $entree = self::PREFIXE_PUBLICS.$relatif;
                    $zip->addFile($absolu, $entree);
                    $zip->setCompressionName($entree, ZipArchive::CM_STORE);
                    $nombre++;
                }

                $manifeste['fichiers_publics'] = ['nombre' => $nombre];
            }

            $zip->addFromString(self::ENTREE_MANIFESTE, json_encode($manifeste, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            if ($progression) {
                $progression('Compression et écriture de l\'archive...');
            }

            if (! $zip->close()) {
                throw new RuntimeException("Échec de l'écriture de l'archive (espace disque insuffisant ?) : ".$zip->getStatusString());
            }
        } catch (\Throwable $exception) {
            @$zip->close();
            self::supprimerFichier($partiel);

            throw $exception;
        }

        if (! @rename($partiel, $chemin)) {
            self::supprimerFichier($partiel);

            throw new RuntimeException("Impossible de finaliser le fichier de sauvegarde.");
        }

        return $manifeste;
    }

    /**
     * Vérifie une archive SANS rien modifier : structure du zip, manifeste,
     * empreinte et lisibilité complète du script SQL, présence des tables
     * indispensables. Lève une exception au premier problème.
     *
     * @param  array<int, string>  $tablesObligatoires
     * @return array{base: bool, sqlite: bool, documents: int, manifeste: array<string, mixed>, instructions: int, tables: int}
     */
    public static function verifier(string $chemin, string $dossierTravail, array $tablesObligatoires = [], bool $sqlMysql = true): array
    {
        $zip = self::ouvrir($chemin, true);

        try {
            $manifeste = [];
            $brut = $zip->getFromName(self::ENTREE_MANIFESTE);

            if ($brut !== false) {
                $manifeste = json_decode($brut, true);

                if (! is_array($manifeste)) {
                    throw new RuntimeException('Le fichier manifeste.json de cette sauvegarde est illisible.');
                }
            }

            $contientDump = $zip->locateName(self::ENTREE_DUMP) !== false;
            $contientSqlite = $zip->locateName(self::ENTREE_SQLITE) !== false;
            $documents = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nom = (string) $zip->getNameIndex($i);

                if (str_starts_with($nom, self::PREFIXE_DOCUMENTS) && ! str_ends_with($nom, '/')) {
                    self::verifierNomEntree($nom);
                    $documents++;
                }
            }

            if (isset($manifeste['documents']['nombre']) && (int) $manifeste['documents']['nombre'] !== $documents) {
                throw new RuntimeException("Sauvegarde incomplète : {$documents} document(s) présent(s) sur {$manifeste['documents']['nombre']} annoncé(s).");
            }

            if (! $contientDump && ! $contientSqlite && $documents === 0 && ! isset($manifeste['documents'])) {
                throw new RuntimeException("Ce fichier .zip ne contient ni base de données ni documents : ce n'est pas une sauvegarde de cette plateforme.");
            }
        } finally {
            $zip->close();
        }

        $instructions = 0;
        $tables = 0;

        if ($contientDump) {
            $dump = self::extraireDump($chemin, $dossierTravail);

            try {
                if (isset($manifeste['base']['sha256']) && ! hash_equals((string) $manifeste['base']['sha256'], hash_file('sha256', $dump))) {
                    throw new RuntimeException('La base de données contenue dans cette sauvegarde est endommagée (empreinte différente de celle enregistrée à sa création).');
                }

                $analyse = MoteurSql::analyser($dump, $tablesObligatoires, $sqlMysql);
                $instructions = $analyse['instructions'];
                $tables = count($analyse['tables']);
            } finally {
                self::supprimerFichier($dump);
            }
        }

        return [
            'base' => $contientDump,
            'sqlite' => $contientSqlite,
            'documents' => $documents,
            'manifeste' => $manifeste,
            'instructions' => $instructions,
            'tables' => $tables,
        ];
    }

    /** Extrait le script SQL dans un fichier temporaire (à supprimer par l'appelant). */
    public static function extraireDump(string $chemin, string $dossierTravail, string $entree = self::ENTREE_DUMP): string
    {
        $zip = self::ouvrir($chemin);

        try {
            $source = $zip->getStream($entree);

            if ($source === false) {
                throw new RuntimeException('Cette sauvegarde ne contient pas de base de données.');
            }

            $cible = $dossierTravail.DIRECTORY_SEPARATOR.'.travail-'.bin2hex(random_bytes(6)).'.sql';
            $destination = fopen($cible, 'wb');

            try {
                if (stream_copy_to_stream($source, $destination) === false) {
                    throw new RuntimeException('Lecture de la base de données impossible dans cette sauvegarde (archive endommagée ?).');
                }
            } finally {
                fclose($source);
                fclose($destination);
            }

            return $cible;
        } finally {
            $zip->close();
        }
    }

    /**
     * Remplace le dossier des documents par celui de la sauvegarde :
     * extraction complète dans un dossier voisin, puis échange par
     * renommage. Le dossier actuel n'est supprimé qu'une fois le nouveau en
     * place : en cas d'échec pendant l'extraction, rien n'a changé.
     *
     * @return int nombre de documents restaurés
     */
    public static function restaurerDocuments(string $chemin, string $dossierDocuments, ?callable $progression = null, string $prefixe = self::PREFIXE_DOCUMENTS): int
    {
        $dossierDocuments = rtrim($dossierDocuments, '/\\');
        $parent = dirname($dossierDocuments);
        $suffixe = date('Ymd-His').'-'.bin2hex(random_bytes(3));
        $nouveau = $parent.DIRECTORY_SEPARATOR.basename($dossierDocuments).'.restauration-'.$suffixe;
        $ancien = $parent.DIRECTORY_SEPARATOR.basename($dossierDocuments).'.avant-restauration-'.$suffixe;

        $zip = self::ouvrir($chemin);
        $nombre = 0;

        try {
            if (! @mkdir($nouveau, 0755, true)) {
                throw new RuntimeException("Impossible de préparer la restauration des documents (droits d'écriture ?).");
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nom = (string) $zip->getNameIndex($i);

                if (! str_starts_with($nom, $prefixe) || str_ends_with($nom, '/')) {
                    continue;
                }

                self::verifierNomEntree($nom);

                $cible = $nouveau.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, substr($nom, strlen($prefixe)));

                if (! is_dir(dirname($cible))) {
                    mkdir(dirname($cible), 0755, true);
                }

                $source = $zip->getStream($nom);
                $destination = $source ? fopen($cible, 'wb') : false;

                if (! $source || ! $destination || stream_copy_to_stream($source, $destination) === false) {
                    throw new RuntimeException("Échec de l'extraction de « {$nom} » (archive endommagée ou espace disque insuffisant).");
                }

                fclose($source);
                fclose($destination);
                $nombre++;

                if ($progression && $nombre % 200 === 0) {
                    $progression("Documents restaurés : {$nombre}...");
                }
            }
        } catch (\Throwable $exception) {
            $zip->close();
            self::supprimerDossier($nouveau);

            throw $exception;
        }

        $zip->close();

        if (is_dir($dossierDocuments) && ! @rename($dossierDocuments, $ancien)) {
            self::supprimerDossier($nouveau);

            throw new RuntimeException("Impossible de remplacer le dossier des documents (fichier ouvert ou droits insuffisants). Rien n'a été modifié.");
        }

        if (! @rename($nouveau, $dossierDocuments)) {
            if (is_dir($ancien)) {
                @rename($ancien, $dossierDocuments);
            }
            self::supprimerDossier($nouveau);

            throw new RuntimeException("Impossible de mettre en place les documents restaurés. Les documents d'origine ont été remis en place.");
        }

        if (is_dir($ancien)) {
            self::supprimerDossier($ancien);
        }

        return $nombre;
    }

    /** Vrai si l'archive contient au moins un fichier sous ce préfixe (ex. fichiers publics, absents des anciennes sauvegardes). */
    public static function contientPrefixe(string $chemin, string $prefixe): bool
    {
        $zip = self::ouvrir($chemin);

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nom = (string) $zip->getNameIndex($i);
                if (str_starts_with($nom, $prefixe) && ! str_ends_with($nom, '/')) {
                    return true;
                }
            }

            return false;
        } finally {
            $zip->close();
        }
    }

    /** @return \Generator<string, string> chemin relatif (séparateur /) => chemin absolu */
    public static function fichiersDuDossier(string $dossier): \Generator
    {
        $dossier = rtrim($dossier, '/\\');

        if (! is_dir($dossier)) {
            return;
        }

        $iterateur = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterateur as $fichier) {
            if ($fichier->isFile()) {
                // Séparateur "/" même sous Windows : sinon le zip contient
                // des noms "dossier\fichier" mal relus ailleurs.
                $relatif = str_replace('\\', '/', substr($fichier->getPathname(), strlen($dossier) + 1));

                yield $relatif => $fichier->getPathname();
            }
        }
    }

    public static function tailleDossier(string $dossier): int
    {
        $total = 0;

        foreach (self::fichiersDuDossier($dossier) as $absolu) {
            $total += (int) @filesize($absolu);
        }

        return $total;
    }

    public static function supprimerDossier(string $dossier): void
    {
        if (! is_dir($dossier)) {
            return;
        }

        $iterateur = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterateur as $element) {
            $element->isDir() ? @rmdir($element->getPathname()) : self::supprimerFichier($element->getPathname());
        }

        @rmdir($dossier);
    }

    /** Supprime un fichier s'il existe, sans avertissement s'il est absent. */
    public static function supprimerFichier(string $chemin): void
    {
        if (is_file($chemin)) {
            @unlink($chemin);
        }
    }

    protected static function ouvrir(string $chemin, bool $controleStructure = false): ZipArchive
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException("L'extension PHP « zip » n'est pas installée sur ce serveur.");
        }

        $zip = new ZipArchive;
        $resultat = $zip->open($chemin, $controleStructure ? ZipArchive::CHECKCONS : 0);

        if ($resultat !== true) {
            throw new RuntimeException("Ce fichier n'est pas une archive .zip valide, ou il est endommagé (téléchargement ou envoi incomplet ?).");
        }

        return $zip;
    }

    /** Refuse tout nom d'entrée qui sortirait du dossier des documents. */
    protected static function verifierNomEntree(string $nom): void
    {
        $segments = explode('/', $nom);

        if (in_array('..', $segments, true) || str_contains($nom, '\\') || str_contains($nom, "\0") || str_starts_with($nom, '/') || preg_match('/^[A-Za-z]:/', $nom)) {
            throw new RuntimeException("Entrée suspecte dans l'archive (« {$nom} ») : restauration refusée par sécurité.");
        }
    }
}
