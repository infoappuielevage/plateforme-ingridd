<?php

namespace App\Support\Sauvegardes;

use PDO;
use RuntimeException;

/**
 * Export / import SQL de la base de données ENTIÈREMENT EN PHP — refonte
 * des sauvegardes (07/12/2026, demande explicite du client).
 *
 * Pourquoi : l'ancienne sauvegarde passait par les programmes `mysqldump`
 * et `mysql` du serveur, lancés en processus externe. Sur un hébergement
 * mutualisé (Bluehost), ces programmes sont souvent bloqués ou introuvables
 * (et `proc_open` lui-même peut être désactivé) : la sauvegarde échouait,
 * et la restauration aussi. Ce moteur n'utilise que PDO, déjà utilisé par
 * Laravel : il fonctionne partout où l'application fonctionne.
 *
 * Volontairement indépendant de Laravel (seulement PDO) : testable seul, et
 * réutilisable. Prend en charge MySQL/MariaDB (production) et SQLite
 * (développement, tests automatisés).
 *
 * Format produit : un script SQL classique (DROP TABLE IF EXISTS + CREATE
 * TABLE + INSERT par paquets), relisible par phpMyAdmin si besoin. L'import
 * accepte aussi les dumps produits par `mysqldump` (anciennes sauvegardes).
 */
class MoteurSql
{
    /** Nombre de lignes par instruction INSERT. */
    protected const LIGNES_PAR_INSERT = 200;

    protected string $driver;

    public function __construct(protected PDO $pdo)
    {
        $this->driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if (! in_array($this->driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException("Base de données \"{$this->driver}\" non prise en charge (seules MySQL/MariaDB et SQLite le sont).");
        }
    }

    public function driver(): string
    {
        return $this->driver;
    }

    /**
     * @return array<int, string> tables de la base (hors vues et tables internes SQLite)
     */
    public function tables(): array
    {
        if ($this->driver === 'mysql') {
            return array_map(
                fn (array $ligne) => (string) array_values($ligne)[0],
                $this->pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_ASSOC)
            );
        }

        return $this->pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Taille approximative des données (octets), pour vérifier l'espace disque avant une sauvegarde. */
    public function tailleEstimee(): int
    {
        if ($this->driver === 'mysql') {
            return (int) $this->pdo->query('SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
        }

        $pages = (int) $this->pdo->query('PRAGMA page_count')->fetchColumn();
        $taillePage = (int) $this->pdo->query('PRAGMA page_size')->fetchColumn();

        return $pages * $taillePage;
    }

    /**
     * Écrit le script SQL complet dans $flux.
     *
     * @param  resource  $flux
     * @param  array<int, string>  $tablesExclues  tables totalement ignorées (structure et données) — sessions, cache...
     * @return array{tables: int, lignes: int}
     */
    public function exporter($flux, array $tablesExclues = []): array
    {
        $this->ecrire($flux, '-- Sauvegarde INGRIDD (moteur PHP) générée le '.date('Y-m-d H:i:s')."\n");
        $this->ecrire($flux, '-- Pilote : '.$this->driver."\n\n");

        if ($this->driver === 'mysql') {
            $this->ecrire($flux, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");
        } else {
            $this->ecrire($flux, "PRAGMA foreign_keys=OFF;\n\n");
        }

        $nombreTables = 0;
        $nombreLignes = 0;
        $tables = $this->tables();

        // MySQL : lecture NON mise en mémoire tampon — les lignes arrivent
        // une à une au lieu de charger toute une table en mémoire (une grosse
        // table d'historique dépasserait sinon la mémoire autorisée par
        // l'hébergeur). Rétabli à la fin, quoi qu'il arrive.
        $tamponAvant = null;
        if ($this->driver === 'mysql') {
            $tamponAvant = $this->pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        }

        try {
            foreach ($tables as $table) {
                if (in_array($table, $tablesExclues, true)) {
                    continue;
                }

                $nombreTables++;
                $nomQuote = $this->identifiant($table);

                $this->ecrire($flux, "-- --------------------------------------------------\n");
                $this->ecrire($flux, "DROP TABLE IF EXISTS {$nomQuote};\n");
                $this->ecrire($flux, rtrim($this->creationTable($table), ";\n ").";\n\n");

                if ($tamponAvant !== null) {
                    $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                }

                $requete = $this->pdo->query('SELECT '.$this->listeColonnes($table)." FROM {$nomQuote}");
                $paquet = [];
                $colonnes = null;

                while (($ligne = $requete->fetch(PDO::FETCH_ASSOC)) !== false) {
                    $colonnes ??= implode(', ', array_map(fn ($c) => $this->identifiant((string) $c), array_keys($ligne)));
                    $paquet[] = '('.implode(', ', array_map(fn ($valeur) => $this->valeur($valeur), $ligne)).')';
                    $nombreLignes++;

                    if (count($paquet) >= self::LIGNES_PAR_INSERT) {
                        $this->ecrire($flux, "INSERT INTO {$nomQuote} ({$colonnes}) VALUES\n".implode(",\n", $paquet).";\n");
                        $paquet = [];
                    }
                }

                if ($paquet !== []) {
                    $this->ecrire($flux, "INSERT INTO {$nomQuote} ({$colonnes}) VALUES\n".implode(",\n", $paquet).";\n");
                }

                $requete->closeCursor();

                if ($tamponAvant !== null) {
                    $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $tamponAvant);
                }

                $this->ecrire($flux, "\n");
            }
        } finally {
            if ($tamponAvant !== null) {
                $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $tamponAvant);
            }
        }

        $this->ecrire($flux, $this->driver === 'mysql' ? "SET FOREIGN_KEY_CHECKS=1;\n" : "PRAGMA foreign_keys=ON;\n");

        return ['tables' => $nombreTables, 'lignes' => $nombreLignes];
    }

    /**
     * Supprime toutes les tables (sauf celles conservées) — préalable à une
     * restauration, pour que la base corresponde EXACTEMENT à la sauvegarde
     * (sinon des tables plus récentes que la sauvegarde resteraient en
     * place et bloqueraient la mise à niveau qui suit).
     *
     * @param  array<int, string>  $tablesConservees
     */
    public function viderBase(array $tablesConservees = []): void
    {
        $this->desactiverContraintes();

        $aSupprimer = array_values(array_diff($this->tables(), $tablesConservees));

        foreach ($this->ordreDeSuppression($aSupprimer) as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS '.$this->identifiant($table));
        }

        $this->reactiverContraintes();
    }

    /**
     * SQLite : tables qui en référencent d'autres supprimées AVANT celles
     * qu'elles référencent. Quand les clés étrangères ne peuvent pas être
     * désactivées (à l'intérieur d'une transaction), supprimer d'abord une
     * table « parente » ferait échouer la suppression de ses « enfants »
     * (« no such table »). MySQL : ordre indifférent (FOREIGN_KEY_CHECKS=0).
     *
     * @param  array<int, string>  $tables
     * @return array<int, string>
     */
    protected function ordreDeSuppression(array $tables): array
    {
        if ($this->driver !== 'sqlite') {
            return $tables;
        }

        $parents = [];

        foreach ($tables as $table) {
            $cles = $this->pdo->query('PRAGMA foreign_key_list('.$this->identifiant($table).')')->fetchAll(PDO::FETCH_ASSOC);
            $parents[$table] = array_values(array_unique(array_filter(
                array_column($cles, 'table'),
                fn ($parent) => $parent !== $table && in_array($parent, $tables, true)
            )));
        }

        $ordre = [];
        $restantes = $tables;

        while ($restantes !== []) {
            // Tables que plus aucune table restante ne référence.
            $libres = array_values(array_filter($restantes, function ($table) use ($restantes, $parents) {
                foreach ($restantes as $autre) {
                    if ($autre !== $table && in_array($table, $parents[$autre], true)) {
                        return false;
                    }
                }

                return true;
            }));

            if ($libres === []) {
                // Références circulaires : le reste dans l'ordre d'origine.
                return array_merge($ordre, $restantes);
            }

            $ordre = array_merge($ordre, $libres);
            $restantes = array_values(array_diff($restantes, $libres));
        }

        return $ordre;
    }

    /**
     * Exécute un script SQL (le nôtre ou un dump `mysqldump`), instruction
     * par instruction, sans tout charger en mémoire.
     *
     * @param  array<int, string>  $tablesIgnorees  instructions visant ces tables sautées (sessions, cache...)
     * @return int nombre d'instructions exécutées
     */
    public function importer(string $cheminScript, array $tablesIgnorees = []): int
    {
        $this->desactiverContraintes();
        $executees = 0;

        // SQLite : quand les clés étrangères restent actives (import à
        // l'intérieur d'une transaction), une ligne ne peut être insérée que
        // si la table qu'elle référence existe déjà. On crée donc d'abord
        // TOUTES les tables (1er passage), puis on insère les données
        // (2e passage). MySQL : un seul passage (FOREIGN_KEY_CHECKS=0).
        $passages = $this->driver === 'sqlite' ? [false, true] : [null];

        try {
            foreach ($passages as $donneesSeulement) {
                foreach (self::instructions($cheminScript, $this->driver === 'mysql') as $instruction) {
                    if ($donneesSeulement !== null && (bool) preg_match('/^INSERT\s/i', $instruction) !== $donneesSeulement) {
                        continue;
                    }

                    if ($this->viseUneTableIgnoree($instruction, $tablesIgnorees)) {
                        continue;
                    }

                    // Les contraintes sont gérées ici (désactivées pendant
                    // tout l'import) : le script ne doit pas les réactiver
                    // entre les deux passages.
                    if ($this->driver === 'sqlite' && preg_match('/^PRAGMA\s+(defer_)?foreign_keys/i', $instruction)) {
                        continue;
                    }

                    $this->pdo->exec($instruction);
                    $executees++;
                }
            }
        } finally {
            $this->reactiverContraintes();
        }

        return $executees;
    }

    /**
     * Découpe un script SQL en instructions (séparateur `;` hors chaînes,
     * identifiants et commentaires), en lisant le fichier ligne à ligne.
     *
     * @param  bool  $echappementsBarreOblique  true pour MySQL (\' dans une chaîne), false pour SQLite
     * @return \Generator<int, string>
     */
    public static function instructions(string $cheminScript, bool $echappementsBarreOblique = true): \Generator
    {
        $flux = @fopen($cheminScript, 'rb');

        if (! $flux) {
            throw new RuntimeException('Impossible de lire le script SQL de la sauvegarde.');
        }

        $tampon = '';
        $delimiteurOuvert = null; // ', ", ` ou "/*" en cours
        $premiereLigne = true;

        try {
            while (($ligne = fgets($flux)) !== false) {
                if ($premiereLigne) {
                    $ligne = preg_replace('/^\xEF\xBB\xBF/', '', $ligne);
                    $premiereLigne = false;
                }

                // Ligne de commentaire hors instruction en cours.
                if ($delimiteurOuvert === null && trim($tampon) === '') {
                    $nette = ltrim($ligne);
                    if ($nette === '' || str_starts_with($nette, '-- ') || rtrim($nette) === '--' || str_starts_with($nette, '#')) {
                        $tampon = '';

                        continue;
                    }
                }

                $longueur = strlen($ligne);
                $debut = 0;

                for ($i = 0; $i < $longueur; $i++) {
                    $c = $ligne[$i];

                    if ($delimiteurOuvert !== null) {
                        if ($delimiteurOuvert === '/*') {
                            if ($c === '*' && ($ligne[$i + 1] ?? '') === '/') {
                                $delimiteurOuvert = null;
                                $i++;
                            }

                            continue;
                        }

                        if ($c === '\\' && $echappementsBarreOblique && $delimiteurOuvert !== '`') {
                            $i++;

                            continue;
                        }

                        if ($c === $delimiteurOuvert) {
                            if (($ligne[$i + 1] ?? '') === $delimiteurOuvert) {
                                $i++; // guillemet doublé ('' ou "")
                            } else {
                                $delimiteurOuvert = null;
                            }
                        }

                        continue;
                    }

                    if ($c === "'" || $c === '"' || $c === '`') {
                        $delimiteurOuvert = $c;
                    } elseif ($c === '/' && ($ligne[$i + 1] ?? '') === '*') {
                        $delimiteurOuvert = '/*';
                        $i++;
                    } elseif ($c === ';') {
                        $instruction = trim($tampon.substr($ligne, $debut, $i - $debut));
                        $tampon = '';
                        $debut = $i + 1;

                        if ($instruction !== '' && ! self::estCommentaireSeul($instruction)) {
                            yield $instruction;
                        }
                    }
                }

                $tampon .= substr($ligne, $debut);
            }

            if ($delimiteurOuvert !== null) {
                throw new RuntimeException('Script SQL incomplet ou endommagé (chaîne ou commentaire non refermé en fin de fichier).');
            }

            $reste = trim($tampon);
            if ($reste !== '' && ! self::estCommentaireSeul($reste)) {
                yield $reste;
            }
        } finally {
            fclose($flux);
        }
    }

    /**
     * Vérifie qu'un script SQL se découpe entièrement sans erreur et
     * contient les tables attendues — appelé AVANT de vider la base lors
     * d'une restauration, pour ne jamais effacer la base au profit d'un
     * fichier inutilisable.
     *
     * @param  array<int, string>  $tablesObligatoires
     * @return array{instructions: int, tables: array<int, string>}
     */
    public static function analyser(string $cheminScript, array $tablesObligatoires = [], bool $echappementsBarreOblique = true): array
    {
        $nombre = 0;
        $tables = [];

        foreach (self::instructions($cheminScript, $echappementsBarreOblique) as $instruction) {
            $nombre++;

            if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"]?([A-Za-z0-9_]+)[`"]?/i', $instruction, $m)) {
                $tables[] = $m[1];
            }
        }

        $manquantes = array_values(array_diff($tablesObligatoires, $tables));

        if ($manquantes !== []) {
            throw new RuntimeException(
                'Ce fichier ne ressemble pas à une sauvegarde de cette plateforme (tables manquantes : '.implode(', ', $manquantes).').'
            );
        }

        return ['instructions' => $nombre, 'tables' => array_values(array_unique($tables))];
    }

    protected static function estCommentaireSeul(string $instruction): bool
    {
        // "/* ... */" pur (mais PAS "/*! ... */", exécuté par MySQL).
        return (bool) preg_match('#^/\*(?!!).*\*/$#s', $instruction);
    }

    /** @param  array<int, string>  $tablesIgnorees */
    protected function viseUneTableIgnoree(string $instruction, array $tablesIgnorees): bool
    {
        if ($tablesIgnorees === []) {
            return false;
        }

        if (! preg_match('/(?:TABLE(?:\s+IF\s+(?:NOT\s+)?EXISTS)?|INTO|TABLES)\s+[`"]?([A-Za-z0-9_]+)[`"]?/i', substr($instruction, 0, 300), $m)) {
            return false;
        }

        return in_array($m[1], $tablesIgnorees, true);
    }

    /**
     * Colonnes à exporter : toutes, sauf les colonnes calculées MySQL
     * (GENERATED), qu'un INSERT refuserait à la restauration.
     */
    protected function listeColonnes(string $table): string
    {
        if ($this->driver !== 'mysql') {
            return '*';
        }

        $requete = $this->pdo->prepare(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND EXTRA NOT LIKE '%GENERATED%' ORDER BY ORDINAL_POSITION"
        );
        $requete->execute([$table]);
        $colonnes = $requete->fetchAll(PDO::FETCH_COLUMN);
        $requete->closeCursor();

        return $colonnes === [] ? '*' : implode(', ', array_map(fn ($c) => $this->identifiant((string) $c), $colonnes));
    }

    protected function creationTable(string $table): string
    {
        if ($this->driver === 'mysql') {
            $ligne = $this->pdo->query('SHOW CREATE TABLE '.$this->identifiant($table))->fetch(PDO::FETCH_NUM);

            return (string) $ligne[1];
        }

        $sql = $this->pdo->prepare("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?");
        $sql->execute([$table]);
        $creation = (string) $sql->fetchColumn();

        // Index SQLite (créés séparément du CREATE TABLE).
        $index = $this->pdo->prepare("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND sql IS NOT NULL");
        $index->execute([$table]);

        foreach ($index->fetchAll(PDO::FETCH_COLUMN) as $creationIndex) {
            $creation .= ";\n".$creationIndex;
        }

        return $creation;
    }

    protected function valeur(mixed $valeur): string
    {
        if ($valeur === null) {
            return 'NULL';
        }

        if (is_bool($valeur)) {
            return $valeur ? '1' : '0';
        }

        if (is_int($valeur) || is_float($valeur)) {
            return (string) $valeur;
        }

        $valeur = (string) $valeur;

        // Données binaires : notation hexadécimale, comprise par MySQL et SQLite.
        if (str_contains($valeur, "\0") || ! mb_check_encoding($valeur, 'UTF-8')) {
            return "X'".bin2hex($valeur)."'";
        }

        return $this->pdo->quote($valeur);
    }

    protected function identifiant(string $nom): string
    {
        return '`'.str_replace('`', '``', $nom).'`';
    }

    protected function desactiverContraintes(): void
    {
        if ($this->driver === 'mysql') {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');

            return;
        }

        // SQLite : "foreign_keys=OFF" est sans effet à l'intérieur d'une
        // transaction ; "defer_foreign_keys" couvre ce cas (contrôle reporté
        // à la validation, quand toutes les tables sont de nouveau en place).
        $this->pdo->exec('PRAGMA foreign_keys=OFF');
        $this->pdo->exec('PRAGMA defer_foreign_keys=ON');
    }

    protected function reactiverContraintes(): void
    {
        $this->pdo->exec($this->driver === 'mysql' ? 'SET FOREIGN_KEY_CHECKS=1' : 'PRAGMA foreign_keys=ON');
    }

    /** @param  resource  $flux */
    protected function ecrire($flux, string $texte): void
    {
        if (fwrite($flux, $texte) === false) {
            throw new RuntimeException("Écriture impossible pendant la sauvegarde (espace disque plein ?).");
        }
    }
}
