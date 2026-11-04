<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Bilan des cours en ligne" → "Bilan des cours du soir", EXACT MIROIR de la
 * restructuration de Sortie d'étude ci-dessus (voir
 * 2026_11_07_000001_restructurer_sorties_etude.php) — demande explicite du
 * client : "FAIT DE MEME POUR LE BILAN DES COURS en ligne revoir remplacer
 * en ligne par du soir (composer de anné academique, date, observation,
 * libelle et fichier)".
 *
 * Renomme la TABLE (bilans_cours_ligne → bilans_cours_soir) — le libellé
 * "en ligne" était une erreur, il s'agit en réalité des cours DU SOIR — puis
 * applique la même restructuration que Sortie d'étude (`libelle` nouveau,
 * `annee_academique_id` remplace `annee`, `date_bilan` nouveau), SANS
 * `lieu_sortie` (non demandé ici). Voir aussi
 * 2026_11_07_000003_renommer_type_bilan_cours_en_ligne_en_soir.php pour le
 * renommage du code TypeDocument correspondant.
 *
 * Ce module vient d'être créé dans la même conversation (voir
 * 2026_11_06_000001_create_bilans_cours_ligne_table.php) : aucune donnée
 * réelle n'est attendue, cette migration reste néanmoins idempotente et
 * réversible par prudence, même principe que les autres migrations de
 * restructuration de ce projet (ex. 2026_10_30_000002_remplacer_grade_texte_par_grade_id_sur_enseignants.php).
 *
 * Les anciens fichiers App\Models\BilanCoursLigne/
 * App\Http\Controllers\BilanCoursLigneController/
 * resources/views/gestion/bilan-cours-ligne/* restent sur le disque
 * (jamais atteints : plus aucune route ne pointe vers eux, voir routes/web.php)
 * mais ne peuvent pas être supprimés depuis cette session — à supprimer
 * manuellement par le client s'il le souhaite.
 *
 * `dropUnique('bilans_cours_ligne_annee_unique')` AVANT `dropColumn('annee')`,
 * même défaut que celui corrigé dans
 * 2026_10_31_000011_retirer_comptes_enseignants.php (voir son docblock) et
 * dans 2026_11_07_000001_restructurer_sorties_etude.php ci-dessus — mais ICI
 * on passe le nom explicite de l'index plutôt que `dropUnique(['annee'])` :
 * `Schema::rename()` plus haut ne renomme PAS l'index unique créé par
 * 2026_11_06_000001_create_bilans_cours_ligne_table.php (SQLite conserve son
 * nom d'origine `bilans_cours_ligne_annee_unique`, seule la table qu'il
 * référence change), alors que `dropUnique(['annee'])` chercherait un index
 * nommé d'après la table ACTUELLE (`bilans_cours_soir_annee_unique`, qui
 * n'existe pas) et échouerait avec "no such index".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bilans_cours_ligne') && ! Schema::hasTable('bilans_cours_soir')) {
            Schema::rename('bilans_cours_ligne', 'bilans_cours_soir');
        }

        if (! Schema::hasTable('bilans_cours_soir')) {
            return;
        }

        if (! Schema::hasColumn('bilans_cours_soir', 'libelle')) {
            Schema::table('bilans_cours_soir', function (Blueprint $table) {
                $table->string('libelle', 150)->nullable()->after('id');
                $table->foreignId('annee_academique_id')->nullable()->after('libelle')->constrained('annees_academiques')->nullOnDelete();
                $table->date('date_bilan')->nullable()->after('annee_academique_id');
            });
        }

        if (Schema::hasColumn('bilans_cours_soir', 'annee')) {
            Schema::table('bilans_cours_soir', function (Blueprint $table) {
                $table->dropUnique('bilans_cours_ligne_annee_unique');
                $table->dropColumn('annee');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('bilans_cours_soir')) {
            return;
        }

        if (! Schema::hasColumn('bilans_cours_soir', 'annee')) {
            Schema::table('bilans_cours_soir', function (Blueprint $table) {
                $table->unsignedSmallInteger('annee')->nullable()->after('id');
            });
        }

        if (Schema::hasColumn('bilans_cours_soir', 'libelle')) {
            Schema::table('bilans_cours_soir', function (Blueprint $table) {
                $table->dropConstrainedForeignId('annee_academique_id');
                $table->dropColumn(['libelle', 'date_bilan']);
            });
        }

        if (Schema::hasTable('bilans_cours_soir') && ! Schema::hasTable('bilans_cours_ligne')) {
            Schema::rename('bilans_cours_soir', 'bilans_cours_ligne');
        }
    }
};
