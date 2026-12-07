<?php

namespace App\Support;

use App\Models\User;
use App\Support\Sauvegardes\ServiceSauvegarde;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Données de démonstration — repérage et nettoyage (07/12/2026, demande
 * explicite du client : « la suppression des fichiers démo est-elle prise en
 * compte une fois déployé ? »).
 *
 * Les seeders de démonstration (DocumentSeeder, GestionFinanciereDemoSeeder,
 * UserSeeder, RessourcesHumainesDemoSeeder, ChampSupplementaireSeeder,
 * SauvegardeDemoSeeder) laissent des marqueurs reconnaissables : une
 * description/observation précise, le domaine e-mail « @ingridd.local », un
 * libellé « Démo — », un nom de fichier « sauvegarde-demo-* ». Cette classe
 * s'appuie UNIQUEMENT sur ces marqueurs — jamais sur des dates ou des
 * ressemblances — pour ne jamais toucher à une donnée réelle.
 *
 * Le repérage des fiches parentes (sessions, PV, réunions, étudiants...)
 * se fait à partir de la structure réelle de la base : une fiche parente
 * n'est supprimée que si TOUS ses fichiers sont des documents de
 * démonstration (une fiche contenant au moins un vrai document est
 * conservée).
 *
 * Le compte administrateur par défaut (admin@ingridd.local) n'est jamais
 * supprimé : on signale seulement s'il a encore le mot de passe d'origine.
 */
class DonneesDemo
{
    public const DESCRIPTION_DOCUMENTS = 'Document de démonstration (généré par DocumentSeeder%';

    public const MARQUEUR_FINANCES = '%généré par GestionFinanciereDemoSeeder%';

    public const DOMAINE_DEMO = '@ingridd.local';

    public const ADMIN_PAR_DEFAUT = 'admin@ingridd.local';

    /** Colonnes de texte où GestionFinanciereDemoSeeder dépose son marqueur. */
    protected const COLONNES_MARQUEUR = ['observation', 'observations', 'objet'];

    /**
     * Inventaire sans rien modifier.
     *
     * @return array{documents: int, fichiers_documents: int, fiches: array<string, int>, comptes: Collection<int, User>, fiches_rh: int, champs: int, sauvegardes: array<int, string>, total: int}
     */
    public function inventaire(): array
    {
        $documents = $this->idsDocuments();
        $fiches = $this->traiterFiches($documents, true);

        $inventaire = [
            'documents' => count($documents),
            'fiches' => array_filter($fiches),
            'comptes' => $this->comptes(),
            'fiches_rh' => $this->compterFichesRh(),
            'champs' => Schema::hasTable('champs_supplementaires')
                ? DB::table('champs_supplementaires')->where('libelle', 'like', 'Démo — %')->count()
                : 0,
            'sauvegardes' => $this->sauvegardesFactices(),
        ];

        $inventaire['total'] = $inventaire['documents'] + array_sum($inventaire['fiches'])
            + $inventaire['comptes']->count() + $inventaire['fiches_rh'] + $inventaire['champs'] + count($inventaire['sauvegardes']);

        return $inventaire;
    }

    /**
     * Supprime les documents de démonstration, leurs fichiers, les fiches
     * qui n'existent que pour eux, les fiches financières marquées et les
     * champs supplémentaires « Démo — ».
     *
     * @return array<string, int> nombre de lignes supprimées par table
     */
    public function supprimerContenus(): array
    {
        $documents = $this->idsDocuments();
        $chemins = $documents === [] ? [] : DB::table('documents')->whereIn('id', $documents)->pluck('chemin')->filter()->all();

        $resultat = DB::transaction(function () use ($documents) {
            $resultat = $this->traiterFiches($documents, false);

            if (Schema::hasTable('champs_supplementaires')) {
                $resultat['champs_supplementaires'] = DB::table('champs_supplementaires')->where('libelle', 'like', 'Démo — %')->delete();
            }

            foreach (array_chunk($documents, 500) as $paquet) {
                $resultat['documents'] = ($resultat['documents'] ?? 0) + DB::table('documents')->whereIn('id', $paquet)->delete();
            }

            return $resultat;
        });

        // Fichiers physiques : seulement après la validation en base.
        foreach ($chemins as $chemin) {
            Storage::disk('documents')->delete($chemin);
        }

        return array_filter($resultat);
    }

    /**
     * Bloque les comptes de démonstration choisis et remplace leur mot de
     * passe (connu de tous : « password ») par un mot de passe aléatoire.
     * Pas de suppression : ces comptes peuvent apparaître comme auteurs
     * dans l'historique. Supprime aussi les fiches RH de démonstration.
     *
     * @param  array<int, int>  $ids
     */
    public function neutraliserComptes(array $ids): int
    {
        $comptes = $this->comptes()->whereIn('id', $ids);

        foreach ($comptes as $compte) {
            $compte->forceFill([
                'password' => Hash::make(Str::random(40)),
                'bloque_at' => $compte->bloque_at ?? now(),
            ])->save();
        }

        foreach (['personnels', 'enseignants'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'email')) {
                DB::table($table)->where('email', 'like', '%'.self::DOMAINE_DEMO)->delete();
            }
        }

        return $comptes->count();
    }

    /** @return array<int, string> fichiers supprimés */
    public function supprimerSauvegardesFactices(): array
    {
        $service = app(ServiceSauvegarde::class);
        $fichiers = $this->sauvegardesFactices();

        foreach ($fichiers as $nom) {
            @unlink($service->dossier().DIRECTORY_SEPARATOR.$nom);
        }

        return $fichiers;
    }

    /** Comptes de démonstration (domaine @ingridd.local), hors administrateur par défaut. */
    public function comptes(): Collection
    {
        return User::query()
            ->where('email', 'like', '%'.self::DOMAINE_DEMO)
            ->where('email', '!=', self::ADMIN_PAR_DEFAUT)
            ->orderBy('email')
            ->get();
    }

    /**
     * Administrateurs ayant encore un mot de passe d'installation connu
     * (« password ») — n'importe qui pourrait se connecter avec.
     */
    public static function administrateursAvecMotDePasseParDefaut(): Collection
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->whereNull('bloque_at')
            ->get()
            ->filter(fn (User $admin) => is_string($admin->password) && Hash::check('password', $admin->password))
            ->values();
    }

    /** @return array<int, int> */
    protected function idsDocuments(): array
    {
        if (! Schema::hasTable('documents')) {
            return [];
        }

        return DB::table('documents')
            ->where(fn ($q) => $q->where('description', 'like', self::DESCRIPTION_DOCUMENTS)
                ->orWhere('description', 'like', self::MARQUEUR_FINANCES))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Parcourt la base réelle :
     *  - tables « *_fichiers » : fiche parente supprimée si tous ses
     *    fichiers renseignés sont des documents de démonstration ;
     *  - autres tables avec document_id : ligne supprimée si elle pointe
     *    vers un document de démonstration ;
     *  - tables avec observation/observations/objet : ligne supprimée si
     *    elle porte le marqueur de GestionFinanciereDemoSeeder.
     *
     * @param  array<int, int>  $documents
     * @return array<string, int> table => nombre de lignes (comptées ou supprimées)
     */
    protected function traiterFiches(array $documents, bool $simuler): array
    {
        $resultat = [];
        // Tables de la base courante uniquement (MoteurSql::tables() : même
        // liste que celle sauvegardée), sans tables techniques.
        $tables = collect((new \App\Support\Sauvegardes\MoteurSql(DB::connection()->getPdo()))->tables())
            ->reject(fn ($t) => in_array($t, ServiceSauvegarde::TABLES_EXCLUES, true))
            ->reject(fn ($t) => in_array($t, ['documents', 'audit_logs', 'migrations'], true));

        foreach ($tables as $table) {
            $colonnes = Schema::getColumnListing($table);

            if ($documents !== [] && in_array('document_id', $colonnes, true)) {
                if (str_ends_with($table, '_fichiers')) {
                    $parent = $this->parentCascade($table);

                    if ($parent) {
                        [$colonneParent, $tableParent] = $parent;

                        $idsParents = DB::table($table)->whereIn('document_id', $documents)->distinct()->pluck($colonneParent)->all();
                        $avecVraiDocument = $idsParents === [] ? [] : DB::table($table)
                            ->whereIn($colonneParent, $idsParents)
                            ->whereNotNull('document_id')
                            ->whereNotIn('document_id', $documents)
                            ->distinct()->pluck($colonneParent)->all();
                        $aSupprimer = array_values(array_diff($idsParents, $avecVraiDocument));

                        if ($aSupprimer !== []) {
                            $resultat[$tableParent] = ($resultat[$tableParent] ?? 0) + ($simuler
                                ? count($aSupprimer)
                                : DB::table($tableParent)->whereIn('id', $aSupprimer)->delete());
                        }
                    }
                } else {
                    $requete = DB::table($table)->whereIn('document_id', $documents);
                    $nombre = $simuler ? $requete->count() : $requete->delete();

                    if ($nombre > 0) {
                        $resultat[$table] = ($resultat[$table] ?? 0) + $nombre;
                    }
                }
            }

            $avecMarqueur = array_values(array_intersect(self::COLONNES_MARQUEUR, $colonnes));

            if ($avecMarqueur !== []) {
                $requete = DB::table($table)->where(function ($q) use ($avecMarqueur) {
                    foreach ($avecMarqueur as $colonne) {
                        $q->orWhere($colonne, 'like', self::MARQUEUR_FINANCES);
                    }
                });
                $nombre = $simuler ? $requete->count() : $requete->delete();

                if ($nombre > 0) {
                    $resultat[$table] = ($resultat[$table] ?? 0) + $nombre;
                }
            }
        }

        return $resultat;
    }

    /** @return array{0: string, 1: string}|null [colonne, table parente] de la clé étrangère en cascade */
    protected function parentCascade(string $table): ?array
    {
        foreach (Schema::getForeignKeys($table) as $cle) {
            $colonne = $cle['columns'][0] ?? null;

            if ($colonne && $colonne !== 'document_id' && strtolower((string) ($cle['on_delete'] ?? '')) === 'cascade') {
                return [$colonne, $cle['foreign_table']];
            }
        }

        return null;
    }

    protected function compterFichesRh(): int
    {
        $total = 0;

        foreach (['personnels', 'enseignants'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'email')) {
                $total += DB::table($table)->where('email', 'like', '%'.self::DOMAINE_DEMO)->count();
            }
        }

        return $total;
    }

    /** @return array<int, string> */
    protected function sauvegardesFactices(): array
    {
        return array_values(array_filter(
            app(ServiceSauvegarde::class)->fichiersZip(),
            fn (string $nom) => str_starts_with($nom, 'sauvegarde-demo-')
        ));
    }
}
