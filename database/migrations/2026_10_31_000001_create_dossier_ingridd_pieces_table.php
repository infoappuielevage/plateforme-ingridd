<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Document INGRIDD" (voir le docblock de 2026_10_29_000004_create_statistiques_ingridd_table.php
 * pour le contexte général) — nouveau volet : la gestion du "Dossier
 * INGRIDD", plusieurs fichiers administratifs à archiver pour l'institution
 * elle-même (demande explicite du client, "la gestion des dossier INGRIDD
 * composer plusieurs fichier a archivée : Création de INGRIDD, Ouverture de
 * INGRIDD, Changement de dénomination de INGRIDD, Autorisation d'enseigner
 * de INGRIDD, RCCM de INGRIDD, IFU de INGRIDD, Flyers, Nomination de
 * Directeur Académique de INGRIDD, Statuts de INGRIDD, Cahier de charge du
 * Ministère, etc...").
 *
 * UNE SEULE table, contrairement à App\Models\TypePieceEnseignant/
 * EnseignantFichier (référentiel + case séparés) : ces pièces n'ont aucune
 * dimension "par propriétaire" (ce n'est pas un dossier PAR enseignant/
 * étudiant, c'est LE dossier de l'institution elle-même, un seul exemplaire
 * au total) — même raisonnement que `curriculum_document_id` directement sur
 * App\Models\Programme (voir le docblock de 2026_10_29_000007_create_programmes_table.php) :
 * inutile de séparer "type" et "case" quand il n'y a qu'UNE case par ligne,
 * jamais répétée pour plusieurs propriétaires.
 *
 * `SoftDeletes` + `actif` : référentiel ADMINISTRABLE comme les autres
 * (l'administration peut ajouter d'autres pièces plus tard — demande du
 * client, "etc..." en fin de liste), avec sa propre corbeille (voir
 * App\Http\Controllers\DossierIngriddController::destroy(), même garde-fou
 * "encore utilisé"/fichier déjà déposé que App\Http\Controllers\
 * TypePieceEnseignantController::destroy()).
 *
 * `document_id` nullable, un seul code de type de document partagé
 * `DOSSIER_INGRIDD` pour TOUTES les pièces (voir App\Http\Controllers\
 * DossierIngriddController) — même principe que RECETTE/DEPENSE/CONTRAT
 * (voir le docblock de App\Support\TypesEcranDedie) : un seul écran gère
 * toutes les pièces, pas besoin d'un code par pièce.
 *
 * Les dix pièces citées par le client sont insérées ci-dessous, une seule
 * fois (migration jouée une seule fois, contrairement au seeder) — un
 * administrateur peut ensuite en ajouter d'autres, en modifier l'ordre, ou
 * désactiver l'une d'elles depuis l'écran dédié, sans jamais perdre les dix
 * pièces d'origine. Pas de contrainte d'unicité sur `libelle` : rien
 * n'empêche techniquement deux pièces de même nom, l'administration reste
 * responsable de ne pas en créer en double.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dossier_ingridd_pieces', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 150);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true);
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        $maintenant = now();

        $pieces = [
            'Création de INGRIDD',
            'Ouverture de INGRIDD',
            'Changement de dénomination de INGRIDD',
            "Autorisation d'enseigner de INGRIDD",
            'RCCM de INGRIDD',
            'IFU de INGRIDD',
            'Flyers',
            'Nomination de Directeur Académique de INGRIDD',
            'Statuts de INGRIDD',
            'Cahier des charges du Ministère',
        ];

        foreach ($pieces as $index => $libelle) {
            DB::table('dossier_ingridd_pieces')->insert([
                'libelle' => $libelle,
                'ordre' => ($index + 1) * 10,
                'actif' => true,
                'document_id' => null,
                'created_by' => null,
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dossier_ingridd_pieces');
    }
};
