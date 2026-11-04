<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Écran dédié "Attestations" — demande explicite du client ("peut tu creer
 * un ecran dedier uniquement pour les attestations a part, a l'exception de
 * l'attestation de succes qui sera inclut dans les PV de soutenance") :
 * jusqu'ici le type de document ATTESTATION (8 sous-types, voir
 * database/seeders/SousTypeDocumentSeeder.php : Succès, Vacation,
 * Inscription, Niveau, Recommandation, Suspension de scolarité, Travail,
 * Correction) passait par le formulaire général "Document" comme n'importe
 * quel autre type — désormais un écran dédié, EXACT MIROIR structurel de
 * 2026_11_05_000001_create_sorties_etude_table.php puis de sa restructuration
 * (2026_11_07_000001_restructurer_sorties_etude.php), à la différence que
 * App\Models\Document portait déjà des colonnes dédiées aux
 * diplômes/attestations (`nom_titulaire`/`numero_diplome`/`date_delivrance`/
 * `mention`/`statut_retrait`/`date_retrait`/`retrait_enregistre_par_id`, voir
 * 2026_09_20_000014_add_champs_diplome_attestation_to_documents_table.php) :
 * cette table reprend exactement les mêmes colonnes (renommées `numero`, le
 * préfixe "_diplome" n'ayant plus de sens ici) plutôt que d'en inventer de
 * nouvelles, pour rester cohérente avec ce qui existait déjà pour ce type.
 *
 * Le sous-type "Succès" reste un sous-type valide du référentiel (voir
 * App\Models\SousTypeDocument) — il n'est simplement plus PROPOSABLE depuis
 * le formulaire de cet écran pour une création ou une modification (voir
 * App\Http\Controllers\AttestationController::sousTypesSelectionnables()),
 * l'attestation de succès étant désormais prise en charge par le PV de
 * soutenance (voir App\Models\PvSoutenance, colonnes `attestation_succes_*`,
 * et App\Models\PvSoutenanceFichier::ROLE_ATTESTATION_SUCCES). Les anciennes
 * attestations de type "Succès" déjà en base restent néanmoins visibles ici
 * (voir la migration suivante, 2026_11_10_000002_migrer_documents_attestation.php)
 * plutôt que de disparaître purement et simplement une fois ATTESTATION
 * rejoint App\Support\TypesEcranDedie — demande explicite du client, "les
 * garder visibles... en lecture", pour ne jamais créer de document orphelin
 * (voir le docblock de App\Support\TypesEcranDedie).
 *
 * Toutes les colonnes "métier" (sous-type, titulaire, numéro, date de
 * délivrance, mention, filière/niveau/année académique, statut de retrait)
 * sont nullable au niveau base : l'enregistrement d'une attestation existante
 * migrée depuis la table `documents` peut avoir certains de ces champs vides
 * (ex. titulaire jamais renseigné sur un ancien document) — la validation
 * applicative (AttestationController::valider()) les impose pour toute
 * NOUVELLE création/modification, même principe que
 * 2026_11_07_000001_restructurer_sorties_etude.php.
 *
 * `document_id` reste nullable : une attestation peut être créée avant que
 * le fichier scanné ne soit déposé (même principe que Sortie d'étude/
 * Classement du MESRI et consorts).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attestations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sous_type_document_id')->nullable()->constrained('sous_types_documents')->nullOnDelete();
            $table->string('nom_titulaire')->nullable();
            $table->string('numero', 100)->nullable();
            $table->date('date_delivrance')->nullable();
            $table->string('mention', 100)->nullable();
            $table->foreignId('filiere_id')->nullable()->constrained('filieres')->nullOnDelete();
            $table->foreignId('niveau_id')->nullable()->constrained('niveaux')->nullOnDelete();
            $table->foreignId('annee_academique_id')->nullable()->constrained('annees_academiques')->nullOnDelete();
            // 'non_retire' | 'retire' — voir App\Models\Attestation::STATUT_RETRAIT_*
            // (mêmes valeurs qu'App\Models\Document, chaîne plutôt qu'enum SQL
            // pour la même raison de portabilité SQLite/MySQL).
            $table->string('statut_retrait', 20)->nullable();
            $table->date('date_retrait')->nullable();
            $table->foreignId('retrait_enregistre_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('observation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attestations');
    }
};
