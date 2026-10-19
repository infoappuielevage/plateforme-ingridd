<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module "Ressources humaines" > Personnel — demande explicite du client :
 * "créer une gestion des ressources humaines, pour gérer la liste des
 * personnel de INGRIDD d'une part... chaque personnel aura son compte sur
 * la plateforme auquel on va affecter un rôle et les permissions en
 * fonction de ses autorisations à INGRIDD". Voir le docblock de
 * App\Http\Controllers\PersonnelController pour l'architecture complète.
 *
 * `email` unique et NOT NULL : sert aussi bien à contacter la personne qu'à
 * créer son compte de connexion (voir `user_id` ci-dessous) — un compte a
 * forcément besoin d'un email valable pour recevoir son lien d'invitation.
 *
 * `fonction` (ex. "Secrétaire", "Comptable", "Responsable patrimoine") :
 * simple texte libre, PAS un référentiel séparé — le client n'a jamais
 * demandé un référentiel de fonctions/postes administratif, et un référentiel
 * supplémentaire pour un champ purement descriptif ajouterait de la
 * complexité sans besoin exprimé.
 *
 * `photo` : même principe que PvSoutenance::$photo (disque "public", voir
 * PersonnelController::TYPES_PHOTO_ACCEPTES) — nullable, ajoutable après coup
 * depuis la fiche.
 *
 * `user_id` nullable + unique + `nullOnDelete()` : le compte de connexion
 * lié (voir App\Models\User) — nullable pour ne jamais bloquer une fiche si
 * son compte venait à être supprimé par ailleurs (Administration >
 * Utilisateurs), `unique()` pour qu'un même compte ne soit jamais rattaché à
 * deux fiches Personnel à la fois. En pratique, créé automatiquement EN MÊME
 * TEMPS que la fiche (voir PersonnelController::store()) — demande explicite
 * du client, "automatique avec la fiche".
 *
 * `created_by` nullable + `nullOnDelete()`, SoftDeletes, mêmes conventions
 * que App\Models\Etudiant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personnels', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 150);
            $table->string('prenoms', 150);
            $table->string('email', 150)->unique();
            $table->string('telephone', 50)->nullable();
            $table->date('date_naissance')->nullable();
            $table->string('lieu_naissance', 150)->nullable();
            $table->string('adresse', 255)->nullable();
            $table->string('fonction', 150)->nullable();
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
        Schema::dropIfExists('personnels');
    }
};
