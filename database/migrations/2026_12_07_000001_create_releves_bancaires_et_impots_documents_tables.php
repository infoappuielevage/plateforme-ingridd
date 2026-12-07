<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comptabilité — deux nouveaux volets (demande explicite du client,
 * 07/12/2026) :
 *
 * - "Gestion des relevés bancaires" : par ANNÉE CIVILE, plusieurs relevés
 *   possibles dans une même année ; chaque relevé = période (mois) + fichier
 *   + observation. Table `releves_bancaires`.
 *
 * - "Gestion dossier impôts", composé de deux volets — attestations et
 *   correspondances —, chacun par ANNÉE CIVILE avec plusieurs documents
 *   possibles dans une même année ; chaque document = date + fichier +
 *   observation. UNE table `impots_documents` avec une colonne `type`
 *   (même principe que `conseils` pour Conseil scientifique / Conseil
 *   d'établissement) plutôt que deux tables identiques.
 *
 * Choix du client : année CIVILE (comme États financiers), pas année
 * académique. Le fichier lui-même reste un vrai App\Models\Document (même
 * principe que tous les autres écrans dédiés), rattaché ici par
 * `document_id`.
 *
 * Les trois types de document correspondants sont créés ICI (et pas
 * seulement dans TypeDocumentSeeder) : sur l'hébergement, les mises à jour
 * passent par Administration > Mises à jour, qui lance `migrate` mais jamais
 * les seeders.
 */
return new class extends Migration
{
    protected const TYPES = [
        ['code' => 'RELEVE_BANCAIRE', 'libelle' => 'Relevé bancaire', 'ordre' => 60],
        ['code' => 'IMPOT_ATTESTATION', 'libelle' => 'Impôts — Attestation', 'ordre' => 61],
        ['code' => 'IMPOT_CORRESPONDANCE', 'libelle' => 'Impôts — Correspondance', 'ordre' => 62],
    ];

    public function up(): void
    {
        Schema::create('releves_bancaires', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('annee');
            $table->unsignedTinyInteger('mois')->nullable();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('observation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['annee', 'mois']);
        });

        Schema::create('impots_documents', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->unsignedSmallInteger('annee');
            $table->date('date_document')->nullable();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('observation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'annee']);
        });

        $maintenant = now();

        foreach (self::TYPES as $type) {
            DB::table('type_documents')->insertOrIgnore($type + [
                'actif' => true,
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('impots_documents');
        Schema::dropIfExists('releves_bancaires');

        // Les types de document ne sont retirés que s'ils ne sont rattachés à
        // aucun document (sinon ces documents perdraient leur type).
        foreach (self::TYPES as $type) {
            $id = DB::table('type_documents')->where('code', $type['code'])->value('id');

            if ($id && ! DB::table('documents')->where('type_document_id', $id)->exists()) {
                DB::table('type_documents')->where('id', $id)->delete();
            }
        }
    }
};
