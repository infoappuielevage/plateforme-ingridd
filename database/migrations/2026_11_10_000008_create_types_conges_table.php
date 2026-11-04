<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référentiel des catégories de congés — demande explicite du client, "FAIT
 * un autre ecrran pour les AUTORISATION DE congés et reprise comme pour la
 * gestion des depenses", EXACT MIROIR de
 * 2026_10_20_000001_create_types_depenses_table.php (voir son docblock pour
 * le raisonnement complet) : une liste gérée depuis l'administration (ex.
 * "Congé annuel", "Congé maladie", "Congé maternité", "Permission
 * exceptionnelle"...), jamais figée dans le code — voir
 * App\Models\TypeConge::synchroniserCasesRetroactives()/
 * synchroniserPourAnnee(). Aucune catégorie n'est pré-remplie par un seeder
 * (contrairement aux dépenses, où le client avait donné une liste explicite
 * "Bancaire/Vacataire/Salaires/Achats") : l'écran "Catégories de congés" est
 * entièrement administrable dès le départ.
 *
 * `code` : clé stable utilisée par l'URL de chaque onglet (voir routes/web.php,
 * `{typeConge:code}`) — jamais modifiable après création (voir
 * TypeCongeController::valider()), même principe que App\Models\TypeDepense.
 *
 * `actif` + SoftDeletes : désactiver une catégorie arrête la création de
 * nouvelles cases (nouvelles années académiques ET synchronisation
 * rétroactive) sans jamais toucher aux cases déjà créées — même garde-fou
 * que les autres référentiels "extensibles" de ce projet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('types_conges', function (Blueprint $table) {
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
        Schema::dropIfExists('types_conges');
    }
};
