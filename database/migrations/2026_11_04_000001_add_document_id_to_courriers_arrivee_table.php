<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajoute un fichier joint optionnel au registre "Courrier — Arrivée" —
 * revient sur le choix "je ne veut pas que sa soit relier au document" de
 * 2026_11_03_000002_create_courriers_arrivee_table.php (voir son docblock) :
 * demande explicite du client, qui constate à l'usage qu'il n'a aucun moyen
 * de joindre le courrier reçu lui-même (scan/photo) à sa fiche de registre.
 *
 * `document_id` NULLABLE (un courrier peut rester une simple ligne de
 * registre sans fichier joint, comme avant ce changement) — EXACT MIROIR du
 * principe déjà en place sur App\Models\ClassementMesri et consorts (voir le
 * docblock de 2026_11_02_000003_create_classements_mesri_table.php) :
 * `document_id` vit directement sur la table, pas de table de "cases"
 * séparée, un seul fichier par enregistrement. `nullOnDelete()` : si jamais
 * le App\Models\Document lié était supprimé directement (cas théorique),
 * le courrier ne perd que son fichier, jamais sa propre ligne de registre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers_arrivee', function (Blueprint $table) {
            $table->foreignId('document_id')
                ->nullable()
                ->after('service_destination')
                ->constrained('documents')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('courriers_arrivee', function (Blueprint $table) {
            $table->dropForeign(['document_id']);
            $table->dropColumn('document_id');
        });
    }
};
