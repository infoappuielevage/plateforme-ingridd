<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référentiel des pièces attendues dans un dossier "Personnel" (module
 * Ressources humaines, demande explicite du client — voir le docblock de
 * App\Http\Controllers\PersonnelController pour le contexte complet) : MÊME
 * PRINCIPE que types_pieces_etudiants (2026_10_09_000001_...), une liste
 * FIXE gérée depuis l'administration plutôt qu'une liste libre, mais en
 * version simplifiée — ce référentiel est créé directement sous sa forme
 * définitive (table neuve, aucune donnée pré-existante à faire migrer),
 * d'où l'absence de la colonne `recurrente` : contrairement à un dossier
 * étudiant (qui progresse d'année académique en année académique), un
 * membre du personnel n'a qu'UNE seule case par type de pièce pour tout son
 * passage à INGRIDD (voir le docblock de 2026_10_15_000003_create_personnel_fichiers_table.php).
 *
 * `code`/`libelle`/`ordre`/`actif` + SoftDeletes : mêmes conventions que
 * App\Models\TypePieceEtudiant (voir son docblock).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('types_pieces_personnel', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('libelle', 150);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('types_pieces_personnel');
    }
};
