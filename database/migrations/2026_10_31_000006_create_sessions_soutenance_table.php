<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Sessions de soutenance" — nouveau menu demandé explicitement par le
 * client ("il faudrait aussi qu'on un menu pour la gestion des PV
 * soutenance generale") : un "dossier" représentant une SESSION DE
 * SOUTENANCE DANS SON ENSEMBLE (toute une période, ex. "10 Août 2026 - 15
 * Août 2026"), à distinguer de App\Models\PvSoutenance qui reste UN
 * enregistrement PAR ÉTUDIANT.
 *
 * `type` ('normale' | 'speciale', voir App\Models\SessionSoutenance::TYPES) :
 * terminologie VOLONTAIREMENT distincte de App\Models\SessionDeliberation/
 * SessionReleve ('premiere'/'deuxieme', qui désignent une session d'examen
 * de rattrapage) — ces deux notions ne se recoupent pas, malgré le mot
 * "session" commun aux deux en français.
 *
 * `date_debut`/`date_fin` forment la "période de soutenance" demandée par le
 * client (ex. "10 Août 2026 - 15 Août 2026"), choisie à la création du
 * dossier — voir App\Http\Controllers\SessionSoutenanceController::valider().
 *
 * Deux colonnes `document_id` directement sur la même ligne (programme de
 * soutenance, liste des attestations) — MÊME PRINCIPE que
 * 2026_10_29_000005_create_rapports_ingridd_table.php (voir son docblock) :
 * exactement DEUX fichiers fixes par session, jamais plus, jamais moins.
 * Contrairement à rapports_ingridd (toujours une ligne par année, jamais
 * supprimée), une session de soutenance est créée/supprimée librement par
 * l'utilisateur — `softDeletes()` ici, avec sa propre corbeille (voir le
 * contrôleur).
 *
 * Le lien OPTIONNEL depuis un PV de soutenance vers sa session (colonne
 * `session_soutenance_id` sur `pv_soutenances`, voir la migration
 * 2026_10_31_000007_add_session_soutenance_id_to_pv_soutenances_table.php)
 * permet, depuis la fiche d'une session, de retrouver tous les PV qui lui
 * sont rattachés et de savoir combien d'étudiants en font partie — demande
 * explicite du client ("pour que a travers la gestion de PV de soutenance
 * general on puissent faire un filtre dans un second tableau pour acceder
 * au PV de soutenance d'un etudiant ou savoir combien d'etudiant fonat
 * partie de cette sesion de soutenance").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions_soutenance', function (Blueprint $table) {
            $table->id();
            // 'normale' | 'speciale' — voir App\Models\SessionSoutenance::TYPE_*.
            $table->string('type', 20)->default('normale');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->foreignId('programme_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('liste_attestations_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions_soutenance');
    }
};
