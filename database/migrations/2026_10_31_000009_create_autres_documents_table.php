<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Autres documents" — table des CASES, EXACT MIROIR de
 * 2026_10_31_000005_create_fiches_renseignement_table.php (voir le docblock
 * de 2026_10_31_000008_create_types_autres_documents_table.php pour le
 * contexte complet du principe "type" + "case").
 *
 * Pas de `SoftDeletes` ici, pour la même raison que `fiches_renseignement` :
 * une case n'a aucun sens indépendamment de son type — elle est détruite en
 * cascade (`cascadeOnDelete` sur `type_autre_document_id`) quand le type est
 * supprimé définitivement (après passage par sa propre corbeille), jamais
 * mise à la corbeille elle-même. C'est pour cela que
 * App\Console\Commands\PurgerCorbeilles ne référence ni cette table ni son
 * référentiel (même choix, déjà établi, que "Types de fiches de
 * renseignement" / "fiches_renseignement" — voir le docblock de cette
 * commande).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('autres_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('type_autre_document_id')->constrained('types_autres_documents')->cascadeOnDelete();
            $table->foreignId('filiere_id')->nullable()->constrained('filieres')->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('autres_documents');
    }
};
