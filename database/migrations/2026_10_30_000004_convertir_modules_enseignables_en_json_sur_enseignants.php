<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `modules_enseignables` passe de texte libre (un module par ligne ou
 * séparés par une virgule, voir Enseignant::modulesEnseignablesListe()
 * avant cette migration) à un tableau JSON — demande explicite du client,
 * "pour les modules enseignés, propose autre chose que la virgule pour
 * séparer" : liste de lignes +Ajouter/Retirer (comme les coordonnées
 * multiples, voir 2026_10_30_000003_add_contacts_multiples_to_enseignants_table.php),
 * chaque module est désormais sa PROPRE valeur de tableau plutôt qu'un
 * fragment d'un seul bloc de texte à découper côté affichage.
 *
 * Migration de la colonne EN PLACE plutôt qu'un simple ->change() (qui
 * changerait le TYPE SQL sans jamais transformer le contenu existant en
 * JSON valide) : colonne temporaire créée, backfill PHP ligne par ligne
 * (même découpage que l'ancien Enseignant::modulesEnseignablesListe(),
 * `preg_split('/[\n,]+/', ...)`, pour ne perdre aucun module déjà saisi),
 * ancienne colonne supprimée, colonne temporaire renommée à la place —
 * aucune donnée existante n'est perdue. Renommage final via
 * Schema::table()->renameColumn(), natif depuis Laravel 11 (sans
 * doctrine/dbal, absent de ce projet — voir composer.json) sur MySQL,
 * PostgreSQL ET SQLite : la colonne garde le type JSON déjà déclaré lors de
 * sa création ci-dessous, pas besoin de le redéclarer au renommage.
 *
 * Idempotente à chaque étape (même leçon que
 * 2026_10_29_000002_add_retrait_attestation_succes_to_pv_soutenances_table.php,
 * voir son docblock) : le DDL MySQL n'est pas transactionnel entre
 * plusieurs instructions ALTER TABLE — colonneEstType() en tout premier
 * permet de sauter ENTIÈREMENT cette migration si `modules_enseignables`
 * est déjà de type JSON (déjà migrée avec succès), pour ne JAMAIS retraiter
 * (et donc corrompre, le texte JSON serait redécoupé par le preg_split
 * ci-dessous) une colonne déjà convertie.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ($this->colonneEstType('modules_enseignables', 'json')) {
            return;
        }

        if (! Schema::hasColumn('enseignants', 'modules_enseignables_json')) {
            Schema::table('enseignants', function (Blueprint $table) {
                $table->json('modules_enseignables_json')->nullable()->after('modules_enseignables');
            });
        }

        if (Schema::hasColumn('enseignants', 'modules_enseignables')) {
            DB::table('enseignants')->whereNotNull('modules_enseignables')->orderBy('id')->get(['id', 'modules_enseignables'])->each(function ($enseignant) {
                $modules = collect(preg_split('/[\n,]+/', $enseignant->modules_enseignables))
                    ->map(fn (string $module) => trim($module))
                    ->filter()
                    ->values()
                    ->all();

                DB::table('enseignants')->where('id', $enseignant->id)->update([
                    'modules_enseignables_json' => $modules ? json_encode($modules) : null,
                ]);
            });

            Schema::table('enseignants', function (Blueprint $table) {
                $table->dropColumn('modules_enseignables');
            });
        }

        if (Schema::hasColumn('enseignants', 'modules_enseignables_json') && ! Schema::hasColumn('enseignants', 'modules_enseignables')) {
            // Renommage portable (plus de `CHANGE ... JSON NULL` en SQL brut,
            // syntaxe propre à MySQL) — voir le docblock de la classe et le
            // commentaire de colonneEstType() ci-dessous : Laravel 11+ sait
            // renommer une colonne nativement (sans doctrine/dbal) sur
            // MySQL, PostgreSQL ET SQLite, qui garde son type JSON déjà
            // déclaré ci-dessus sans rien reperdre au passage.
            Schema::table('enseignants', function (Blueprint $table) {
                $table->renameColumn('modules_enseignables_json', 'modules_enseignables');
            });
        }
    }

    public function down(): void
    {
        if ($this->colonneEstType('modules_enseignables', 'text')) {
            return;
        }

        if (! Schema::hasColumn('enseignants', 'modules_enseignables_texte')) {
            Schema::table('enseignants', function (Blueprint $table) {
                $table->text('modules_enseignables_texte')->nullable()->after('modules_enseignables');
            });
        }

        if (Schema::hasColumn('enseignants', 'modules_enseignables')) {
            DB::table('enseignants')->whereNotNull('modules_enseignables')->orderBy('id')->get(['id', 'modules_enseignables'])->each(function ($enseignant) {
                $modules = json_decode($enseignant->modules_enseignables, true) ?: [];

                DB::table('enseignants')->where('id', $enseignant->id)->update([
                    'modules_enseignables_texte' => $modules ? implode("\n", $modules) : null,
                ]);
            });

            Schema::table('enseignants', function (Blueprint $table) {
                $table->dropColumn('modules_enseignables');
            });
        }

        if (Schema::hasColumn('enseignants', 'modules_enseignables_texte') && ! Schema::hasColumn('enseignants', 'modules_enseignables')) {
            // Renommage portable — voir le commentaire équivalent dans up().
            Schema::table('enseignants', function (Blueprint $table) {
                $table->renameColumn('modules_enseignables_texte', 'modules_enseignables');
            });
        }
    }

    /**
     * Vrai si la colonne `modules_enseignables` existe déjà avec ce type
     * exact — voir le commentaire au point d'appel dans up()/down().
     *
     * `Schema::getColumnType()` (natif Laravel, sans doctrine/dbal) plutôt
     * qu'une requête directe sur `information_schema.columns` : cette
     * dernière n'existe que sur MySQL/PostgreSQL, absente sur SQLite
     * (utilisé par la suite de tests, voir phpunit.xml : DB_CONNECTION=
     * sqlite, :memory:), où la requête échouait systématiquement ("no such
     * table: information_schema.columns") — même leçon que
     * 2026_10_29_000002_add_retrait_attestation_succes_to_pv_soutenances_table.php,
     * voir son docblock pour le détail de cette classe de bug.
     */
    protected function colonneEstType(string $colonne, string $type): bool
    {
        if (! Schema::hasColumn('enseignants', $colonne)) {
            return false;
        }

        return Schema::getColumnType('enseignants', $colonne) === $type;
    }
};
