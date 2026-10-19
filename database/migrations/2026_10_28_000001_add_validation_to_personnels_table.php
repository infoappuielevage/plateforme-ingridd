<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Permettre à l'administrateur de valider le dossier d'un agent... si le
 * dossier est complet" — demande explicite du client. Deux colonnes, jamais
 * dans App\Models\Personnel::$fillable (volontairement, voir son docblock) :
 * seules PersonnelController::valider()/invalider() les modifient, via
 * forceFill() — même principe que `photo` ailleurs dans ce contrôleur,
 * jamais par un simple update() de formulaire.
 *
 * `valide_par_id` : nullOnDelete() plutôt que cascadeOnDelete() — la
 * suppression du compte de l'administrateur qui a validé un dossier ne doit
 * jamais faire perdre la validation elle-même, seulement la trace de QUI
 * l'a faite.
 *
 * Pas de colonne "complet"/"statut" séparée : la complétude du dossier se
 * calcule à la volée depuis les pièces déposées (voir
 * App\Models\Personnel::estComplet()), qui reste la seule source de
 * vérité — une colonne dupliquée risquerait de se désynchroniser du
 * contenu réel des pièces.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personnels', function (Blueprint $table) {
            $table->timestamp('valide_le')->nullable()->after('compte_cree_automatiquement');
            $table->foreignId('valide_par_id')->nullable()->after('valide_le')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('personnels', function (Blueprint $table) {
            $table->dropConstrainedForeignId('valide_par_id');
            $table->dropColumn('valide_le');
        });
    }
};
