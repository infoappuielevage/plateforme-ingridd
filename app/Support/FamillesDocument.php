<?php

namespace App\Support;

/**
 * Regroupement des types de document en familles logiques, pour les onglets
 * de la liste des documents (voir DocumentController::index() et
 * resources/views/gestion/documents/index.blade.php) — sur demande du
 * client, pour faciliter la gestion sur une liste qui compte de plus en
 * plus de types (26+ depuis la refonte complète du référentiel, voir
 * TypeDocumentSeeder) plutôt qu'un onglet par type exact, beaucoup trop
 * chargé visuellement pour un gain limité (la liste a de toute façon déjà
 * un filtre "Type" précis).
 *
 * Reprend à l'identique le regroupement qu'avait
 * App\Filament\Resources\DocumentResource\Pages\ListDocuments::getTabs()
 * (remplacée, plus de Filament) : basé sur le `code` des types (pas leur id
 * ni leur libellé, modifiables depuis Administration > Référentiels > Types
 * de documents) — un type renommé reste dans son onglet, un type
 * introuvable (référentiel vidé) fait simplement que l'onglet correspondant
 * n'affiche rien, sans erreur.
 *
 * Un nouveau type de document créé depuis l'administration avec un `code`
 * qui n'est dans aucune des listes ci-dessous n'apparaît que dans "Tous" —
 * limite connue d'un classement en dur, mais un onglet fixe est ce qui a
 * été demandé (l'alternative, un réglage d'administration pour ranger
 * chaque type dans une famille, serait disproportionnée pour ce besoin).
 *
 * NETTOYAGE DES ONGLETS (demande explicite du client, "que les types de
 * document ayant leur propre écran n'apparaissent plus là-bas... que ça
 * prenne uniquement en compte les types qui n'ont pas d'écran") : tout code
 * figurant dans App\Support\TypesEcranDedie::CODES est désormais retiré des
 * listes ci-dessous. Ce n'était déjà PLUS un vrai doublon de données —
 * DocumentController::requeteListe() exclut depuis longtemps ces mêmes
 * codes de la requête (`whereNotIn('type_document_id', TypesEcranDedie::
 * ids())`, faille de sécurité déjà corrigée, voir son docblock) — mais les
 * laisser dans ces listes gardait des onglets qui ANNONÇAIENT des types
 * (ex. "Académique" listait PV de soutenance, Relevés de notes...) qui ne
 * pouvaient plus jamais y apparaître : un onglet trompeur plutôt qu'une
 * vraie fuite de données. `BILAN_COURS_LIGNE`, qui traînait encore dans
 * "Académique" sous son ANCIEN code (renommé `BILAN_COURS_SOIR`, voir
 * 2026_11_07_000003_renommer_type_bilan_cours_en_ligne_en_soir.php), est
 * retiré pour la même raison — ce code figure de toute façon aussi dans
 * TypesEcranDedie::CODES sous son nom actuel.
 *
 * Chaque onglet ne garde donc plus que les types réellement SANS écran
 * dédié (le fourre-tout générique encore consultable depuis "Tous les
 * documents"). Après ce nettoyage, l'onglet "Académique" ne contenait plus
 * qu'un seul type restant (`LISTE_ETUDIANTS`, déjà inactif) — demande
 * explicite du client de retirer carrément cet onglet, À L'ÉPOQUE, plutôt
 * que de garder un onglet à un seul type : ses éventuels documents restent
 * consultables depuis "Tous" (aucune donnée touchée, voir le principe du
 * classement en dur ci-dessus : un code absent de toutes les listes retombe
 * sur "Tous").
 *
 * "AVOIR UN ÉCRAN DÉDIÉ" ≠ "QUITTER CE REGROUPEMENT VISUEL" — précision
 * apportée après coup (voir aussi le docblock de App\Support\TypesEcranDedie,
 * "deux usages différents, pas une duplication") : le nettoyage ci-dessus ne
 * retirait un code d'un onglet QUE lorsque le client demandait explicitement
 * à ne plus le voir annoncé ici (cas de PV_SOUTENANCE/PV_DELIBERATION/
 * RELEVE_NOTES/CONTRAT/CANDIDAT_BTS...), pas automatiquement à chaque nouvel
 * ajout à TypesEcranDedie::CODES. PV_REUNION (voir App\Http\Controllers\
 * ReunionController) et DOSSIER_ETUDIANT (voir App\Http\Controllers\
 * EtudiantController) ont chacun rejoint leur écran dédié SANS qu'un tel
 * retrait ne soit demandé : PV_REUNION reste dans CODES_GOUVERNANCE, et
 * DOSSIER_ETUDIANT a fait RENAÎTRE l'onglet "Académique" ci-dessous (retiré
 * plus haut faute d'autre type restant, pas par principe) — CODES_ACADEMIQUE
 * reprend les autres types déjà liés aux étudiants (`LISTE_ETUDIANTS`,
 * `RELEVE_NOTES`, `PV_DELIBERATION`, `PV_SOUTENANCE`), eux aussi dans
 * TypesEcranDedie::CODES mais toujours pertinents pour ce classement visuel.
 *
 * ATTESTATION a rejoint TypesEcranDedie::CODES à son tour, pour la même
 * raison que lors du nettoyage ci-dessus (demande explicite du client, "peut
 * tu creer un ecran dedier uniquement pour les attestations a part") — voir
 * App\Http\Controllers\AttestationController. Comme pour PV_REUNION/
 * DOSSIER_ETUDIANT ci-dessus, ce nouvel écran dédié (qui gère la SAISIE,
 * voir son docblock, l'exclusion du sous-type "Succès") n'a PAS fait quitter
 * ATTESTATION de CODES_DIPLOMES_ATTESTATIONS : aucune demande explicite du
 * client en ce sens, et App\Http\Controllers\SecretariatController continue
 * d'ailleurs lui aussi de servir une page de LISTE générique pour ce type
 * (voir son propre docblock). ATTESTATION reste donc dans cet onglet, aux
 * côtés de `DIPLOME` (son équivalent historique, désactivé) et
 * `LISTE_DIPLOME` (couvert par le PV de soutenance, voir
 * database/seeders/TypeDocumentSeeder.php).
 *
 * CONGE a rejoint TypesEcranDedie::CODES à son tour avec le nouvel écran
 * "Gestion des congés" (demande explicite du client, voir le docblock de
 * App\Http\Controllers\CongeController) — retiré de CODES_RH_PERSONNEL
 * ci-dessous pour la même raison que lors du nettoyage ci-dessus (trouvé en
 * vérifiant cette liste après l'ajout de l'écran dédié : un onglet qui
 * annonçait encore un type ne pouvant plus jamais y apparaître).
 */
class FamillesDocument
{
    /** Types liés aux étudiants — chacun a désormais son propre écran dédié (voir App\Support\TypesEcranDedie) mais reste dans cet onglet visuel (voir le docblock de la classe, "deux usages différents, pas une duplication") : DOSSIER_ETUDIANT a fait renaître cet onglet aux côtés des autres types déjà liés aux étudiants. */
    private const CODES_ACADEMIQUE = ['LISTE_ETUDIANTS', 'RELEVE_NOTES', 'PV_DELIBERATION', 'PV_SOUTENANCE', 'DOSSIER_ETUDIANT'];

    /** Ancien "Diplôme" (désactivé mais des documents peuvent encore y être classés), listes des diplômés, et ATTESTATION — ce dernier a rejoint App\Support\TypesEcranDedie avec le nouvel écran "Attestations" mais reste dans cet onglet (voir le docblock de la classe, "deux usages différents, pas une duplication"). */
    private const CODES_DIPLOMES_ATTESTATIONS = ['DIPLOME', 'ATTESTATION', 'LISTE_DIPLOME'];

    /** Dossiers institutionnels sans écran dédié : extension de filière, cahier des charges (Conseils ont désormais le leur, voir le nettoyage ci-dessus). PV_REUNION a lui aussi son écran dédié (voir App\Http\Controllers\ReunionController) mais reste dans cet onglet (voir le docblock de la classe, "deux usages différents, pas une duplication"). */
    private const CODES_GOUVERNANCE = ['DOSSIER_EXTENSION_FILIERE', 'CAHIER_CHARGE_MINISTERE', 'PV_REUNION'];

    /** Personnel, missions — sans écran dédié (Candidats BTS en a désormais un, voir le nettoyage ci-dessus). CONGE retiré (voir le docblock de la classe) : rejoint désormais App\Support\TypesEcranDedie avec le nouvel écran "Gestion des congés". */
    private const CODES_RH_PERSONNEL = ['LISTE_PERSONNEL', 'ORDRE_MISSION'];

    /** Tout le reste sans écran dédié : correspondance générique, bordereaux, communication interne/externe, anciens types génériques désactivés (Facture, Rapport) — Contrats a désormais son écran propre (voir le nettoyage ci-dessus). */
    private const CODES_ADMINISTRATIF = [
        'COURRIER', 'BORDEREAU', 'NOTICE_RENSEIGNEMENT',
        'ORGANIGRAMME', 'SPOT_TELE_RADIO', 'UNUPEL', 'CANEVAS_RAPPORT_RENTREE',
        'FACTURE', 'RAPPORT', 'AUTRE',
    ];

    /**
     * @return array<string, array{label: string, codes: ?array<int, string>}>
     *         'tous' a codes=null (aucun filtre à appliquer), dans l'ordre
     *         d'affichage des onglets.
     */
    public static function onglets(): array
    {
        return [
            'tous' => ['label' => 'Tous', 'codes' => null],
            'academique' => ['label' => 'Académique', 'codes' => self::CODES_ACADEMIQUE],
            'diplomes_attestations' => ['label' => 'Diplômes / Attestations', 'codes' => self::CODES_DIPLOMES_ATTESTATIONS],
            'gouvernance' => ['label' => 'Gouvernance', 'codes' => self::CODES_GOUVERNANCE],
            'rh_personnel' => ['label' => 'RH / Personnel', 'codes' => self::CODES_RH_PERSONNEL],
            'administratif' => ['label' => 'Administratif', 'codes' => self::CODES_ADMINISTRATIF],
        ];
    }

    /** Codes du référentiel appartenant à cet onglet, ou null pour "tous" (aucun filtre) — null aussi pour un onglet inconnu. */
    public static function codesPour(string $onglet): ?array
    {
        return self::onglets()[$onglet]['codes'] ?? null;
    }

    /** Un onglet manquant/inconnu dans l'URL (lien externe, favori obsolète...) retombe silencieusement sur "tous" plutôt qu'une erreur. */
    public static function ongletValide(string $onglet): string
    {
        return array_key_exists($onglet, self::onglets()) ? $onglet : 'tous';
    }

    /**
     * Onglets où Filière/Niveau ont un sens réel pour les documents qui s'y
     * trouvent — demande explicite du client ("revoir les filtres pour bien
     * adapter") : "Académique" en a besoin comme "Diplômes / Attestations"
     * (documents rattachés à une filière/un niveau — voir DocumentSeeder).
     * Sur Gouvernance/RH-Personnel/Administratif, en revanche, ces champs
     * restent systématiquement vides (voir DocumentSeeder, section
     * "documents administratifs génériques", explicitement commentée "sans
     * filière/niveau/année"), si bien que les filtres Filière/Niveau et la
     * colonne composite "Filière / Niveau / Année" du tableau (voir
     * resources/views/gestion/documents/index.blade.php) n'y servaient à
     * rien — et écrasaient l'en-tête du tableau sur trois lignes.
     *
     * "Année académique", elle, reste pertinente partout : seules Filière/Niveau sont
     * masquées ailleurs qu'ici. "Tous" les affiche également : il mélange
     * toutes les familles, impossible de savoir à l'avance si une ligne
     * donnée en a besoin.
     *
     * Les valeurs filiere_id/niveau_id restent acceptées côté serveur si
     * elles arrivent quand même dans l'URL (ancien lien/favori) —
     * DocumentController::requeteListe() ne change pas, seul l'AFFICHAGE du
     * filtre/de la colonne s'adapte ici.
     */
    public static function afficheFiliereNiveau(string $onglet): bool
    {
        return in_array($onglet, ['tous', 'academique', 'diplomes_attestations'], true);
    }
}
