<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les cases du dossier d'un App\Models\Personnel — MÊME PRINCIPE que
 * App\Models\EtudiantFichier, en version simplifiée (table neuve, pas
 * d'historique de refonte à porter). Une case par type actif ET par fiche
 * Personnel (pas de notion d'année académique pour le personnel) —
 * pré-créée VIDE à la création de la fiche (voir
 * PersonnelController::creerCasesIdentite()) et rétro-synchronisée quand un
 * type est ajouté/réactivé (voir App\Models\TypePiecePersonnel::synchroniserCasesRetroactives()).
 *
 * `type_piece_personnel_id` nullable + `nullOnDelete()`, PAS `restrictOnDelete()` :
 * TypePiecePersonnelController::destroy() refuse déjà de mettre un type à la
 * corbeille tant qu'une case l'utilise encore avec un document DÉPOSÉ (même
 * garde-fou que TypePieceEtudiantController::destroy()), mais une case VIDE
 * continue d'exister pour CHAQUE fiche dès que le type est synchronisé (voir
 * synchroniserCasesRetroactives()) — un `restrictOnDelete()` aurait alors
 * empêché EN PERMANENCE la suppression définitive de n'importe quel type
 * déjà synchronisé (la contrainte SQL se déclenche aussi sur les cases
 * vides, pas seulement sur celles avec un document). `nullOnDelete()`, même
 * principe que etudiant_fichiers, laisse la case vide orpheline plutôt que
 * de bloquer la suppression — voir PersonnelFichier::libelle() pour
 * l'affichage de secours dans ce cas.
 *
 * `document_id` nullable + `nullOnDelete()`, `personnel_id` en
 * `cascadeOnDelete()` : mêmes raisons que etudiant_fichiers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personnel_fichiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personnel_id')->constrained('personnels')->cascadeOnDelete();
            $table->unsignedInteger('numero');
            $table->foreignId('type_piece_personnel_id')->nullable()->constrained('types_pieces_personnel')->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamps();

            $table->unique(['personnel_id', 'numero'], 'personnel_fichiers_numero_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personnel_fichiers');
    }
};
