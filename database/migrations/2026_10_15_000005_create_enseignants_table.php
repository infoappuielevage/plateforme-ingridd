<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module "Ressources humaines" > Enseignant — MIROIR volontaire de
 * 2026_10_15_000002_create_personnels_table.php (voir son docblock pour les
 * choix communs), table séparée (demande explicite du client, deux modules
 * distincts). `specialite` remplace `fonction` (matière/domaine enseigné,
 * plutôt qu'un poste administratif) — même principe : texte libre, pas de
 * référentiel séparé.
 *
 * `user_id` : contrairement à Personnel (où le rôle du compte est choisi
 * librement par l'administrateur, voir PersonnelController), le compte créé
 * ici a TOUJOURS le rôle App\Models\User::ROLE_ENSEIGNANT, en lecture/écriture
 * restreinte à son propre "espace" (voir App\Http\Controllers\Portail\PortailController
 * et App\Http\Middleware\RedirigerEnseignantVersPortail) — demande explicite
 * du client : "les enseignants pourront seulement se connecter à leur compte
 * pour intégrer leur document ou pour actualiser les informations de leur
 * compte ou pour télécharger un document".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enseignants', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 150);
            $table->string('prenoms', 150);
            $table->string('email', 150)->unique();
            $table->string('telephone', 50)->nullable();
            $table->date('date_naissance')->nullable();
            $table->string('lieu_naissance', 150)->nullable();
            $table->string('adresse', 255)->nullable();
            $table->string('specialite', 150)->nullable();
            $table->date('date_embauche')->nullable();
            $table->string('photo')->nullable();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enseignants');
    }
};
