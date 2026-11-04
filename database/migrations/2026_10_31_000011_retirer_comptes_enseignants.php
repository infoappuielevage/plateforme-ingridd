<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retire tout compte de connexion du module "Ressources humaines" >
 * Enseignant — demande explicite du client : "dans la gestion des
 * enseignants, j'aimerais que ça reste en interne au lieu qu'on ouvre un
 * compte pour eux, que ce soit les ressources humaines qui gèrent ces
 * documents". Un enseignant ne doit plus JAMAIS avoir de compte de
 * connexion, ni à sa création (voir le nouveau docblock de
 * EnseignantController::store(), qui ne crée plus de App\Models\User) ni
 * rétroactivement pour les fiches déjà créées avant ce changement — d'où la
 * suppression ici des comptes existants, en plus du retrait de la colonne
 * qui les liait.
 *
 * Suppression des comptes AVANT `dropConstrainedForeignId` ci-dessous :
 * `user_id` a `nullOnDelete()` (voir
 * 2026_10_15_000005_create_enseignants_table.php), donc supprimer chaque
 * App\Models\User mettrait de toute façon `enseignants.user_id` à `null` —
 * mais autant lire explicitement, PENDANT que la colonne existe encore, la
 * liste exacte des comptes à supprimer plutôt que de laisser l'effet de bord
 * de la contrainte faire ce travail à notre place.
 *
 * `DB::table(...)` plutôt que les modèles Eloquent (même principe que la
 * migration de suppression de la messagerie) : une migration de nettoyage de
 * données reste indépendante d'une évolution future des modèles. `enseignants`
 * est une table avec SoftDeletes côté Eloquent, mais une requête `DB::table`
 * brute n'applique aucun scope global — les fiches déjà corbeillées sont
 * donc bien incluses, leur compte éventuel supprimé comme les autres.
 *
 * Irréversible (comme la suppression de la messagerie) : les comptes
 * supprimés ici (mots de passe, jetons de réinitialisation...) ne peuvent
 * pas être recréés à l'identique par un `down()` — recréer la seule colonne
 * `user_id`, vide, sans les comptes qu'elle référençait, n'aurait aucun
 * intérêt.
 *
 * `dropUnique` AVANT `dropConstrainedForeignId` : `user_id` a été créée avec
 * `->unique()` (voir 2026_10_15_000005_create_enseignants_table.php), et
 * `dropConstrainedForeignId` ne retire que la contrainte de clé étrangère et
 * la colonne — pas l'index unique. Sous SQLite (utilisé par les tests),
 * supprimer une colonne encore référencée par un index échoue avec "error in
 * index enseignants_user_id_unique after drop column: no such column:
 * user_id" ; il faut donc retirer explicitement cet index avant de retirer
 * la colonne.
 */
return new class extends Migration
{
    public function up(): void
    {
        $utilisateurIds = DB::table('enseignants')
            ->whereNotNull('user_id')
            ->pluck('user_id');

        if ($utilisateurIds->isNotEmpty()) {
            DB::table('users')->whereIn('id', $utilisateurIds)->delete();
        }

        Schema::table('enseignants', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
            $table->dropConstrainedForeignId('user_id');
        });
    }

    public function down(): void
    {
        // Irréversible — voir le docblock de la classe.
    }
};
