<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enrichit le retrait du diplôme ET de l'attestation de succès — demande
 * explicite du client : "pour les retrait de son diplôme ou attestation de
 * succès il faudrait renseigner le contact de celui qui est venu prendre en
 * plus de la date et permettre d'ajouter un champ (libellé à renseigner) et
 * une option pour importer le fichier (exemple : procuration)". Trois ajouts,
 * EN MIROIR pour les deux documents (diplôme/attestation), MÊME PRINCIPE que
 * 2026_10_29_000002_add_retrait_attestation_succes_to_pv_soutenances_table.php :
 *
 * - `{diplome|attestation_succes}_contact_retirant` : téléphone/contact de la
 *   personne physiquement venue chercher le document (en plus de son nom,
 *   déjà suivi par `*_nom_retirant`).
 * - `{diplome|attestation_succes}_champ_libre_libelle`/`_valeur` : un champ
 *   LIBRE, dont l'utilisateur saisit lui-même le libellé ET la valeur au
 *   moment d'enregistrer le retrait (demande explicite : "un champ (libellé à
 *   renseigner)") — pas une liste figée de libellés possibles, pour rester
 *   aussi souple que demandé (ex. "Pièce d'identité présentée", "N° de
 *   procuration"...).
 * - `{diplome|attestation_succes}_retrait_document_id` : la pièce justificative
 *   éventuellement déposée (ex. une procuration quand ce n'est pas l'étudiant
 *   lui-même qui vient le chercher) — un vrai App\Models\Document, MÊME
 *   PRINCIPE que partout ailleurs sur cette table (voir
 *   App\Http\Controllers\PvSoutenanceController::enregistrerRetraitDiplome()/
 *   enregistrerRetraitAttestationSucces()). Nullable : le fichier reste
 *   FACULTATIF (toutes les demandes précédentes de retrait n'ont pas de
 *   procuration à joindre, ex. quand c'est l'étudiant lui-même qui vient).
 *
 * Contraintes nommées explicitement (court) — même précaution que
 * 2026_10_29_000002_... pour "attestation_succes_retrait_enregistre_par_id"
 * (nom auto-généré risquant de dépasser la limite MySQL de 64 caractères).
 *
 * Idempotent colonne par colonne — même raison (DDL non transactionnel sur
 * MySQL, voir le docblock de la migration citée ci-dessus).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pv_soutenances', function (Blueprint $table) {
            if (! Schema::hasColumn('pv_soutenances', 'diplome_contact_retirant')) {
                $table->string('diplome_contact_retirant', 30)->nullable()->after('diplome_nom_retirant');
            }
            if (! Schema::hasColumn('pv_soutenances', 'diplome_champ_libre_libelle')) {
                $table->string('diplome_champ_libre_libelle', 150)->nullable()->after('diplome_contact_retirant');
            }
            if (! Schema::hasColumn('pv_soutenances', 'diplome_champ_libre_valeur')) {
                $table->string('diplome_champ_libre_valeur', 500)->nullable()->after('diplome_champ_libre_libelle');
            }
            if (! Schema::hasColumn('pv_soutenances', 'diplome_retrait_document_id')) {
                $table->foreignId('diplome_retrait_document_id')->nullable()->after('diplome_champ_libre_valeur');
            }

            if (! Schema::hasColumn('pv_soutenances', 'attestation_succes_contact_retirant')) {
                $table->string('attestation_succes_contact_retirant', 30)->nullable()->after('attestation_succes_nom_retirant');
            }
            if (! Schema::hasColumn('pv_soutenances', 'attestation_succes_champ_libre_libelle')) {
                $table->string('attestation_succes_champ_libre_libelle', 150)->nullable()->after('attestation_succes_contact_retirant');
            }
            if (! Schema::hasColumn('pv_soutenances', 'attestation_succes_champ_libre_valeur')) {
                $table->string('attestation_succes_champ_libre_valeur', 500)->nullable()->after('attestation_succes_champ_libre_libelle');
            }
            if (! Schema::hasColumn('pv_soutenances', 'attestation_succes_retrait_document_id')) {
                $table->foreignId('attestation_succes_retrait_document_id')->nullable()->after('attestation_succes_champ_libre_valeur');
            }
        });

        if (! $this->contrainteExiste('pv_soutenances_diplome_retrait_doc_foreign')) {
            Schema::table('pv_soutenances', function (Blueprint $table) {
                $table->foreign('diplome_retrait_document_id', 'pv_soutenances_diplome_retrait_doc_foreign')
                    ->references('id')->on('documents')->nullOnDelete();
            });
        }

        if (! $this->contrainteExiste('pv_soutenances_att_succes_retrait_doc_foreign')) {
            Schema::table('pv_soutenances', function (Blueprint $table) {
                $table->foreign('attestation_succes_retrait_document_id', 'pv_soutenances_att_succes_retrait_doc_foreign')
                    ->references('id')->on('documents')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('pv_soutenances', function (Blueprint $table) {
            $table->dropForeign('pv_soutenances_diplome_retrait_doc_foreign');
            $table->dropForeign('pv_soutenances_att_succes_retrait_doc_foreign');
            $table->dropColumn([
                'diplome_contact_retirant',
                'diplome_champ_libre_libelle',
                'diplome_champ_libre_valeur',
                'diplome_retrait_document_id',
                'attestation_succes_contact_retirant',
                'attestation_succes_champ_libre_libelle',
                'attestation_succes_champ_libre_valeur',
                'attestation_succes_retrait_document_id',
            ]);
        });
    }

    /** Vrai si une contrainte de ce nom existe déjà — même garde-fou que 2026_10_29_000002_... (voir son docblock). */
    protected function contrainteExiste(string $nom): bool
    {
        if (\Illuminate\Support\Facades\DB::getDriverName() !== 'mysql') {
            return false;
        }

        return \Illuminate\Support\Facades\DB::table('information_schema.table_constraints')
            ->where('table_schema', \Illuminate\Support\Facades\DB::getDatabaseName())
            ->where('table_name', 'pv_soutenances')
            ->where('constraint_name', $nom)
            ->exists();
    }
};
