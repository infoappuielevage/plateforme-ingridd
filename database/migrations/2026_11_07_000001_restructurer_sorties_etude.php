<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restructuration de "Sortie d'étude" — demande explicite du client, qui
 * revient sur le choix initial "registre annuel simple" (voir le docblock
 * de 2026_11_05_000001_create_sorties_etude_table.php) après avoir testé
 * l'écran : "permettre ajouter un libelle, et le fichier a deposer. au lieu
 * de l'année utiliser l'année academique et ajouter la date de la sortie et
 * le lieu de sortie plus une observation".
 *
 * Changements :
 * - `libelle` (nouveau) : chaque sortie a désormais un nom propre — une
 *   année académique peut donc accueillir PLUSIEURS sorties distinctes,
 *   contrairement à l'ancien `annee` civil UNIQUE (un seul enregistrement
 *   par an). La contrainte unique disparaît avec la colonne `annee`.
 * - `annee_academique_id` (remplace `annee`) : relation vers
 *   App\Models\AnneeAcademique, même principe que App\Models\Reunion
 *   ("année civile" n'avait pas de sens pour un établissement qui raisonne
 *   en années académiques "AAAA-AAAA").
 * - `date_sortie` (nouveau) : la date précise de la sortie.
 * - `lieu_sortie` (nouveau) : le lieu de la sortie.
 * - `observation` : inchangé, déjà présent.
 *
 * `dropUnique(['annee'])` AVANT `dropColumn('annee')` : la colonne a été
 * créée avec `->unique()` (voir 2026_11_05_000001_create_sorties_etude_table.php).
 * Sous SQLite (utilisé par les tests), retirer une colonne encore référencée
 * par un index échoue avec "error in index sorties_etude_annee_unique after
 * drop column" — même défaut que celui corrigé dans
 * 2026_10_31_000011_retirer_comptes_enseignants.php, voir son docblock.
 *
 * Toutes les nouvelles colonnes sont `nullable` au niveau base (la
 * validation applicative les impose pour toute création/modification, voir
 * App\Http\Controllers\SortieEtudeController::valider()) : l'enregistrement
 * de test déjà présent en base (année 2021) n'a pas d'équivalent fiable pour
 * ces nouveaux champs (impossible de deviner le libellé/l'année académique/
 * la date/le lieu à partir du seul millésime civil) — il reste donc en
 * place avec ces champs vides, à compléter manuellement par le client
 * depuis l'écran de modification plutôt que doublement deviné ici.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sorties_etude', 'libelle')) {
            Schema::table('sorties_etude', function (Blueprint $table) {
                $table->string('libelle', 150)->nullable()->after('id');
                $table->foreignId('annee_academique_id')->nullable()->after('libelle')->constrained('annees_academiques')->nullOnDelete();
                $table->date('date_sortie')->nullable()->after('annee_academique_id');
                $table->string('lieu_sortie', 150)->nullable()->after('date_sortie');
            });
        }

        if (Schema::hasColumn('sorties_etude', 'annee')) {
            Schema::table('sorties_etude', function (Blueprint $table) {
                $table->dropUnique(['annee']);
                $table->dropColumn('annee');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sorties_etude', 'annee')) {
            Schema::table('sorties_etude', function (Blueprint $table) {
                $table->unsignedSmallInteger('annee')->nullable()->after('id');
            });
        }

        if (Schema::hasColumn('sorties_etude', 'libelle')) {
            Schema::table('sorties_etude', function (Blueprint $table) {
                $table->dropConstrainedForeignId('annee_academique_id');
                $table->dropColumn(['libelle', 'date_sortie', 'lieu_sortie']);
            });
        }
    }
};
