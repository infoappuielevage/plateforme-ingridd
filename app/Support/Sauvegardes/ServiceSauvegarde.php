<?php

namespace App\Support\Sauvegardes;

use App\Models\Parametre;
use App\Support\Formatage;
use App\Support\SauvegardesVerrouillees;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Cœur des sauvegardes / restaurations — refonte du 07/12/2026 (demande
 * explicite du client : « reconstruit les sauvegardes »).
 *
 * Ce qui change par rapport à l'ancien fonctionnement :
 *
 *  1. La base est exportée/importée EN PHP (MoteurSql) : plus besoin des
 *     programmes mysqldump/mysql, souvent indisponibles sur un hébergement
 *     mutualisé. mysqldump reste utilisable si son chemin est renseigné dans
 *     Administration > Paramètres > Sauvegardes (repli automatique sur le
 *     moteur PHP s'il échoue).
 *  2. Trois types de sauvegarde : « base » (légère, rapide), « documents »
 *     (lourde), « complète » (les deux). La base peut ainsi être sauvegardée
 *     chaque jour sans recopier chaque jour tous les documents.
 *  3. L'archive est écrite DIRECTEMENT à sa place définitive (plus de copie
 *     temporaire qui doublait l'espace disque utilisé), après un contrôle de
 *     l'espace libre.
 *  4. Les tables techniques (sessions de connexion, cache, file d'attente)
 *     ne sont ni sauvegardées ni écrasées : restaurer une sauvegarde ne
 *     déconnecte plus personne.
 *  5. Restauration au choix (base, documents, ou les deux), toujours
 *     précédée d'une vérification complète de l'archive et d'une sauvegarde
 *     de sécurité de l'état actuel ; suivie de la mise à niveau de la base
 *     (migrations) si la sauvegarde est plus ancienne que l'application.
 */
class ServiceSauvegarde
{
    public const TYPES = [
        'base' => ['libelle' => 'Base de données', 'icone' => 'bi-database', 'base' => true, 'documents' => false],
        'documents' => ['libelle' => 'Documents', 'icone' => 'bi-folder2-open', 'base' => false, 'documents' => true],
        'complete' => ['libelle' => 'Complète', 'icone' => 'bi-archive', 'base' => true, 'documents' => true],
    ];

    /**
     * Tables techniques jamais sauvegardées ni écrasées : sessions de
     * connexion (les écraser déconnectait tout le monde), cache et file
     * d'attente (sans valeur à restaurer).
     */
    public const TABLES_EXCLUES = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches'];

    /** Tables qu'une sauvegarde de CETTE plateforme contient forcément. */
    public const TABLES_OBLIGATOIRES = ['users', 'migrations'];

    /** Marge de sécurité ajoutée à l'espace disque estimé nécessaire. */
    protected const MARGE_OCTETS = 20 * 1024 * 1024;

    public function disque(): Filesystem
    {
        return Storage::disk('sauvegardes');
    }

    public function dossier(): string
    {
        $dossier = rtrim($this->disque()->path(''), '/\\');

        if (! is_dir($dossier)) {
            @mkdir($dossier, 0755, true);
        }

        return $dossier;
    }

    public function dossierDocuments(): string
    {
        return rtrim(Storage::disk('documents')->path(''), '/\\');
    }

    /** Dossier des fichiers publics (photos, avatars, logo) : storage/app/public. */
    public function dossierPublics(): string
    {
        return rtrim(Storage::disk('public')->path(''), '/\\');
    }

    public function etat(): EtatOperation
    {
        return new EtatOperation($this->dossier());
    }

    /** projet | base | documents | complete | inconnu */
    public static function typeDuFichier(string $nom): string
    {
        if (str_starts_with($nom, 'projet-')) {
            return 'projet';
        }

        if (preg_match('/^sauvegarde-(base|documents|complete)-/', $nom, $m)) {
            return $m[1];
        }

        // Anciennes sauvegardes (avant le 07/12/2026) : base + documents.
        if (str_starts_with($nom, 'sauvegarde-')) {
            return 'complete';
        }

        return 'inconnu';
    }

    public static function estImportee(string $nom): bool
    {
        return str_contains($nom, '-importee-');
    }

    public static function estDeSecurite(string $nom): bool
    {
        return str_contains($nom, '-securite-');
    }

    /** Un nom venu de l'URL ne doit jamais permettre de sortir du dossier. */
    public static function nomValide(string $nom): bool
    {
        return $nom !== ''
            && ! str_contains($nom, '/')
            && ! str_contains($nom, '\\')
            && ! str_starts_with($nom, '.')
            && str_ends_with(strtolower($nom), '.zip');
    }

    public function nomFichier(string $type, string $marque = ''): string
    {
        return 'sauvegarde-'.$type.'-'.($marque !== '' ? $marque.'-' : '')
            .now()->format('Y-m-d-His').'-'.substr(bin2hex(random_bytes(3)), 0, 6).'.zip';
    }

    /**
     * Crée une sauvegarde du type demandé.
     *
     * @return array{fichier: string, manifeste: array<string, mixed>, avertissements: array<int, string>, taille: int}
     */
    public function creer(string $type, ?EtatOperation $suivi = null, string $marque = ''): array
    {
        $definition = self::TYPES[$type] ?? throw new RuntimeException("Type de sauvegarde inconnu : {$type}.");
        $dossier = $this->dossier();
        $this->nettoyerDebris();

        $suivi?->etape('Contrôle de l\'espace disque...');
        $this->verifierEspace($definition['base'], $definition['documents']);

        $nom = $this->nomFichier($type, $marque);
        $avertissements = [];
        $cheminDump = null;

        $manifeste = [
            'application' => 'INGRIDD — Archives & Documents',
            'format' => 2,
            'type' => $type,
            'cree_le' => now()->toIso8601String(),
            'version_application' => $this->versionApplication(),
            'base' => null,
            'documents' => null,
        ];

        try {
            if ($definition['base']) {
                $suivi?->etape('Export de la base de données...');
                $cheminDump = $dossier.DIRECTORY_SEPARATOR.'.travail-'.bin2hex(random_bytes(6)).'.sql';
                $manifeste['base'] = $this->exporterBase($cheminDump, $avertissements);
            }

            if ($definition['documents']) {
                $suivi?->etape('Ajout des documents à l\'archive...');
            }

            $manifeste = ArchiveSauvegarde::creer(
                $dossier.DIRECTORY_SEPARATOR.$nom,
                $cheminDump,
                $definition['documents'] ? $this->dossierDocuments() : null,
                $manifeste,
                fn (string $etape) => $suivi?->etape($etape),
                $definition['documents'] ? $this->dossierPublics() : null,
            );
        } finally {
            if ($cheminDump !== null) {
                ArchiveSauvegarde::supprimerFichier($cheminDump);
            }
        }

        return [
            'fichier' => $nom,
            'manifeste' => $manifeste,
            'avertissements' => $avertissements,
            'taille' => (int) @filesize($dossier.DIRECTORY_SEPARATOR.$nom),
        ];
    }

    /**
     * @param  array<int, string>  $avertissements
     * @return array<string, mixed>
     */
    public function exporterBase(string $cible, array &$avertissements = []): array
    {
        $connexion = DB::connection();
        $driver = $connexion->getDriverName();
        $cheminMysqldump = trim((string) Parametre::actuel()->mysqldump_chemin);

        if (in_array($driver, ['mysql', 'mariadb'], true) && $cheminMysqldump !== '') {
            try {
                $this->exporterAvecMysqldump($cheminMysqldump, $cible);

                return ['moteur' => 'mysqldump', 'driver' => $driver];
            } catch (\Throwable $exception) {
                $avertissements[] = 'mysqldump a échoué ('.$exception->getMessage().') : la base a été exportée avec le moteur intégré.';
            }
        }

        $flux = @fopen($cible, 'wb');

        if (! $flux) {
            throw new RuntimeException("Impossible d'écrire le fichier de travail de la sauvegarde (droits ou espace disque).");
        }

        try {
            $resultat = (new MoteurSql($connexion->getPdo()))->exporter($flux, self::TABLES_EXCLUES);
        } finally {
            fclose($flux);
        }

        return ['moteur' => 'php', 'driver' => $driver] + $resultat;
    }

    protected function exporterAvecMysqldump(string $binaire, string $cible): void
    {
        $config = DB::connection()->getConfig();

        $commande = [
            $binaire,
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? 3306),
            '--user='.($config['username'] ?? ''),
            '--single-transaction',
            '--skip-lock-tables',
            '--default-character-set=utf8mb4',
            '--result-file='.$cible,
        ];

        foreach (self::TABLES_EXCLUES as $table) {
            $commande[] = '--ignore-table='.$config['database'].'.'.$table;
        }

        $commande[] = $config['database'];
        $motDePasse = (string) ($config['password'] ?? '');
        $environnement = $motDePasse === '' ? null : ['MYSQL_PWD' => $motDePasse];

        if ($motDePasse === '') {
            $commande[] = '--password=';
        }

        $processus = new Process($commande, null, $environnement);
        $processus->setTimeout(900);
        $processus->run();

        if (! $processus->isSuccessful() || ! is_file($cible) || filesize($cible) === 0) {
            throw new RuntimeException(trim($processus->getErrorOutput() ?: $processus->getOutput()) ?: 'aucun contenu produit');
        }
    }

    /**
     * Refuse de commencer si l'espace libre ne suffit visiblement pas
     * (fichier de travail SQL + archive). Un disque plein en cours de
     * sauvegarde peut bloquer la base elle-même, et donc tout le site.
     */
    public function verifierEspace(bool $base, bool $documents): void
    {
        $libre = $this->espaceLibre();

        if ($libre === null) {
            return; // disk_free_space() désactivée par l'hébergeur : contrôle impossible.
        }

        $necessaire = self::MARGE_OCTETS;

        if ($base) {
            try {
                $necessaire += 2 * (int) ((new MoteurSql(DB::connection()->getPdo()))->tailleEstimee() * 1.2);
            } catch (\Throwable) {
                // Estimation impossible : on garde la marge seule.
            }
        }

        if ($documents) {
            $necessaire += ArchiveSauvegarde::tailleDossier($this->dossierDocuments()) + ArchiveSauvegarde::tailleDossier($this->dossierPublics());
        }

        if ($libre < $necessaire) {
            throw new RuntimeException(
                'Espace disque insuffisant pour cette sauvegarde : environ '.Formatage::octets($necessaire)
                .' nécessaires, '.Formatage::octets($libre).' disponibles. Supprimez d\'anciennes sauvegardes (après les avoir téléchargées) puis réessayez.'
            );
        }
    }

    public function espaceLibre(): ?int
    {
        if (! function_exists('disk_free_space')) {
            return null;
        }

        $libre = @disk_free_space($this->dossier());

        return $libre === false ? null : (int) $libre;
    }

    /** Espace occupé par toutes les sauvegardes (octets). */
    public function espaceUtilise(): int
    {
        $total = 0;

        foreach ($this->fichiersZip() as $nom) {
            $total += (int) @filesize($this->dossier().DIRECTORY_SEPARATOR.$nom);
        }

        return $total;
    }

    /**
     * Garde les N plus récentes de CHAQUE type (base / documents / complète),
     * sans jamais toucher aux sauvegardes verrouillées, importées depuis un
     * ordinateur, ni aux sauvegardes du projet (purgées par leur propre
     * commande).
     *
     * @return int nombre de sauvegardes supprimées
     */
    public function purger(int $conserver): int
    {
        if ($conserver <= 0) {
            return 0;
        }

        $verrouillees = SauvegardesVerrouillees::liste();
        $supprimees = 0;

        foreach (array_keys(self::TYPES) as $type) {
            $candidates = collect($this->fichiersZip())
                ->filter(fn (string $nom) => self::typeDuFichier($nom) === $type)
                ->reject(fn (string $nom) => self::estImportee($nom) || in_array($nom, $verrouillees, true))
                ->sortByDesc(fn (string $nom) => (int) @filemtime($this->dossier().DIRECTORY_SEPARATOR.$nom))
                ->values();

            foreach ($candidates->slice($conserver) as $nom) {
                if (@unlink($this->dossier().DIRECTORY_SEPARATOR.$nom)) {
                    $supprimees++;
                }
            }
        }

        return $supprimees;
    }

    /** @return array<string, mixed> résultat de ArchiveSauvegarde::verifier() */
    public function verifier(string $nom): array
    {
        $chemin = $this->cheminExistant($nom);

        return ArchiveSauvegarde::verifier($chemin, $this->dossier(), self::TABLES_OBLIGATOIRES, $this->sqlStyleMysql());
    }

    /**
     * Restaure la base et/ou les documents depuis une sauvegarde.
     *
     * @return array<int, string> compte rendu des étapes
     */
    /**
     * $securite = false : pas de sauvegarde de sécurité de l'état actuel
     * (utilisé par la commande ingridd:restaurer quand la base est vide ou
     * hors d'usage — il n'y a rien à protéger, et l'export échouerait).
     */
    public function restaurer(string $nom, bool $base, bool $documents, ?EtatOperation $suivi = null, bool $securite = true): array
    {
        if (! $base && ! $documents) {
            throw new RuntimeException('Choisissez au moins un élément à restaurer (base de données et/ou documents).');
        }

        $chemin = $this->cheminExistant($nom);
        $compteRendu = [];

        $suivi?->etape('Vérification complète de la sauvegarde...');
        $verification = ArchiveSauvegarde::verifier($chemin, $this->dossier(), self::TABLES_OBLIGATOIRES, $this->sqlStyleMysql());

        if ($base && ! $verification['base'] && ! $verification['sqlite']) {
            throw new RuntimeException('Cette sauvegarde ne contient pas de base de données.');
        }

        if ($base && ! $verification['base'] && DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Cette ancienne sauvegarde contient une base SQLite, incompatible avec la base MySQL de ce serveur.');
        }

        if ($documents && $verification['documents'] === 0 && ! isset($verification['manifeste']['documents'])) {
            throw new RuntimeException('Cette sauvegarde ne contient pas de documents.');
        }

        $compteRendu[] = 'Sauvegarde vérifiée : '.($verification['base'] ? "{$verification['tables']} tables" : 'pas de base').", {$verification['documents']} document(s).";

        $typeSecurite = $base && $documents ? 'complete' : ($base ? 'base' : 'documents');
        $fichierSecurite = null;
        if ($securite) {
            $suivi?->etape('Sauvegarde de sécurité de l\'état actuel...');
            $fichierSecurite = $this->creer($typeSecurite, null, 'securite')['fichier'];
            $compteRendu[] = "Sauvegarde de sécurité de l'état actuel créée : {$fichierSecurite}.";
        }

        if ($documents) {
            $suivi?->etape('Restauration des documents...');
            $nombre = ArchiveSauvegarde::restaurerDocuments($chemin, $this->dossierDocuments(), fn (string $etape) => $suivi?->etape($etape));
            $compteRendu[] = "Documents restaurés : {$nombre}.";

            // Photos et logo : seulement si l'archive les contient (les
            // sauvegardes antérieures au 08/12/2026 ne les ont pas — on ne
            // vide alors surtout pas le dossier actuel).
            if (ArchiveSauvegarde::contientPrefixe($chemin, ArchiveSauvegarde::PREFIXE_PUBLICS)) {
                $suivi?->etape('Restauration des photos et du logo...');
                $nombre = ArchiveSauvegarde::restaurerDocuments($chemin, $this->dossierPublics(), null, ArchiveSauvegarde::PREFIXE_PUBLICS);
                $compteRendu[] = "Photos et logo restaurés : {$nombre}.";
            }
        }

        if ($base) {
            $suivi?->etape('Restauration de la base de données...');

            try {
                $this->restaurerBase($chemin, $verification['base']);
            } catch (\Throwable $exception) {
                throw new RuntimeException(
                    'Échec pendant la restauration de la base : '.$exception->getMessage()
                    .($fichierSecurite ? " — pour revenir à l'état d'avant, restaurez la sauvegarde de sécurité « {$fichierSecurite} »." : ''),
                    0,
                    $exception
                );
            }

            $compteRendu[] = 'Base de données restaurée.';

            if (($recreees = $this->recreerTablesTechniques()) !== []) {
                $compteRendu[] = 'Tables techniques recréées : '.implode(', ', $recreees).'.';
            }

            $suivi?->etape('Mise à niveau de la base (migrations)...');
            Artisan::call('migrate', ['--force' => true]);
            $sortie = trim(Artisan::output());
            $compteRendu[] = 'Mise à niveau : '.($sortie !== '' && ! str_contains($sortie, 'Nothing to migrate') ? 'migrations appliquées.' : 'déjà à jour.');
        }

        try {
            Artisan::call('optimize:clear');
        } catch (\Throwable) {
            // Sans gravité : les caches se reconstruisent d'eux-mêmes.
        }

        return $compteRendu;
    }

    /**
     * Les tables techniques (sessions, cache, files d'attente) ne sont jamais
     * dans les sauvegardes (TABLES_EXCLUES). Une restauration sur une base
     * neuve ou vidée (perte de la base, nouveau serveur) les laisserait donc
     * absentes — et les migrations, déjà marquées comme passées, ne les
     * recréeraient pas : connexion impossible. On les recrée ici, vides, à
     * l'identique des migrations 0001_01_01_00000*.
     *
     * @return array<int, string> tables recréées
     */
    public function recreerTablesTechniques(): array
    {
        $schema = \Illuminate\Support\Facades\Schema::getFacadeRoot();
        $definitions = [
            'sessions' => function ($table) {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            },
            'cache' => function ($table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration');
            },
            'cache_locks' => function ($table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->integer('expiration');
            },
            'jobs' => function ($table) {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            },
            'job_batches' => function ($table) {
                $table->string('id')->primary();
                $table->string('name');
                $table->integer('total_jobs');
                $table->integer('pending_jobs');
                $table->integer('failed_jobs');
                $table->longText('failed_job_ids');
                $table->mediumText('options')->nullable();
                $table->integer('cancelled_at')->nullable();
                $table->integer('created_at');
                $table->integer('finished_at')->nullable();
            },
        ];

        $recreees = [];
        foreach ($definitions as $table => $definition) {
            if (! $schema->hasTable($table)) {
                $schema->create($table, $definition);
                $recreees[] = $table;
            }
        }

        return $recreees;
    }

    protected function restaurerBase(string $chemin, bool $contientDump): void
    {
        if (! $contientDump) {
            // Ancienne sauvegarde SQLite (fichier de base complet).
            $cible = DB::connection()->getConfig('database');
            $source = ArchiveSauvegarde::extraireDump($chemin, $this->dossier(), ArchiveSauvegarde::ENTREE_SQLITE);
            DB::disconnect();

            if (! @copy($source, $cible)) {
                ArchiveSauvegarde::supprimerFichier($source);

                throw new RuntimeException('Impossible de remplacer le fichier de la base SQLite.');
            }

            ArchiveSauvegarde::supprimerFichier($source);
            DB::reconnect();

            return;
        }

        $dump = ArchiveSauvegarde::extraireDump($chemin, $this->dossier());

        try {
            $moteur = new MoteurSql(DB::connection()->getPdo());
            $moteur->viderBase(self::TABLES_EXCLUES);
            $moteur->importer($dump, self::TABLES_EXCLUES);
        } finally {
            ArchiveSauvegarde::supprimerFichier($dump);
        }
    }

    /**
     * Ajoute une sauvegarde envoyée depuis l'ordinateur (.zip d'une
     * sauvegarde, ou .sql d'une base) à la liste, après vérification.
     *
     * @return string nom donné à la sauvegarde importée
     */
    public function importer(string $cheminEnvoye, string $nomOriginal): string
    {
        $dossier = $this->dossier();
        $extension = strtolower(pathinfo($nomOriginal, PATHINFO_EXTENSION));

        if ($extension === 'sql') {
            MoteurSql::analyser($cheminEnvoye, self::TABLES_OBLIGATOIRES, $this->sqlStyleMysql());

            $nom = $this->nomFichier('base', 'importee');
            ArchiveSauvegarde::creer($dossier.DIRECTORY_SEPARATOR.$nom, $cheminEnvoye, null, [
                'application' => 'INGRIDD — Archives & Documents',
                'format' => 2,
                'type' => 'base',
                'cree_le' => now()->toIso8601String(),
                'importee_depuis' => $nomOriginal,
                'base' => ['moteur' => 'import'],
                'documents' => null,
            ]);

            return $nom;
        }

        if ($extension !== 'zip') {
            throw new RuntimeException('Seuls les fichiers .zip (sauvegarde de la plateforme) ou .sql (base de données) sont acceptés.');
        }

        $verification = ArchiveSauvegarde::verifier($cheminEnvoye, $dossier, self::TABLES_OBLIGATOIRES, $this->sqlStyleMysql());
        $avecBase = $verification['base'] || $verification['sqlite'];
        $avecDocuments = $verification['documents'] > 0 || isset($verification['manifeste']['documents']);
        $type = $avecBase && $avecDocuments ? 'complete' : ($avecBase ? 'base' : 'documents');

        $nom = $this->nomFichier($type, 'importee');

        if (! @rename($cheminEnvoye, $dossier.DIRECTORY_SEPARATOR.$nom) && ! @copy($cheminEnvoye, $dossier.DIRECTORY_SEPARATOR.$nom)) {
            throw new RuntimeException("Impossible d'enregistrer la sauvegarde envoyée (droits ou espace disque).");
        }

        return $nom;
    }

    /**
     * @return array<int, array<string, mixed>> sauvegardes, plus récentes d'abord
     */
    public function lister(): array
    {
        $verrouillees = SauvegardesVerrouillees::liste();
        $telechargements = SuiviCopiesExternes::liste();
        $dossier = $this->dossier();

        return collect($this->fichiersZip())
            ->map(function (string $nom) use ($dossier, $verrouillees, $telechargements) {
                $horodatage = (int) @filemtime($dossier.DIRECTORY_SEPARATOR.$nom);
                $type = self::typeDuFichier($nom);

                return [
                    'nom' => $nom,
                    'type' => $type,
                    'libelle_type' => $type === 'projet' ? 'Projet' : (self::TYPES[$type]['libelle'] ?? 'Inconnu'),
                    'icone' => $type === 'projet' ? 'bi-file-earmark-zip' : (self::TYPES[$type]['icone'] ?? 'bi-question-circle'),
                    'contient_base' => in_array($type, ['base', 'complete', 'inconnu'], true),
                    'contient_documents' => in_array($type, ['documents', 'complete', 'inconnu'], true),
                    'importee' => self::estImportee($nom),
                    'securite' => self::estDeSecurite($nom),
                    'octets' => (int) @filesize($dossier.DIRECTORY_SEPARATOR.$nom),
                    'taille' => Formatage::octets((int) @filesize($dossier.DIRECTORY_SEPARATOR.$nom)),
                    'horodatage' => $horodatage,
                    'date' => Carbon::createFromTimestamp($horodatage)->format('d/m/Y H:i'),
                    'verrouillee' => in_array($nom, $verrouillees, true),
                    'telechargee_le' => isset($telechargements[$nom]) ? Carbon::parse($telechargements[$nom])->format('d/m/Y H:i') : null,
                ];
            })
            ->sortByDesc('horodatage')
            ->values()
            ->all();
    }

    /** Date de la plus récente sauvegarde parmi les types donnés (null si aucune). */
    public function derniere(string ...$types): ?Carbon
    {
        $horodatage = collect($this->fichiersZip())
            ->filter(fn (string $nom) => in_array(self::typeDuFichier($nom), $types, true))
            ->map(fn (string $nom) => (int) @filemtime($this->dossier().DIRECTORY_SEPARATOR.$nom))
            ->max();

        return $horodatage ? Carbon::createFromTimestamp($horodatage) : null;
    }

    /**
     * Rattrapage sans planificateur : sur un hébergement où la tâche cron
     * n'est pas (ou plus) configurée, les sauvegardes automatiques ne se
     * font jamais. Appelée à l'ouverture du tableau de bord par un
     * administrateur : si le planificateur est arrêté et qu'une sauvegarde
     * automatique est en retard selon la fréquence réglée, elle est lancée
     * en arrière-plan (après l'affichage de la page).
     *
     * @return string|null type lancé, ou null
     */
    public function rattraperSiNecessaire(): ?string
    {
        // Jamais pendant les tests automatisés (le tableau de bord y est
        // ouvert des dizaines de fois, sur de vrais dossiers).
        if (app()->runningUnitTests() || Planificateur::estActif() || $this->etat()->operationEnCours()) {
            return null;
        }

        $parametres = Parametre::actuel();

        $aFaire = null;

        if ($this->estEnRetard($this->derniere('base', 'complete'), (string) $parametres->frequence_sauvegarde_auto)) {
            $aFaire = 'base';
        } elseif ($this->estEnRetard($this->derniere('documents', 'complete'), $parametres->frequenceSauvegardeDocumentsEffective())) {
            $aFaire = 'documents';
        }

        if ($aFaire === null) {
            return null;
        }

        $etat = $this->etat();

        try {
            $etat->demarrer('sauvegarde', 'Sauvegarde automatique ('.self::TYPES[$aFaire]['libelle'].') — rattrapage', 'Automatique');
        } catch (\Throwable) {
            return null;
        }

        $dejaLance = false;

        app()->terminating(function () use ($etat, $aFaire, $parametres, &$dejaLance) {
            if ($dejaLance) {
                return;
            }

            $dejaLance = true;
            $this->executerEnArrierePlan($etat, function (EtatOperation $etat) use ($aFaire, $parametres) {
                $resultat = $this->creer($aFaire, $etat);
                $this->purger((int) ($parametres->retention_sauvegardes_nombre ?: 10));

                return ["Sauvegarde automatique créée : {$resultat['fichier']}.", $resultat['fichier']];
            });
        });

        return $aFaire;
    }

    public function estEnRetard(?Carbon $derniere, string $frequence): bool
    {
        if ($derniere === null) {
            return true;
        }

        $heures = match ($frequence) {
            'hebdomadaire' => 24 * 8,
            'mensuelle' => 24 * 32,
            'annuelle' => 24 * 367,
            default => 26,
        };

        return $derniere->lt(now()->subHours($heures));
    }

    /**
     * Exécute $travail (qui renvoie [message, fichier|null]) en tenant à jour
     * l'état de l'opération, sans jamais laisser remonter d'exception.
     */
    public function executerEnArrierePlan(EtatOperation $etat, \Closure $travail): bool
    {
        ignore_user_abort(true);

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        @ini_set('memory_limit', '512M');

        try {
            [$message, $fichier] = $travail($etat);
            $etat->terminer(true, $message, $fichier);

            return true;
        } catch (\Throwable $exception) {
            report($exception);
            $etat->terminer(false, $exception->getMessage());

            return false;
        }
    }

    public function cheminExistant(string $nom): string
    {
        if (! self::nomValide($nom)) {
            throw new RuntimeException('Nom de sauvegarde invalide.');
        }

        $chemin = $this->dossier().DIRECTORY_SEPARATOR.$nom;

        if (! is_file($chemin)) {
            throw new RuntimeException("Sauvegarde introuvable : {$nom}.");
        }

        return $chemin;
    }

    /** @return array<int, string> noms des fichiers .zip du dossier des sauvegardes */
    public function fichiersZip(): array
    {
        return collect(glob($this->dossier().DIRECTORY_SEPARATOR.'*.zip') ?: [])
            ->map(fn (string $chemin) => basename($chemin))
            ->values()
            ->all();
    }

    /** Supprime les fichiers de travail laissés par une opération interrompue. */
    public function nettoyerDebris(): void
    {
        // Seuls les fichiers de plus de 6 heures sont supprimés : ceux d'une
        // opération réellement en cours (plus récents) ne sont jamais touchés.
        foreach (array_merge(
            glob($this->dossier().DIRECTORY_SEPARATOR.'.travail-*') ?: [],
            glob($this->dossier().DIRECTORY_SEPARATOR.'*.partiel') ?: [],
        ) as $chemin) {
            if (is_file($chemin) && filemtime($chemin) < time() - 6 * 3600) {
                ArchiveSauvegarde::supprimerFichier($chemin);
            }
        }
    }

    protected function sqlStyleMysql(): bool
    {
        return DB::connection()->getDriverName() !== 'sqlite';
    }

    protected function versionApplication(): ?string
    {
        $chemin = storage_path('app/version.txt');

        return is_file($chemin) ? trim((string) file_get_contents($chemin)) : null;
    }
}
