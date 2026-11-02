<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Clôture de l'audit du menu "Tous les documents" (voir le docblock de
 * database/seeders/TypeDocumentSeeder.php et de App\Support\TypesEcranDedie
 * pour l'historique complet des décisions prises type par type il y a
 * quelques jours) : désactive pour de bon les derniers codes que le client a
 * confirmé comme "déjà couverts ailleurs, rien à construire" — jusqu'ici
 * laissés tels quels en base, sans qu'une migration ne vienne réellement
 * appliquer la décision.
 *
 * `ORGANIGRAMME`, `CAHIER_CHARGE_MINISTERE`, `UNUPEL`, `LISTE_PERSONNEL`
 * (rejoignent "Dossier INGRIDD" comme simples pièces ajoutées à la main),
 * `DOSSIER_EXTENSION_FILIERE`, `NOTICE_RENSEIGNEMENT`, `SPOT_TELE_RADIO`
 * (rejoignent "Fiche de renseignement"), `CANEVAS_RAPPORT_RENTREE`
 * (couvert par Rapports de rentrée/fin d'année), `LISTE_DIPLOME` (couvert
 * par le registre PV de soutenance) et `BORDEREAU` (couvert par le module
 * Dépenses) étaient déjà désactivés depuis
 * 2026_10_06_000001_desactiver_types_document_non_prioritaires.php et
 * n'ont jamais été réactivés depuis — inclus ici uniquement par prudence
 * (idempotent, aucun effet si déjà `actif = false`), pour que CETTE
 * migration serve de point de clôture unique et explicite à tout l'audit,
 * plutôt que de laisser la preuve de la décision éparpillée dans plusieurs
 * anciens docblocks.
 *
 * `COURRIER` ("Correspondance et lettre de partenariat") est le seul
 * changement réel ici : réactivé entre-temps par
 * 2026_10_31_000013_activer_courrier_note_information.php (étape
 * intermédiaire avant la construction de Courrier Arrivée/Départ), il est
 * redevenu inutile une fois ces deux écrans dédiés en place — confirmé par
 * le client ("les fichier courrier ne sont plus necessaire, le menu
 * Courrier Arrivée/Départ remplace deja ça"). `TypeDocumentSeeder::
 * CODES_ACTIFS_PAR_DEFAUT` est corrigé dans le même commit pour que ce code
 * ne soit plus réactivé par erreur sur une installation neuve.
 *
 * `ATTESTATION` (seul cas "laissé de côté" lors du premier passage de
 * l'audit) est confirmée aujourd'hui par le client comme déjà prise en
 * compte par le registre PV de soutenance (voir `retrait_attestation_succes`
 * sur App\Models\PvSoutenance, migration
 * 2026_10_29_000002_add_retrait_attestation_succes_to_pv_soutenances_table.php)
 * — déjà désactivée depuis 2026_10_06_000001, incluse ici pour la même
 * raison de clôture explicite que les dix codes ci-dessus.
 *
 * Aucune donnée supprimée : les documents déjà classés sous l'un de ces
 * types restent inchangés et consultables depuis "Tous les documents"
 * (filtrable par type) — seul le formulaire de création n'en propose plus
 * de nouveaux. Réversible via `down()`.
 *
 * Avec cette migration, tous les types actifs sans écran dédié se résument
 * désormais à `AUTRE` (filet de sécurité générique, volontairement gardé)
 * et aux sept types confirmés par le client comme un fourre-tout générique
 * assumé : `CONGE`, `DIPLOME`, `FACTURE`, `LISTE_ETUDIANTS`,
 * `ORDRE_MISSION`, `RAPPORT` — "Tous les documents" reste donc nécessaire
 * pour ces huit-là, le menu n'est pas supprimé, seulement ramené à son
 * périmètre réellement utile.
 */
return new class extends Migration
{
    private const CODES_DESACTIVES = [
        'ORGANIGRAMME', 'CAHIER_CHARGE_MINISTERE', 'UNUPEL', 'LISTE_PERSONNEL',
        'DOSSIER_EXTENSION_FILIERE', 'NOTICE_RENSEIGNEMENT', 'SPOT_TELE_RADIO',
        'CANEVAS_RAPPORT_RENTREE', 'LISTE_DIPLOME', 'BORDEREAU',
        'COURRIER', 'ATTESTATION',
    ];

    public function up(): void
    {
        DB::table('type_documents')->whereIn('code', self::CODES_DESACTIVES)->update(['actif' => false]);
    }

    public function down(): void
    {
        DB::table('type_documents')->whereIn('code', self::CODES_DESACTIVES)->update(['actif' => true]);
    }
};
