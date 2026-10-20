<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les cases d'une fiche de renseignement — voir le docblock de
 * 2026_10_31_000004_create_types_fiche_renseignement_table.php pour le
 * contexte complet. MIROIR volontaire de App\Models\EnseignantFichier, sans
 * `enseignant_id` (pas de "propriétaire" unique au sens d'un dossier) :
 * - une case pour un type `lie_a_filiere = true` porte `filiere_id` (une par
 *   filière ACTIVE, voir App\Models\TypeFicheRenseignement::
 *   synchroniserCasesRetroactives()) ;
 * - une case pour un type `lie_a_filiere = false` porte `filiere_id = null`
 *   (une seule case, générée une fois à la création du type).
 *
 * Pas de contrainte d'unicité SQL sur (type_fiche_renseignement_id,
 * filiere_id) : MySQL autorise plusieurs NULL sur un index unique, ce qui ne
 * protégerait donc pas le cas `filiere_id = null` — la prévention des
 * doublons reste à la charge de l'application (vérification d'existence
 * avant insertion, même principe que App\Models\TypePieceEnseignant::
 * synchroniserCasesRetroactives()).
 *
 * Pas de `SoftDeletes` (même principe qu'App\Models\EnseignantFichier) :
 * une case n'a aucun sens indépendamment de son type — elle est retirée
 * automatiquement en cascade quand son type est supprimé définitivement
 * (`cascadeOnDelete()` ci-dessous), jamais individuellement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiches_renseignement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('type_fiche_renseignement_id')->constrained('types_fiche_renseignement')->cascadeOnDelete();
            $table->foreignId('filiere_id')->nullable()->constrained('filieres')->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiches_renseignement');
    }
};
