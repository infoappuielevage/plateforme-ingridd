<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfill rétroactif pour le nouvel écran "Attestations" (voir le docblock
 * de 2026_11_10_000001_create_attestations_table.php) : toutes les
 * App\Models\Document déjà en base avec `type_document_id` = ATTESTATION
 * (CRÉÉES AVANT cet écran, donc forcément via l'ancien formulaire général)
 * reçoivent désormais leur ligne App\Models\Attestation correspondante,
 * MÊME PRINCIPE que 2026_10_29_000002_add_retrait_attestation_succes_to_pv_soutenances_table.php
 * (backfill direct en SQL plutôt que via les modèles Eloquent — les classes
 * applicatives peuvent changer après coup, jamais les migrations déjà
 * jouées).
 *
 * Portée volontairement TRÈS LARGE : `DB::table(...)` ignore le global scope
 * SoftDeletes d'Eloquent, donc cette requête couvre aussi bien les documents
 * actifs que ceux déjà à la corbeille — une attestation à la corbeille avant
 * cette migration doit le rester après (voir `deleted_at` recopié tel quel
 * ci-dessous), sans quoi elle redeviendrait soudainement visible dans la
 * liste principale du nouvel écran.
 *
 * Inclut SANS DISTINCTION les documents de sous-type "Succès" : demande
 * explicite du client, "les garder visibles... en lecture" plutôt que de les
 * laisser orphelins une fois ATTESTATION rejoint App\Support\TypesEcranDedie
 * (donc exclu de "Tous les documents") — seul le FORMULAIRE de cet écran
 * exclut "Succès" de la liste des sous-types proposés pour une création/
 * modification (voir AttestationController::sousTypesSelectionnables()), pas
 * cette migration ni l'affichage de la liste.
 *
 * Idempotente : `whereNotIn('document_id', ...)` sur les attestations déjà
 * migrées évite un doublon si cette migration est rejouée (ex. après un
 * nouveau déploiement sur une base déjà migrée une première fois).
 *
 * Les colonnes diplôme/attestation de `documents` (`nom_titulaire`,
 * `numero_diplome` -> `numero`, `date_delivrance`, `mention`,
 * `statut_retrait`, `date_retrait`, `retrait_enregistre_par_id`,
 * `filiere_id`, `niveau_id`, `annee_academique_id`) sont recopiées telles
 * quelles. `observation` reprend `description` (le seul champ "libre"
 * équivalent sur l'ancien formulaire général). `created_by` reprend
 * `uploaded_by`. `created_at`/`updated_at`/`deleted_at` sont recopiés pour
 * préserver la chronologie et l'état de corbeille d'origine plutôt que
 * d'utiliser `now()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $typeAttestationId = DB::table('type_documents')->where('code', 'ATTESTATION')->value('id');

        if (! $typeAttestationId) {
            // Référentiel pas encore seedé (ex. base de test fraîche avant
            // TypeDocumentSeeder) — rien à migrer, même dégradation
            // silencieuse que App\Support\TypesDiplome.
            return;
        }

        $dejaMigres = DB::table('attestations')->whereNotNull('document_id')->pluck('document_id')->all();

        $documents = DB::table('documents')
            ->where('type_document_id', $typeAttestationId)
            ->when(! empty($dejaMigres), fn ($q) => $q->whereNotIn('id', $dejaMigres))
            ->get();

        $maintenant = now();

        foreach ($documents as $document) {
            DB::table('attestations')->insert([
                'sous_type_document_id' => $document->sous_type_document_id,
                'nom_titulaire' => $document->nom_titulaire,
                'numero' => $document->numero_diplome,
                'date_delivrance' => $document->date_delivrance,
                'mention' => $document->mention,
                'filiere_id' => $document->filiere_id,
                'niveau_id' => $document->niveau_id,
                'annee_academique_id' => $document->annee_academique_id,
                'statut_retrait' => $document->statut_retrait,
                'date_retrait' => $document->date_retrait,
                'retrait_enregistre_par_id' => $document->retrait_enregistre_par_id,
                'document_id' => $document->id,
                'observation' => $document->description,
                'created_by' => $document->uploaded_by,
                'created_at' => $document->created_at ?? $maintenant,
                'updated_at' => $document->updated_at ?? $maintenant,
                'deleted_at' => $document->deleted_at,
            ]);
        }
    }

    public function down(): void
    {
        // Symétrique du backfill ci-dessus : ne retire QUE les lignes
        // rattachées à un document de type ATTESTATION (jamais une
        // attestation créée depuis entre-temps par le nouvel écran, qui
        // pourrait très bien n'avoir aucun fichier déposé — document_id null
        // — et donc ne jamais être concernée par ce critère de toute façon ;
        // précision gardée pour la lisibilité plutôt que par nécessité
        // stricte).
        $typeAttestationId = DB::table('type_documents')->where('code', 'ATTESTATION')->value('id');

        if (! $typeAttestationId) {
            return;
        }

        $documentIds = DB::table('documents')->where('type_document_id', $typeAttestationId)->pluck('id');

        DB::table('attestations')->whereIn('document_id', $documentIds)->delete();
    }
};
