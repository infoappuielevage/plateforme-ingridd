<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suivi des étudiants (07/12/2026, liste de champs validée par le client) —
 * étape 1 : le modèle de données.
 *
 *  - etudiants : identité complète, entrée à INGRIDD, devenir (insertion) ;
 *  - etudiant_parcours : un cursus suivi (filière + diplôme préparé BTS /
 *    DTS / Licence / Master / Doctorat, années, statut En cours / Achevé /
 *    Abandon), relié au PV de soutenance quand il existe (date, mention,
 *    retrait du diplôme lus dans le PV : pas de double saisie). Les
 *    inscriptions annuelles (une par année académique) ne changent pas ;
 *  - etudiant_stages : plusieurs stages par étudiant ;
 *  - pv_soutenances.etudiant_id / attestations.etudiant_id : rattachement
 *    au dossier de l'étudiant (facultatif : les anciens PV/attestations
 *    sans étudiant restent valides).
 *
 * Tous les nouveaux champs sont facultatifs : aucun dossier existant ne
 * devient invalide.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('etudiants', function (Blueprint $table) {
            $table->string('sexe', 1)->nullable()->after('prenoms');
            $table->date('date_naissance')->nullable()->after('sexe');
            $table->string('lieu_naissance', 150)->nullable()->after('date_naissance');
            $table->string('nationalite', 100)->nullable()->after('lieu_naissance');
            $table->string('telephone', 50)->nullable()->after('nationalite');
            $table->string('telephone_secondaire', 50)->nullable()->after('telephone');
            $table->string('email', 150)->nullable()->after('telephone_secondaire');
            $table->string('matricule_bibliotheque', 50)->nullable()->after('email');
            $table->unsignedSmallInteger('annee_entree')->nullable()->after('matricule_bibliotheque');
            $table->string('statut_entree', 20)->nullable()->after('annee_entree');
            $table->string('situation_actuelle', 20)->nullable()->after('statut_entree');
            $table->string('employeur_actuel', 150)->nullable()->after('situation_actuelle');
            $table->date('situation_mise_a_jour_le')->nullable()->after('employeur_actuel');

            $table->index('matricule_bibliotheque');
            $table->index('annee_entree');
            $table->index('sexe');
        });

        Schema::create('etudiant_parcours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etudiant_id')->constrained('etudiants')->cascadeOnDelete();
            $table->foreignId('filiere_id')->nullable()->constrained('filieres')->nullOnDelete();
            $table->string('diplome', 10);
            $table->unsignedSmallInteger('annee_debut')->nullable();
            $table->unsignedSmallInteger('annee_fin')->nullable();
            $table->string('statut', 10)->default('en_cours');
            $table->foreignId('pv_soutenance_id')->nullable()->constrained('pv_soutenances')->nullOnDelete();
            $table->string('diplome_obtenu', 150)->nullable();
            $table->date('date_soutenance')->nullable();
            $table->date('date_retrait_diplome')->nullable();
            $table->text('observation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['diplome', 'statut']);
            $table->index('annee_debut');
        });

        Schema::create('etudiant_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etudiant_id')->constrained('etudiants')->cascadeOnDelete();
            $table->foreignId('etudiant_parcours_id')->nullable()->constrained('etudiant_parcours')->nullOnDelete();
            $table->string('structure', 150);
            $table->string('lieu', 150)->nullable();
            $table->string('duree', 50)->nullable();
            $table->date('date_debut')->nullable();
            $table->date('date_fin')->nullable();
            $table->timestamps();
        });

        Schema::table('pv_soutenances', function (Blueprint $table) {
            $table->foreignId('etudiant_id')->nullable()->constrained('etudiants')->nullOnDelete();
        });

        Schema::table('attestations', function (Blueprint $table) {
            $table->foreignId('etudiant_id')->nullable()->constrained('etudiants')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attestations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('etudiant_id');
        });

        Schema::table('pv_soutenances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('etudiant_id');
        });

        Schema::dropIfExists('etudiant_stages');
        Schema::dropIfExists('etudiant_parcours');

        Schema::table('etudiants', function (Blueprint $table) {
            $table->dropIndex(['matricule_bibliotheque']);
            $table->dropIndex(['annee_entree']);
            $table->dropIndex(['sexe']);
            $table->dropColumn([
                'sexe', 'date_naissance', 'lieu_naissance', 'nationalite', 'telephone', 'telephone_secondaire',
                'email', 'matricule_bibliotheque', 'annee_entree', 'statut_entree', 'situation_actuelle',
                'employeur_actuel', 'situation_mise_a_jour_le',
            ]);
        });
    }
};
