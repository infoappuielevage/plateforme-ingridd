<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfill rétroactif pour le nouvel écran "Liste des étudiants" (voir le
 * docblock de 2026_11_10_000005_create_listes_etudiants_table.php) : toutes
 * les App\Models\Document déjà en base avec `type_document_id` =
 * LISTE_ETUDIANTS (CRÉÉS AVANT cet écran, donc forcément via l'ancien
 * formulaire général "Documents") reçoivent désormais leur ligne
 * App\Models\ListeEtudiant correspondante — EXACT MIROIR de
 * 2026_11_10_000002_migrer_documents_attestation.php (voir son docblock pour
 * le raisonnement complet sur le choix d'un backfill SQL direct plutôt que
 * via les modèles Eloquent, et sur la portée volontairement large incluant
 * la corbeille).
 *
 * UNE CASE PAR DOCUMENT existant (pas de regroupement par combinaison
 * Filière/Niveau/Année) : contrairement à la synchronisation NORMALE
 * (App\Models\ListeEtudiant::creerSiAbsente(), qui garantit UNE SEULE case
 * par combinaison), ce backfill ne déduplique rien — si plusieurs documents
 * existants partagent la même combinaison (ex. deux dépôts successifs sous
 * l'ancien formulaire général, jamais remplacés l'un par l'autre), chacun
 * reçoit sa propre case plutôt que d'en écraser une autre : AUCUNE perte de
 * donnée, voir le docblock de la table pour l'absence de contrainte
 * d'unicité SQL qui permet justement cela. La synchronisation normale, elle,
 * ne créera plus jamais de case vide pour une combinaison déjà couverte par
 * une de ces cases migrées (son `firstOrCreate()` la trouvera).
 *
 * Idempotente : `whereNotIn('document_id', ...)` sur les cases déjà migrées
 * évite un doublon si cette migration est rejouée.
 *
 * Portée volontairement TRÈS LARGE, même principe que
 * 2026_11_10_000002_migrer_documents_attestation.php : `DB::table(...)`
 * ignore le global scope SoftDeletes d'Eloquent, donc cette requête couvre
 * aussi bien les documents actifs que ceux déjà à la corbeille — LISTE_ETUDIANTS
 * rejoignant App\Support\TypesEcranDedie (voir la migration d'activation),
 * un document de ce type déjà corbeillé avant cette migration deviendrait
 * sinon injoignable (exclu à la fois de "Tous les documents" ET de sa
 * corbeille, voir DocumentController::requeteListe()) : migré ici quand même
 * pour rester consultable (lecture seule, voir App\Models\ListeEtudiant::
 * document(), `withTrashed()`), même si `listes_etudiants` elle-même n'a pas
 * de SoftDeletes (la case n'est jamais corbeillée, seul le document qu'elle
 * référence peut l'être, comme avant cette migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        $typeListeEtudiantsId = DB::table('type_documents')->where('code', 'LISTE_ETUDIANTS')->value('id');

        if (! $typeListeEtudiantsId) {
            // Référentiel pas encore seedé (ex. base de test fraîche avant
            // TypeDocumentSeeder) — rien à migrer, même dégradation
            // silencieuse que App\Support\TypesDiplome.
            return;
        }

        $dejaMigres = DB::table('listes_etudiants')->whereNotNull('document_id')->pluck('document_id')->all();

        $documents = DB::table('documents')
            ->where('type_document_id', $typeListeEtudiantsId)
            ->when(! empty($dejaMigres), fn ($q) => $q->whereNotIn('id', $dejaMigres))
            ->get();

        $maintenant = now();

        foreach ($documents as $document) {
            DB::table('listes_etudiants')->insert([
                'filiere_id' => $document->filiere_id,
                'niveau_id' => $document->niveau_id,
                'annee_academique_id' => $document->annee_academique_id,
                'document_id' => $document->id,
                'created_by' => $document->uploaded_by,
                'created_at' => $document->created_at ?? $maintenant,
                'updated_at' => $document->updated_at ?? $maintenant,
            ]);
        }
    }

    public function down(): void
    {
        // Symétrique du backfill ci-dessus : ne retire QUE les cases
        // rattachées à un document de type LISTE_ETUDIANTS (jamais une case
        // créée depuis par la synchronisation normale, qui a de toute façon
        // document_id = null tant qu'aucun fichier n'y est déposé, donc
        // jamais concernée par ce critère de toute façon).
        $typeListeEtudiantsId = DB::table('type_documents')->where('code', 'LISTE_ETUDIANTS')->value('id');

        if (! $typeListeEtudiantsId) {
            return;
        }

        $documentIds = DB::table('documents')->where('type_document_id', $typeListeEtudiantsId)->pluck('id');

        DB::table('listes_etudiants')->whereIn('document_id', $documentIds)->delete();
    }
};
