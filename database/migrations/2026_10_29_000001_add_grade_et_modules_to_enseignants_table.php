<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enrichissement du dossier Enseignant (demande explicite du client, suite
 * à "le tableau de bord enseignant n'est pas assez riche") :
 *
 * - `grade` (ex. "Maître de conférences", "Assistant"...) : texte libre,
 *   réservé à l'ADMINISTRATION (voir EnseignantController::validerIdentite()
 *   — jamais exposé dans le formulaire "Mon profil" de App\Http\Controllers\
 *   Portail\PortailController) — un grade est une information vérifiée par
 *   les Ressources humaines, pas une déclaration de l'enseignant lui-même.
 *   Le document qui le justifie (ex. arrêté/attestation de grade) reste une
 *   PIÈCE DU DOSSIER ordinaire (voir Référentiels > Types de pièces
 *   (enseignant), à ajouter soi-même depuis cet écran — pas de nouveau type
 *   créé en dur ici, ce référentiel est déjà entièrement piloté par
 *   l'administration sans migration).
 *
 * - `modules_enseignables` (ex. "Algèbre L1, Analyse L2, Bases de
 *   données...") : texte libre, déclaré par l'ENSEIGNANT LUI-MÊME depuis son
 *   espace (voir PortailController::profilMettreAJour()), modifiable aussi
 *   par l'administration en cas de correction — demande explicite du
 *   client : "lui permettre également de renseigner une liste de modules
 *   auquel il peut enseigner", en saisie libre (pas de référentiel séparé,
 *   même principe que `specialite` depuis l'origine de ce module).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->string('grade', 150)->nullable()->after('specialite');
            $table->text('modules_enseignables')->nullable()->after('grade');
        });
    }

    public function down(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->dropColumn(['grade', 'modules_enseignables']);
        });
    }
};
