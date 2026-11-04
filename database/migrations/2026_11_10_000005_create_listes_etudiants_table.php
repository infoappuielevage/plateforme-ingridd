<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les cases de la "Liste des étudiants" — nouvel écran dédié (demande
 * explicite du client, "COMME POUR LES FICHES DE RENSEIGNEMENTS... FAIT DE
 * MEME POUR LA GESTION DE LA LISTE DES ETUDIANTS DANS UN ECRAN A PART"),
 * MIROIR volontaire de 2026_10_31_000005_create_fiches_renseignement_table.php
 * (App\Models\FicheRenseignement) : une case = un fichier, jamais créée ni
 * supprimée à la main, uniquement synchronisée automatiquement — voir le
 * docblock d'App\Models\ListeEtudiant.
 *
 * DIFFÉRENCE avec "Fiches de renseignement" : pas de référentiel "Types"
 * séparé ici (contrairement à App\Models\TypeFicheRenseignement) — une
 * "Liste des étudiants" n'a aucune notion de type, elle se classe
 * directement sur TROIS référentiels déjà existants : Filière, Niveau ET
 * Année académique (confirmé par le client lors d'une question de
 * clarification : "Filière x Niveau x Année académique", correspondant à ce
 * qu'affichaient déjà les documents de démonstration "Liste des étudiants -
 * {filière} {niveau} ({année})", voir database/seeders/DocumentSeeder.php,
 * section 1 — plutôt qu'une variante restreinte aux seules combinaisons déjà
 * dotées d'un App\Models\Programme/curriculum).
 *
 * Les trois colonnes sont NULLABLES (comme `filiere_id` sur
 * fiches_renseignement) : nécessaire pour le backfill (voir
 * 2026_11_10_000006_migrer_documents_liste_etudiants.php), qui peut
 * rencontrer d'anciens documents "Liste des étudiants" sans filière/niveau/
 * année renseignés (champs optionnels sur l'ancien formulaire général) —
 * une case migrée avec un champ manquant reste simplement une case "en
 * trop" par rapport à la synchronisation normale (Filière x Niveau x Année
 * académique actifs), mais son fichier n'est jamais perdu.
 *
 * Pas de contrainte d'unicité SQL sur (filiere_id, niveau_id,
 * annee_academique_id) : même raison que fiches_renseignement
 * (filiere_id/niveau_id/annee_academique_id NULL rendraient un index unique
 * inefficace, MySQL autorisant plusieurs NULL) — la prévention des doublons
 * lors de la synchronisation NORMALE reste à la charge de l'application
 * (`firstOrCreate()`, voir App\Models\ListeEtudiant::creerSiAbsente()), ce
 * qui laisse volontairement le backfill libre de créer une case par document
 * existant même si plusieurs partagent la même combinaison (jamais de
 * donnée perdue, voir le docblock de la migration de backfill).
 *
 * Pas de `SoftDeletes` (même principe que fiches_renseignement) : une case
 * n'a aucun sens indépendamment de la combinaison Filière/Niveau/Année
 * qu'elle représente — elle n'est jamais mise à la corbeille individuellement
 * (seul son FICHIER peut être retiré, voir App\Http\Controllers\
 * ListeEtudiantController::supprimerFichier(), qui laisse la case vide plutôt
 * que de la supprimer).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listes_etudiants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filiere_id')->nullable()->constrained('filieres')->cascadeOnDelete();
            $table->foreignId('niveau_id')->nullable()->constrained('niveaux')->cascadeOnDelete();
            $table->foreignId('annee_academique_id')->nullable()->constrained('annees_academiques')->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listes_etudiants');
    }
};
