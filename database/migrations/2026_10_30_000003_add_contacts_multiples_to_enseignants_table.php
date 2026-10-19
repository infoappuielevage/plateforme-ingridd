<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Coordonnées multiples — demande explicite du client : "ajoute d'autres
 * champs pour leur permettre de renseigner plusieurs adresses mail et
 * plusieurs contacts". `email`/`telephone` restent les champs PRINCIPAUX
 * (email = identifiant de connexion du compte, unique — voir
 * EnseignantController::validerIdentite()/PortailController::
 * profilMettreAJour()) : ces deux nouvelles colonnes portent uniquement les
 * adresses/numéros SECONDAIRES, en plus du principal, jamais à sa place.
 *
 * JSON (tableau de chaînes), pas une table enfant séparée : simple liste de
 * valeurs déclarées librement par l'enseignant/l'administration, sans
 * aucune donnée propre à chaque entrée (pas de "libellé"/"type" par
 * contact) — une table enfant serait une sur-ingénierie ici. Interface de
 * saisie : liste de lignes +Ajouter/Retirer (choix explicite du client),
 * voir resources/views/components/repeteur-texte.blade.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            if (! Schema::hasColumn('enseignants', 'emails_secondaires')) {
                $table->json('emails_secondaires')->nullable()->after('email');
            }
            if (! Schema::hasColumn('enseignants', 'contacts_secondaires')) {
                $table->json('contacts_secondaires')->nullable()->after('telephone');
            }
        });
    }

    public function down(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->dropColumn(['emails_secondaires', 'contacts_secondaires']);
        });
    }
};
