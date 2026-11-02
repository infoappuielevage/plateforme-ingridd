<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Suivi du retrait PHYSIQUE de l'attestation de succès — demande explicite du
 * client ("intégrer également dans le PV de soutenance l'attestation de
 * succès, comme pour le diplôme, pour savoir quand elle a été retirée et par
 * qui"). EXACT MIROIR du mécanisme déjà en place pour le diplôme — voir le
 * docblock de 2026_10_05_000001_add_retrait_diplome_to_pv_soutenances_table.php
 * pour le détail complet des deux dates distinctes
 * (`attestation_succes_date_retrait`, saisie à la main, vs.
 * `attestation_succes_retrait_enregistre_le`, toujours "maintenant").
 *
 * Les colonnes "qui a retiré" réutilisent EXACTEMENT les mêmes valeurs que le
 * diplôme (voir App\Models\PvSoutenance, constantes RETIRANT_ETUDIANT,
 * RETIRANT_AUTRE et RETIRANTS) : "L'étudiant lui-même" ou "Une autre
 * personne" a le même sens pour les deux documents, inutile de dupliquer ces
 * constantes.
 *
 * Nouvelle case fixe (voir App\Models\PvSoutenanceFichier::ROLE_ATTESTATION_SUCCES,
 * ajoutée à ROLES_FIXES) : un PV de soutenance CRÉÉ APRÈS cette migration
 * reçoit automatiquement sa case via PvSoutenanceController::creerCasesVides()
 * (qui boucle sur ROLES_FIXES), mais les PV déjà existants ne l'ont pas —
 * cette migration la crée donc rétroactivement pour chacun d'eux, MÊME
 * PRINCIPE que App\Models\TypePieceEtudiant::synchroniserCasesRetroactives()
 * (ici fait directement en SQL plutôt que via un modèle, ROLES_FIXES étant une
 * liste figée dans le code plutôt qu'un référentiel administrable).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Chaque colonne est vérifiée INDIVIDUELLEMENT (plutôt qu'un seul
        // garde-fou global sur la première colonne) : la toute première
        // tentative de cette migration a échoué EN COURS DE ROUTE (voir plus
        // bas, "Identifier name... is too long") — sur MySQL, une colonne
        // ajoutée par une instruction ALTER TABLE déjà passée reste en base
        // même si une instruction SUIVANTE échoue ensuite (pas de rollback
        // transactionnel des DDL). Un garde-fou global aurait donc, au
        // nouvel essai, soit tout retenté en double (erreur "colonne déjà
        // existante"), soit tout sauté y compris la contrainte manquante —
        // selon laquelle des colonnes avait déjà été créée. Idempotent
        // colonne par colonne, cette migration se répare donc elle-même
        // quel que soit l'état où l'essai précédent s'est arrêté.
        Schema::table('pv_soutenances', function (Blueprint $table) {
            if (! Schema::hasColumn('pv_soutenances', 'attestation_succes_retirant')) {
                // 'etudiant' | 'autre' — voir App\Models\PvSoutenance::RETIRANT_*.
                $table->string('attestation_succes_retirant', 20)->nullable()->after('diplome_retrait_enregistre_le');
            }
            if (! Schema::hasColumn('pv_soutenances', 'attestation_succes_nom_retirant')) {
                // Uniquement renseigné quand attestation_succes_retirant = 'autre'.
                $table->string('attestation_succes_nom_retirant', 150)->nullable()->after('attestation_succes_retirant');
            }
            if (! Schema::hasColumn('pv_soutenances', 'attestation_succes_date_retrait')) {
                $table->date('attestation_succes_date_retrait')->nullable()->after('attestation_succes_nom_retirant');
            }
            if (! Schema::hasColumn('pv_soutenances', 'attestation_succes_retrait_enregistre_par_id')) {
                $table->foreignId('attestation_succes_retrait_enregistre_par_id')->nullable()->after('attestation_succes_date_retrait');
            }
            if (! Schema::hasColumn('pv_soutenances', 'attestation_succes_retrait_enregistre_le')) {
                $table->timestamp('attestation_succes_retrait_enregistre_le')->nullable()->after('attestation_succes_retrait_enregistre_par_id');
            }
        });

        // Contrainte nommée explicitement (court) : le nom auto-généré par
        // ->constrained() ("pv_soutenances_attestation_succes_retrait_
        // enregistre_par_id_foreign") dépasse la limite MySQL de 64
        // caractères pour un identifiant — SQLSTATE[42000] "Identifier
        // name... is too long", vu en pratique au premier `php artisan
        // migrate` du client (la colonne elle-même avait déjà été créée par
        // l'instruction ALTER TABLE précédente, voir le commentaire
        // ci-dessus — seule CETTE instruction-ci avait échoué). MÊME
        // PRINCIPE que 2026_10_20_000004_create_liste_finance_etudiant_
        // fichiers_table.php. Ajoutée séparément et seulement si absente
        // (vérifiée via information_schema, voir contrainteExiste()
        // ci-dessous) pour ne jamais retenter une contrainte déjà en place.
        if (! $this->contrainteExiste('pv_soutenances_att_succes_retrait_par_foreign')) {
            Schema::table('pv_soutenances', function (Blueprint $table) {
                $table->foreign('attestation_succes_retrait_enregistre_par_id', 'pv_soutenances_att_succes_retrait_par_foreign')
                    ->references('id')->on('users')->nullOnDelete();
            });
        }

        // Backfill rétroactif de la nouvelle case fixe — voir le docblock ci-dessus.
        $maintenant = now();

        DB::table('pv_soutenances')->orderBy('id')->pluck('id')->each(function (int $pvSoutenanceId) use ($maintenant) {
            $existeDeja = DB::table('pv_soutenance_fichiers')
                ->where('pv_soutenance_id', $pvSoutenanceId)
                ->where('role', 'attestation_succes')
                ->exists();

            if (! $existeDeja) {
                DB::table('pv_soutenance_fichiers')->insert([
                    'pv_soutenance_id' => $pvSoutenanceId,
                    'role' => 'attestation_succes',
                    'champ_supplementaire_id' => null,
                    'document_id' => null,
                    'created_at' => $maintenant,
                    'updated_at' => $maintenant,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Symétrique du backfill ci-dessus : retire la case créée rétroactivement
        // (aucun document n'a pu y être déposé, le rôle n'existant pas avant
        // cette migration).
        DB::table('pv_soutenance_fichiers')->where('role', 'attestation_succes')->delete();

        Schema::table('pv_soutenances', function (Blueprint $table) {
            // Nom explicite (voir up()) — dropForeign(['colonne']) viserait
            // le nom AUTO-GÉNÉRÉ (trop long), jamais celui réellement créé ici.
            $table->dropForeign('pv_soutenances_att_succes_retrait_par_foreign');
            $table->dropColumn([
                'attestation_succes_retirant',
                'attestation_succes_nom_retirant',
                'attestation_succes_date_retrait',
                'attestation_succes_retrait_enregistre_par_id',
                'attestation_succes_retrait_enregistre_le',
            ]);
        });
    }

    /** Vrai si une contrainte de ce nom existe déjà sur la base courante — voir le commentaire au point d'appel dans up(). */
    protected function contrainteExiste(string $nom): bool
    {
        // `information_schema.table_constraints` n'existe que sur
        // MySQL/Postgres — absent sur SQLite (utilisé par la suite de
        // tests, voir phpunit.xml : DB_CONNECTION=sqlite, :memory:), où
        // cette requête échouait systématiquement ("no such table:
        // information_schema.table_constraints"), faisant échouer la
        // migration — et donc la quasi-totalité de la suite via
        // RefreshDatabase — avant même d'atteindre un seul test. Or ce
        // garde-fou n'a de sens que pour le problème qu'il résout (voir le
        // commentaire au point d'appel : nom de contrainte AUTO-GÉNÉRÉ
        // dépassant la limite MySQL de 64 caractères) : sur une base
        // fraîchement migrée (SQLite de test, ou toute autre base que
        // MySQL), la contrainte ne peut de toute façon jamais déjà exister.
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        return DB::table('information_schema.table_constraints')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'pv_soutenances')
            ->where('constraint_name', $nom)
            ->exists();
    }
};
