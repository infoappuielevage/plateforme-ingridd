<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Courrier arrivée — registre dédié, demande explicite du client ("revons
 * sur... la gestion des courrier d'arrivé(elle se fait par année; la date
 * d'arrivée, date et N° de la correspondance, Expéditeur, objet, service de
 * destination)") et ("je ne veut pas que sa soit relier au document") :
 * AUCUNE colonne document_id ici, contrairement à TOUS les autres écrans
 * dédiés de cette application — une simple fiche de saisie, rien d'autre.
 * Remplace l'ancien mécanisme "COURRIER" épinglé au Secrétariat (voir
 * 2026_11_03_000001_retirer_courrier_note_information_du_secretariat.php).
 *
 * `annee` est une ANNÉE CIVILE SIMPLE (comme App\Models\EtatFinancier), mais
 * PAS unique ici : plusieurs courriers arrivent la même année — ce n'est
 * qu'un repère de classement du registre, pas une clé.
 *
 * `numero_correspondance` est le numéro inscrit par l'EXPÉDITEUR sur sa
 * propre correspondance (pas un numéro attribué par nous) : volontairement
 * PAS unique, deux expéditeurs différents peuvent très bien réutiliser le
 * même numéro de référence.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courriers_arrivee', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('annee');
            $table->date('date_arrivee');
            $table->date('date_correspondance');
            $table->string('numero_correspondance', 100);
            $table->string('expediteur', 200);
            $table->text('objet');
            $table->string('service_destination', 150);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('annee');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courriers_arrivee');
    }
};
