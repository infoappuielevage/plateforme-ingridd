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
 * aucune donnée existante n'est perdue. `CHANGE COLUMN` en SQL brut pour le
 * renommage final (pas Schema::table()->renameColumn(), pour rester
 * explicite sur le type final sans dépendre de doctrine/dbal, absent de ce
 * projet — voir composer.json).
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
            DB::statement('ALTER TABLE enseignants CHANGE modules_enseignables_json modules_enseignables JSON NULL');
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
            DB::statement('ALTER TABLE enseignants CHANGE modules_enseignables_texte modules_enseignables TEXT NULL');
        }
    }

    /** Vrai si la colonne `modules_enseignables` existe déjà avec ce type exact — voir le commentaire au point d'appel dans up()/down(). */
    protected function colonneEstType(string $colonne, string $type): bool
    {
        return DB::table('information_schema.columns')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'enseignants')
            ->where('column_name', $colonne)
            ->where('data_type', $type)
            ->exists();
    }
};
