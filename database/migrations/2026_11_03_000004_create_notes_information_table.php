<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notes d'information — registre dédié, demande explicite du client ("pas
 * relié au document", même structure que le courrier de départ : année,
 * numéro d'ordre, date, destinataire(s)/service(s) concerné(s), objet,
 * observation) : EXACT MIROIR de
 * 2026_11_03_000003_create_courriers_depart_table.php (voir son docblock),
 * `destinataire` renommé `destinataire_service` ici — une note d'information
 * vise souvent un service entier, pas forcément une personne précise — mais
 * même principe de numérotation unique PAR ANNÉE. AUCUNE colonne
 * document_id, remplace l'ancien mécanisme "NOTE_INFORMATION" épinglé au
 * Secrétariat (voir
 * 2026_11_03_000001_retirer_courrier_note_information_du_secretariat.php).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes_information', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('annee');
            $table->string('numero_ordre', 50);
            $table->date('date_note');
            $table->string('destinataire_service', 200);
            $table->text('objet');
            $table->text('observation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // BUG CORRIGÉ ICI : voir le docblock de la migration
            // 2026_11_03_000003_create_courriers_depart_table.php (son exact
            // miroir) — `unique()` bloquait la recréation d'une note dont
            // l'ancienne est seulement à la corbeille ; contrainte désormais
            // portée uniquement par la validation applicative.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notes_information');
    }
};
