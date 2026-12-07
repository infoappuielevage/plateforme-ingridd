<?php

namespace Database\Seeders;

use App\Models\TypeDocument;
use Illuminate\Database\Seeder;

/**
 * Référentiel des types de documents — REFONTE COMPLÈTE (sur demande du
 * client, qui a recensé la liste réelle des documents gérés à INGRIDD, bien
 * plus riche que les quelques types génériques de départ).
 *
 * Principe (même logique que le passage Diplôme/Attestation avant elle) :
 * `updateOrCreate(['code' => ...], [...])`, jamais un `delete()` — un type
 * qui existe déjà (même code) est simplement renommé/réordonné, un document
 * déjà classé dedans ne perd donc jamais son type. Pour les types de
 * l'ancienne liste qui n'ont PAS d'équivalent évident dans la nouvelle
 * (`LISTE_ETUDIANTS`, `DIPLOME`, `FACTURE`, `RAPPORT`), on les désactive
 * (`actif = false`) plutôt que de les supprimer : les documents déjà
 * classés dedans restent visibles/modifiables tels quels (voir
 * DocumentResource, `Select::make('type_document_id')` ne propose que les
 * types actifs pour un NOUVEAU document), mais on arrête d'en proposer de
 * nouveaux avec ce type précis.
 *
 * Trois types de l'ancienne liste sont réutilisés tels quels par la
 * nouvelle (mêmes documents déjà classés, aucune perte) :
 * - `ATTESTATION` (libellé déjà identique) — garde ses champs dédiés
 *   (titulaire, numéro, date de délivrance, mention, statut de retrait, voir
 *   App\Support\TypesDiplome et DocumentResource) et reçoit en plus des
 *   sous-types (voir SousTypeDocumentSeeder) ;
 * - `PV_SOUTENANCE` (libellé déjà identique) — garde ses champs dédiés
 *   (thème, date de soutenance, jury, voir App\Support\TypesPvSoutenance) ;
 * - `PV_DELIBERATION` → renommé "Délibération", reçoit des sous-types
 *   (Licence/Master) mais AUCUN champ dédié nouveau : sur demande explicite
 *   du client, les champs dédiés existants restent réservés aux deux types
 *   ci-dessus, pas étendus à "Délibération" ni aux nouveaux types.
 * `CONTRAT`, `COURRIER` et `RELEVE_NOTES` sont aussi réutilisés (juste
 * renommés) : `CONTRAT` → "Contrats", `COURRIER` → "Correspondance et
 * lettre de partenariat", `RELEVE_NOTES` → "Relevés de notes".
 *
 * Quelques libellés fournis par le client ont été légèrement corrigés
 * (fautes de frappe/orthographe : "Carnevas" → "Canevas", "rentré" →
 * "rentrée", "personel" → "personnel", "Diplomé" → "diplômés", "cahier de
 * charge" → "cahier des charges") — le sens n'a pas changé.
 *
 * `AUTRE` ("Autre") est conservé activement en plus de la liste du client,
 * comme filet de sécurité générique pour un document qui ne correspond à
 * aucun type précis — sans ça, un tel document n'aurait litéralement aucun
 * type possible à choisir.
 *
 * Quatre types avaient été désignés comme priorité de mise en place de
 * l'espace de gestion (sur demande explicite du client, "avant de revoir
 * les autres"), chacun avec ses champs complémentaires propres :
 * - `ATTESTATION` (et `DIPLOME`, son équivalent retiré, voir plus bas) —
 *   "Gestion des diplômes" : `champs_diplome_actifs`.
 * - `PV_SOUTENANCE` — "Registre des soutenances" (numérisation du registre
 *   papier, voir App\Support\TypesPvSoutenance) : `champs_soutenance_actifs`.
 * - `RELEVE_NOTES` — "Gestion des relevés de notes" : `champ_semestre_actif`.
 * - `PV_DELIBERATION` — "Gestion des PV de délibération" : volontairement
 *   SANS champ complémentaire (voir le docblock plus haut : demande
 *   explicite du client de ne pas étendre les champs dédiés à ce type).
 *
 * À l'origine, ces quatre types recevaient aussi `epingle_secretariat =
 * true` — une entrée dans le menu "Secrétariat" (voir
 * resources/views/layouts/gestion.blade.php) pointant vers une page
 * générique listant les App\Models\Document de ce type (voir
 * SecretariatController). PV_SOUTENANCE, RELEVE_NOTES et PV_DELIBERATION
 * ont depuis chacun reçu un véritable écran dédié — App\Models\PvSoutenance/
 * SessionDeliberation/SessionReleve, avec leur propre lien direct dans la
 * sidebar (voir PvSoutenanceController/SessionDeliberationController/
 * SessionReleveController) — bien plus complet que la simple liste de
 * fichiers du Secrétariat (un enregistrement par étudiant/session, pas
 * juste un fichier). `epingle_secretariat` est donc retiré des trois pour
 * ne plus avoir deux chemins différents vers la même chose (demande
 * explicite du client, "plus de doublons"). `ATTESTATION` a, depuis, reçu à
 * son tour un véritable écran dédié — App\Models\Attestation, voir
 * App\Http\Controllers\AttestationController et la migration
 * 2026_11_10_000003_retirer_attestation_du_secretariat.php — et perdu son
 * entrée Secrétariat pour la même raison que les trois premiers (à
 * l'exception du sous-type "Succès", désormais pris en charge par le PV de
 * soutenance plutôt que par ce nouvel écran).
 *
 * Les documents déjà déposés via le Secrétariat pour ces trois types AVANT
 * ce changement restent inchangés en base (toujours de vrais
 * App\Models\Document, `type_document_id` intact) — mais ne sont PLUS
 * consultables depuis "Tous les documents" (voir App\Support\TypesEcranDedie
 * et le docblock de App\Http\Controllers\DocumentController::index() : un
 * document d'écran dédié en est désormais exclu de la liste générale, faille
 * de sécurité corrigée, "revoir la sécurité pour éviter l'accessibilité à
 * des pages confidentielles sans autorisation") ; seul leur écran dédié
 * respectif (PvSoutenanceController/SessionDeliberationController/
 * SessionReleveController) les affiche désormais, le raccourci Secrétariat
 * ayant lui aussi disparu — aucune donnée n'est touchée, seule leur voie
 * d'accès change.
 *
 * Tout autre type reste utilisable normalement (liste générale des
 * documents, filtrable par type) mais sans entrée dédiée tant que l'admin
 * ne l'épingle pas lui-même depuis Administration > Référentiels > Types de
 * documents — voir la migration 2026_09_29_000021_... pour le détail de ces
 * quatre colonnes, toutes modifiables depuis l'administration sans toucher
 * au code.
 *
 * Menu allégé (demande explicite du client, "trop d'éléments dont on a plus
 * besoin pour le moment... on reconstruira au fur et à mesure qu'on
 * avance") : sur une INSTALLATION NEUVE, seuls `PV_SOUTENANCE`,
 * `PV_DELIBERATION`, `RELEVE_NOTES`, `PV_REUNION`, `DOSSIER_ETUDIANT`,
 * `ETAT_FINANCIER`, `RECETTE`, `DEPENSE`, `LISTE_ETUDIANTS_FINANCES`,
 * `CONTRAT` (les écrans dédiés déjà construits) et `AUTRE`
 * (filet de sécurité, voir plus haut) sont créés `actif = true` — voir
 * CODES_ACTIFS_PAR_DEFAUT ci-dessous. Sur la base déjà en service, ce même
 * changement a été appliqué une fois pour toutes par la migration
 * 2026_10_06_000001_desactiver_types_document_non_prioritaires (voir son
 * docblock) plutôt qu'ici. `DOSSIER_ETUDIANT`, `ETAT_FINANCIER`,
 * `RECETTE`, `DEPENSE` et `LISTE_ETUDIANTS_FINANCES`, arrivés plus tard
 * (avec leurs contrôleurs dédiés respectifs), n'ont pas besoin d'une
 * migration d'activation équivalente :
 * code entièrement NOUVEAU, absent de
 * `$types` avant leur ajout, la ligne n'existait donc pas encore sur la base
 * déjà en service — `updateOrCreate()` la crée directement avec le bon
 * `actif` (voir `run()` ci-dessous, `$actifExistant` vaut `null`). Même
 * principe pour SORTIE_ETUDE (voir plus bas). Une fois
 * une ligne créée, `actif` n'est PLUS JAMAIS réécrit par ce seeder — sinon
 * rejouer ce seeder lors d'un futur déploiement annulerait en silence une
 * réactivation faite entre-temps par le client depuis Administration >
 * Référentiels > Types de documents. Tous les autres types restent
 * entièrement définis dans `$types` ci-dessous (rien n'est supprimé de la
 * liste recensée par le client), juste invisibles pour l'instant dans les
 * menus et le formulaire de création tant qu'ils ne sont pas réactivés.
 *
 * `PV_REUNION` et `CONTRAT`, à l'inverse, existaient DÉJÀ avant d'obtenir
 * leur écran dédié (tous deux visés par la désactivation du
 * 2026_10_06_000001) : chacun a donc reçu sa PROPRE migration de
 * réactivation (2026_10_07_000003_activer_pv_reunion.php,
 * 2026_10_23_000004_activer_contrat.php) en plus de son ajout ici à
 * CODES_ACTIFS_PAR_DEFAUT (utile seulement pour une installation neuve).
 *
 * AUDIT "Tous les documents" (demande explicite du client, "verifiont le
 * MENU tous les document pour les types qui n'on pas d'ecran sur le menue
 * creons en comme comme pour les autres puis nous allons le supprimer") :
 * comparaison de la liste `$types` ci-dessous avec App\Support\
 * TypesEcranDedie::CODES pour recenser tout type actif sans écran dédié, en
 * dehors d'`AUTRE` (filet de sécurité à garder). Décisions du client,
 * type par type :
 * - `ORGANIGRAMME`, `CAHIER_CHARGE_MINISTERE`, `UNUPEL`, `LISTE_PERSONNEL` :
 *   rejoignent "Dossier INGRIDD" (App\Http\Controllers\
 *   DossierIngriddController) comme simples NOUVELLES PIÈCES ajoutées par le
 *   client lui-même depuis l'administration (référentiel 100% administrable,
 *   voir le docblock du contrôleur) — aucun code à écrire.
 * - `DOSSIER_EXTENSION_FILIERE` : rejoint "Fiche de renseignement"
 *   (App\Http\Controllers\TypeFicheRenseignementController) comme NOUVEAU
 *   TYPE DE FICHE ajouté par le client lui-même (référentiel également
 *   100% administrable) — aucun code à écrire. `NOTICE_RENSEIGNEMENT` et
 *   `SPOT_TELE_RADIO` y étaient déjà, confirmé par le client.
 * - `CANEVAS_RAPPORT_RENTREE`, `LISTE_DIPLOME`, `BORDEREAU`, `COURRIER`
 *   (générique, "Correspondance et lettre de partenariat") : confirmés par
 *   le client comme déjà pleinement couverts par un écran existant
 *   (respectivement RAPPORT_RENTREE/RAPPORT_FIN_ANNEE, PV_SOUTENANCE, le
 *   module Dépenses, et CONTRAT/COURRIER_ARRIVEE/COURRIER_DEPART) — rien à
 *   faire, ces quatre codes restent simplement inactifs et inutilisés.
 * - `BILAN_COURS_LIGNE`, `CANDIDAT_BTS` : confirmés par le client comme
 *   VRAIMENT NOUVEAUX — ont donc reçu leur propre écran dédié, EXACT MIROIR
 *   de `SORTIE_ETUDE` (voir plus bas et App\Http\Controllers\
 *   BilanCoursSoirController/CandidatBtsController).
 *
 * `BILAN_COURS_LIGNE` a ensuite été renommé `BILAN_COURS_SOIR` (demande
 * explicite du client, "remplacer en ligne par du soir") lors de sa
 * restructuration complète — voir le docblock de la migration
 * 2026_11_07_000003_renommer_type_bilan_cours_en_ligne_en_soir.php : le code
 * et le libellé ci-dessous reflètent directement ce renommage pour toute
 * réinstallation future (`php artisan migrate:fresh --seed`), la migration
 * 2026_11_07_000003 ne faisant que rattraper les installations déjà seedées
 * avant le renommage.
 *
 * `ATTESTATION` (seul cas laissé de côté lors du premier passage de
 * l'audit ci-dessus) avait été confirmée à son tour par le client comme déjà
 * prise en compte par le registre PV de soutenance (`retrait_attestation_succes`
 * sur App\Models\PvSoutenance) — rien à construire, ce code laissé
 * simplement inactif par la migration 2026_11_09_000001_cloturer_audit_tous_les_documents.php
 * ci-dessous. Compréhension depuis AFFINÉE par le client ("peut tu creer un
 * ecran dedier uniquement pour les attestations a part, a l'exception de
 * l'attestation de succes qui sera inclut dans les PV de soutenance") : seul
 * le sous-type "Succès" est réellement couvert par le PV de soutenance, les
 * sept autres sous-types ont bien besoin de leur propre écran — voir
 * App\Models\Attestation et le docblock de
 * 2026_11_10_000001_create_attestations_table.php, et sa réactivation par
 * 2026_11_10_000004_activer_attestation.php (même principe que
 * BILAN_COURS_SOIR/CANDIDAT_BTS, voir plus bas).
 *
 * Avec la clôture de 2026_11_09_000001 (avant ce changement sur ATTESTATION),
 * tout type actif sans écran dédié se résumait à `AUTRE` (filet de sécurité
 * générique) et aux sept types confirmés par le client comme fourre-tout
 * générique assumé : `CONGE`, `DIPLOME`, `FACTURE`, `LISTE_ETUDIANTS`,
 * `ORDRE_MISSION`, `RAPPORT` — voir cette migration pour le détail
 * (`COURRIER` y est le seul code réellement réactivé à ce moment-là, voir
 * CODES_ACTIFS_PAR_DEFAUT ci-dessous, corrigé dans le même commit pour
 * qu'une installation neuve ne le réactive plus par erreur).
 *
 * ADDENDUM (juste après la clôture ci-dessus) : plutôt que de garder "Tous
 * les documents" pour les huit types restants (`AUTRE` + les sept
 * fourre-tout ci-dessus), le client a finalement demandé de retirer ce MENU
 * de l'interface EN ENTIER (lien de sidebar, sous-menu "Types de
 * documents", barre de recherche globale — voir resources/views/layouts/
 * gestion.blade.php). App\Http\Controllers\DocumentController et ses
 * routes (routes/web.php, préfixe `documents.`) restent eux actifs — voir
 * leur docblock respectif pour le détail : resources/views/gestion/
 * documents/index.blade.php et form.blade.php (l'écran générique
 * lui-même, toujours atteignable par URL directe) les utilisent ELLES-MÊMES
 * pour leurs propres boutons/formulaires, et verrouiller/deverrouiller
 * restent utilisées par tous les écrans dédiés pour le verrouillage de
 * document. Concrètement, ces huit types restent dans le référentiel avec
 * `actif = true` (voir CODES_ACTIFS_PAR_DEFAUT) et leur écran générique
 * existe toujours sur le plan technique, mais n'étant plus lié depuis
 * aucun menu, ils ne sont en pratique plus atteignables depuis la
 * navigation normale tant qu'un écran ne les reprend pas — décision assumée
 * par le client.
 *
 * ADDENDUM 2 : l'ancien raccourci "Secrétariat" (App\Http\Controllers\
 * SecretariatController, types "épinglés" via `epingle_secretariat`
 * ci-dessous) mentionné dans une version antérieure de ce commentaire a
 * depuis été retiré EN ENTIER — demande explicite du client : "Secrétariat"
 * sera un rôle doté de ses propres permissions (voir
 * App\Support\ResourceAccess), et non plus cet écran raccourci générique.
 * Les colonnes `epingle_secretariat` ci-dessous (et la constante
 * CONFIGURATION qui les alimente) restent en base par simplicité, mais ne
 * pilotent plus aucun écran ni menu — elles n'ont plus d'effet visible.
 *
 * ADDENDUM 3 : `LISTE_ETUDIANTS`, l'un des sept types "fourre-tout générique
 * assumé" cités plus haut, a depuis reçu à son tour un véritable écran dédié
 * (App\Models\ListeEtudiant, demande explicite du client, "COMME POUR LES
 * FICHES DE RENSEIGNEMENTS... FAIT DE MEME POUR LA GESTION DE LA LISTE DES
 * ETUDIANTS DANS UN ECRAN A PART") — EXACT MIROIR du chemin déjà suivi par
 * ATTESTATION ci-dessus, voir le docblock de
 * 2026_11_10_000005_create_listes_etudiants_table.php et sa réactivation par
 * 2026_11_10_000007_activer_liste_etudiants.php. Il ne reste donc plus que
 * six types dans ce fourre-tout générique assumé : `CONGE`, `DIPLOME`,
 * `FACTURE`, `ORDRE_MISSION`, `RAPPORT`, plus `AUTRE` (filet de sécurité
 * générique).
 *
 * ADDENDUM 4 : `CONGE`, l'un des six types restants du même fourre-tout
 * générique assumé, a lui aussi depuis reçu un véritable écran dédié
 * (App\Models\Conge/TypeConge, demande explicite du client, "FAIT un autre
 * ecrran pour les AUTORISATION DE congés et reprise comme pour la gestion
 * des depenses") — EXACT MIROIR structurel de DEPENSE (référentiel de
 * catégories × année académique) plutôt que du chemin ATTESTATION/
 * LISTE_ETUDIANTS ci-dessus, voir le docblock de la migration
 * 2026_11_10_000009_create_conges_table.php et sa réactivation par
 * 2026_11_10_000010_activer_conge.php. Il ne reste donc plus que cinq types
 * dans ce fourre-tout générique assumé : `DIPLOME`, `FACTURE`,
 * `ORDRE_MISSION`, `RAPPORT`, plus `AUTRE` (filet de sécurité générique).
 */
class TypeDocumentSeeder extends Seeder
{
    /**
     * Drapeaux de configuration (voir le docblock de la classe) par code de
     * type — absent de cette liste = tout à `false` (comportement
     * générique), même principe "présent seulement si différent du défaut"
     * que le reste de ce seeder.
     */
    protected const CONFIGURATION = [
        // `epingle_secretariat` retiré ici (voir plus bas pour l'historique
        // complet, et "ATTESTATION a depuis reçu..." plus bas pour la suite) :
        // ATTESTATION a désormais son propre écran dédié (App\Models\Attestation),
        // inutile de lui redonner une entrée dans le menu "Secrétariat" qui
        // ferait double emploi avec son lien direct dans la sidebar — même
        // raisonnement que PV_SOUTENANCE/RELEVE_NOTES ci-dessous.
        // `champs_diplome_actifs` reste en revanche inchangé, utilisé
        // indépendamment par App\Support\TypesDiplome.
        'ATTESTATION' => ['champs_diplome_actifs' => true],
        'DIPLOME' => ['champs_diplome_actifs' => true],
        // Pas (ou plus) d'epingle_secretariat pour ces trois-là : ils ont
        // désormais leur propre écran dédié (voir le docblock de la
        // classe) — le raccourci Secrétariat générique ferait double
        // emploi avec leur lien direct dans la sidebar.
        'PV_SOUTENANCE' => ['champs_soutenance_actifs' => true],
        'RELEVE_NOTES' => ['champ_semestre_actif' => true],
        // "Gestion des courriers" / "gestion des sorties d'étude" / "gestion
        // des notes d'information" — demande explicite du client. À
        // l'origine, même mécanisme qu'ATTESTATION ci-dessus (voir "ATTESTATION
        // a depuis reçu..." plus bas) : une simple liste administrative,
        // gérée par le Secrétariat, SANS écran dédié propre
        // (contrairement à PV_SOUTENANCE/RELEVE_NOTES ci-dessus) — voir
        // App\Http\Controllers\SecretariatController, qui fonctionne pour
        // tout type épinglé sans code supplémentaire. COURRIER et
        // NOTE_INFORMATION existaient déjà dans $types (désactivés et non
        // épinglés jusqu'ici, voir 2026_10_06_000001_desactiver_types_document_non_prioritaires.php) :
        // leur réactivation sur une base déjà en service passe par la
        // migration 2026_10_31_000013_activer_courrier_note_information.php
        // (même principe que 2026_10_31_000003_activer_cahier_pedagogique.php).
        // SORTIE_ETUDE est un code ENTIÈREMENT NOUVEAU (voir $types
        // ci-dessous) : inutile d'écrire une migration pour lui, voir le
        // docblock de la classe.
        //
        // COURRIER et NOTE_INFORMATION ont depuis chacun reçu un véritable
        // écran dédié (App\Models\CourrierArrivee/CourrierDepart/
        // NoteInformation) — EXACT MIROIR du chemin déjà suivi par
        // PV_SOUTENANCE/RELEVE_NOTES/PV_DELIBERATION ci-dessus — et ont donc
        // été retirés du Secrétariat par
        // 2026_11_03_000001_retirer_courrier_note_information_du_secretariat.php,
        // `epingle_secretariat` passé à `false` en base pour les deux.
        // BUG CORRIGÉ ICI : cette constante gardait encore `true` pour les
        // deux, alors que `run()` ci-dessous RÉÉCRIT `epingle_secretariat` à
        // CHAQUE exécution du seeder (contrairement à `actif`, volontairement
        // préservé, voir le docblock de la classe) — rejouer ce seeder (ex.
        // pour créer COURRIER_ARRIVEE/COURRIER_DEPART, voir plus bas) aurait
        // donc silencieusement ANNULÉ cette migration et fait réapparaître
        // les deux dans le menu Secrétariat. Les deux clés sont retirées
        // ci-dessous (false par défaut, voir $drapeauxParDefaut).
        //
        // SORTIE_ETUDE a depuis reçu, à son tour, un véritable écran dédié
        // (App\Models\SortieEtude, demande explicite du client, "ajoute un
        // menu pour les sorties d'étude") — EXACT MIROIR du chemin ci-dessus,
        // retiré du Secrétariat par
        // 2026_11_05_000002_retirer_sortie_etude_du_secretariat.php. Sa clé
        // est donc retirée ci-dessous elle aussi (false par défaut), pour la
        // même raison que COURRIER/NOTE_INFORMATION : éviter qu'un futur
        // rejeu de ce seeder n'annule silencieusement cette migration.
        //
        // ATTESTATION a depuis reçu, à son tour, un véritable écran dédié
        // (App\Models\Attestation, demande explicite du client, "peut tu
        // creer un ecran dedier uniquement pour les attestations a part") —
        // EXACT MIROIR du chemin ci-dessus, retiré du Secrétariat par
        // 2026_11_10_000003_retirer_attestation_du_secretariat.php. Sa clé
        // `epingle_secretariat` était déjà absente de sa propre entrée
        // CONFIGURATION ci-dessus (voir "epingle_secretariat retiré ici..."),
        // donc rien à retirer ici pour elle — précision gardée pour la
        // cohérence avec COURRIER/NOTE_INFORMATION/SORTIE_ETUDE ci-dessus.
        //
        // BUG CORRIGÉ ICI (même famille que COURRIER/NOTE_INFORMATION
        // ci-dessus, juste repéré plus tard) : ATTESTATION a fini, lui
        // aussi, par être confirmé "déjà couvert ailleurs" par le client
        // (voir le docblock de la classe et
        // 2026_11_09_000001_cloturer_audit_tous_les_documents.php, qui l'a
        // désactivé) — mais sa clé `epingle_secretariat` était restée à
        // `true` ici, contrairement aux trois autres. Un administrateur
        // consultant Administration > Référentiels > Types de documents
        // voyait donc la colonne "Secrétariat" à `false` pour ATTESTATION
        // (la migration ne touche qu'`actif`, pas `epingle_secretariat`),
        // alors que rejouer ce seeder (`php artisan db:seed --class=
        // TypeDocumentSeeder`, ou une réinstallation `migrate:fresh --seed`)
        // l'aurait silencieusement remise à `true` — incohérence entre le
        // code et l'état réel voulu, corrigée en retirant la clé ci-dessus.
    ];

    /**
     * `actif` initial d'un type qui n'existe pas encore en base (voir le
     * docblock de la classe) — ignoré pour un type déjà existant, qui garde
     * toujours sa valeur actuelle. Liste volontairement courte pour
     * l'instant : à compléter au fur et à mesure que chaque nouveau volet
     * est prêt, sans jamais avoir besoin de revenir modifier autre chose
     * dans ce fichier.
     */
    protected const CODES_ACTIFS_PAR_DEFAUT = [
        'PV_SOUTENANCE', 'PV_DELIBERATION', 'RELEVE_NOTES', 'PV_REUNION', 'DOSSIER_ETUDIANT',
        'ETAT_FINANCIER', 'RECETTE', 'DEPENSE', 'LISTE_ETUDIANTS_FINANCES', 'CONTRAT', 'AUTRE',
        'DOSSIER_PERSONNEL', 'DOSSIER_ENSEIGNANT',
        // "Document INGRIDD" (demande explicite du client, "un menu pour
        // Document INGRIDD") — voir App\Support\TypesEcranDedie.
        // SYLLABUS_FILIERES existait déjà dans $types ci-dessous ; sur une
        // base déjà en service, sa réactivation passe par la migration
        // 2026_10_29_000003_activer_syllabus_filieres.php (voir le docblock
        // de la classe : ce tableau ne s'applique qu'à une ligne qui
        // n'existe pas encore).
        'STATISTIQUE_INGRIDD', 'RAPPORT_RENTREE', 'RAPPORT_FIN_ANNEE', 'CANEVAS_MEMOIRE',
        'CURRICULUM', 'SYLLABUS_FILIERES', 'CONSEIL_SCIENTIFIQUE', 'CONSEIL_ETABLISSEMENT',
        // Fiches de renseignement / Dossier INGRIDD / Cahier pédagogique
        // (demande explicite du client, voir App\Support\TypesEcranDedie) —
        // FICHE_RENSEIGNEMENT et DOSSIER_INGRIDD sont des codes ENTIÈREMENT
        // NOUVEAUX (absents de $types avant leur ajout ci-dessous), inutile
        // d'écrire une migration d'activation pour eux (voir le docblock de
        // la classe). CAHIER_PEDAGOGIQUE existait déjà dans $types ; sur une
        // base déjà en service, sa réactivation passe par la migration
        // 2026_10_31_000003_activer_cahier_pedagogique.php.
        'FICHE_RENSEIGNEMENT', 'DOSSIER_INGRIDD', 'CAHIER_PEDAGOGIQUE',
        // "Sessions de soutenance" (demande explicite du client, "un menu
        // pour la gestion des PV soutenance generale") — voir
        // App\Support\TypesEcranDedie. Codes ENTIÈREMENT NOUVEAUX (absents
        // de $types avant leur ajout ci-dessous), inutile d'écrire une
        // migration d'activation pour eux (voir le docblock de la classe).
        'PROGRAMME_SOUTENANCE', 'LISTE_ATTESTATIONS_SOUTENANCE',
        // "Autres documents" (demande explicite du client, "gestion des
        // autres documents... extensible") — voir App\Support\TypesEcranDedie
        // et App\Http\Controllers\AutreDocumentController. Code ENTIÈREMENT
        // NOUVEAU (absent de $types avant son ajout ci-dessous), inutile
        // d'écrire une migration d'activation (voir le docblock de la
        // classe). À ne pas confondre avec 'AUTRE' ci-dessus, le type
        // générique préexistant de l'écran principal "Documents".
        'AUTRE_DOCUMENT',
        // "Gestion des sorties d'étude" / "gestion des notes d'information"
        // — demande explicite du client (voir self::CONFIGURATION ci-dessus
        // pour le détail). NOTE_INFORMATION existait déjà dans $types ; sur
        // une base déjà en service, sa réactivation passe par la migration
        // 2026_10_31_000013_activer_courrier_note_information.php.
        // SORTIE_ETUDE est un code ENTIÈREMENT NOUVEAU (absent de $types
        // avant son ajout ci-dessous), inutile d'écrire une migration
        // d'activation pour lui (voir le docblock de la classe).
        // COURRIER avait été ajouté ici en même temps que NOTE_INFORMATION
        // (étape intermédiaire), mais retiré depuis la clôture de l'audit
        // "Tous les documents" (voir le docblock de la classe et la
        // migration 2026_11_09_000001_cloturer_audit_tous_les_documents.php)
        // : Courrier Arrivée/Départ le remplace désormais entièrement, et ce
        // tableau ne doit plus réactiver ce code sur une installation
        // neuve.
        'NOTE_INFORMATION', 'SORTIE_ETUDE',
        // Cinq nouveaux menus "annuels" façon États financiers (demande
        // explicite du client, voir le docblock de
        // App\Http\Controllers\ClassementMesriController et consorts) — codes
        // ENTIÈREMENT NOUVEAUX (absents de $types avant leur ajout
        // ci-dessous), inutile d'écrire une migration d'activation pour eux
        // (voir le docblock de la classe).
        'CLASSEMENT_MESRI', 'CERTIFICAT_SALUBRITE', 'VISA_PUBLICITE', 'ASSURANCE', 'OST',
        // Fichier joint optionnel sur "Courrier — Arrivée"/"Courrier —
        // Départ" — demande explicite du client, voir self::CONFIGURATION
        // ci-dessus pour le détail. Codes ENTIÈREMENT NOUVEAUX.
        'COURRIER_ARRIVEE', 'COURRIER_DEPART',
        // Bilan des cours en ligne / Candidats BTS — trouvés sans écran
        // dédié lors de l'audit du menu "Tous les documents" (demande
        // explicite du client, "verifiont le MENU tous les document pour
        // les types qui n'on pas d'ecran sur le menue creons en comme comme
        // pour les autres"), confirmés par le client comme vraiment
        // nouveaux — voir App\Support\TypesEcranDedie. Ces deux codes
        // EXISTAIENT DÉJÀ dans $types ci-dessous (désactivés par
        // 2026_10_06_000001_desactiver_types_document_non_prioritaires) :
        // leur réactivation sur une base déjà en service passe par la
        // migration 2026_11_06_000003_activer_bilan_cours_ligne_et_candidat_bts.php
        // (même principe que SYLLABUS_FILIERES/CAHIER_PEDAGOGIQUE). Code
        // BILAN_COURS_LIGNE renommé BILAN_COURS_SOIR depuis (voir le
        // docblock de classe ci-dessus).
        'BILAN_COURS_SOIR', 'CANDIDAT_BTS',
        // Attestations (demande explicite du client, "peut tu creer un
        // ecran dedier uniquement pour les attestations a part") — voir
        // App\Support\TypesEcranDedie. ATTESTATION EXISTAIT DÉJÀ dans $types
        // ci-dessous (désactivé par
        // 2026_11_09_000001_cloturer_audit_tous_les_documents.php, sur la
        // base d'une compréhension depuis affinée par le client — seul le
        // sous-type "Succès" est pris en charge par le PV de soutenance, les
        // sept autres ont bien besoin de leur propre écran) : sa
        // réactivation sur une base déjà en service passe par la migration
        // 2026_11_10_000004_activer_attestation.php (même principe que
        // BILAN_COURS_SOIR/CANDIDAT_BTS ci-dessus).
        'ATTESTATION',
        // Liste des étudiants (demande explicite du client, "COMME POUR LES
        // FICHES DE RENSEIGNEMENTS... FAIT DE MEME POUR LA GESTION DE LA
        // LISTE DES ETUDIANTS DANS UN ECRAN A PART") — voir
        // App\Support\TypesEcranDedie. LISTE_ETUDIANTS EXISTAIT DÉJÀ dans
        // $typesRetires plus bas (jamais activé par défaut depuis sa
        // création) : sa réactivation sur une base déjà en service passe
        // par la migration 2026_11_10_000007_activer_liste_etudiants.php
        // (même principe qu'ATTESTATION/BILAN_COURS_SOIR/CANDIDAT_BTS
        // ci-dessus).
        'LISTE_ETUDIANTS',
        // Gestion des congés (demande explicite du client, "FAIT un autre
        // ecrran pour les AUTORISATION DE congés et reprise comme pour la
        // gestion des depenses") — voir App\Support\TypesEcranDedie. CONGE
        // EXISTAIT DÉJÀ dans $types ci-dessous (l'un des types "fourre-tout
        // générique assumé", voir ADDENDUM 4 du docblock de classe), jamais
        // activé par défaut depuis sa création : sa réactivation sur une
        // base déjà en service passe par la migration
        // 2026_11_10_000010_activer_conge.php (même principe que
        // LISTE_ETUDIANTS ci-dessus).
        'CONGE',
        // Comptabilité (07/12/2026) — codes ENTIÈREMENT NOUVEAUX, créés
        // aussi par la migration 2026_12_07_000001 pour la base en service.
        'RELEVE_BANCAIRE', 'IMPOT_ATTESTATION', 'IMPOT_CORRESPONDANCE',
    ];

    public function run(): void
    {
        $types = [
            ['code' => 'ATTESTATION', 'libelle' => 'Attestation', 'ordre' => 1],
            ['code' => 'CONGE', 'libelle' => 'Autorisation de congé', 'ordre' => 2],
            ['code' => 'BILAN_COURS_SOIR', 'libelle' => 'Bilan des cours du soir', 'ordre' => 3],
            ['code' => 'BORDEREAU', 'libelle' => 'Bordereau', 'ordre' => 4],
            ['code' => 'CANDIDAT_BTS', 'libelle' => 'Candidat BTS', 'ordre' => 5],
            ['code' => 'CAHIER_PEDAGOGIQUE', 'libelle' => 'Cahier pédagogique', 'ordre' => 6],
            ['code' => 'CAHIER_CHARGE_MINISTERE', 'libelle' => 'Cahier des charges (Ministère)', 'ordre' => 7],
            ['code' => 'DOSSIER_EXTENSION_FILIERE', 'libelle' => 'Dossier extension de filière', 'ordre' => 8],
            ['code' => 'CONSEIL_ETABLISSEMENT', 'libelle' => 'Conseil d\'établissement', 'ordre' => 9],
            ['code' => 'CONSEIL_SCIENTIFIQUE', 'libelle' => 'Conseil scientifique', 'ordre' => 10],
            ['code' => 'CONTRAT', 'libelle' => 'Contrats', 'ordre' => 11],
            ['code' => 'COURRIER', 'libelle' => 'Correspondance et lettre de partenariat', 'ordre' => 12],
            ['code' => 'PV_DELIBERATION', 'libelle' => 'Délibération', 'ordre' => 13],
            ['code' => 'NOTICE_RENSEIGNEMENT', 'libelle' => 'Notice de renseignement', 'ordre' => 14],
            ['code' => 'ORDRE_MISSION', 'libelle' => 'Ordre de mission', 'ordre' => 15],
            ['code' => 'RELEVE_NOTES', 'libelle' => 'Relevés de notes', 'ordre' => 16],
            ['code' => 'PV_REUNION', 'libelle' => 'PV de réunion', 'ordre' => 17],
            ['code' => 'SYLLABUS_FILIERES', 'libelle' => 'Syllabus des filières', 'ordre' => 18],
            ['code' => 'UNUPEL', 'libelle' => 'UNUPEL', 'ordre' => 19],
            ['code' => 'CANEVAS_RAPPORT_RENTREE', 'libelle' => 'Canevas de rapport de rentrée', 'ordre' => 20],
            ['code' => 'LISTE_PERSONNEL', 'libelle' => 'Liste du personnel', 'ordre' => 21],
            ['code' => 'LISTE_DIPLOME', 'libelle' => 'Listes des diplômés', 'ordre' => 22],
            ['code' => 'NOTE_INFORMATION', 'libelle' => 'Note d\'information', 'ordre' => 23],
            ['code' => 'ORGANIGRAMME', 'libelle' => 'Organigramme INGRIDD', 'ordre' => 24],
            ['code' => 'SPOT_TELE_RADIO', 'libelle' => 'Spot télé et radio', 'ordre' => 25],
            ['code' => 'PV_SOUTENANCE', 'libelle' => 'PV de soutenance', 'ordre' => 26],
            ['code' => 'DOSSIER_ETUDIANT', 'libelle' => 'Dossier étudiant', 'ordre' => 27],
            ['code' => 'ETAT_FINANCIER', 'libelle' => 'État financier', 'ordre' => 28],
            ['code' => 'RECETTE', 'libelle' => 'Recette', 'ordre' => 29],
            ['code' => 'DEPENSE', 'libelle' => 'Dépense', 'ordre' => 30],
            ['code' => 'LISTE_ETUDIANTS_FINANCES', 'libelle' => 'Liste des étudiants (finances)', 'ordre' => 31],
            // Ressources humaines — demande explicite du client, voir le
            // docblock de App\Http\Controllers\PersonnelController/EnseignantController.
            ['code' => 'DOSSIER_PERSONNEL', 'libelle' => 'Dossier personnel', 'ordre' => 32],
            ['code' => 'DOSSIER_ENSEIGNANT', 'libelle' => 'Dossier enseignant', 'ordre' => 33],
            // "Document INGRIDD" — demande explicite du client, "un menu
            // pour Document INGRIDD" (voir App\Support\TypesEcranDedie pour
            // la liste complète des cinq volets). SYLLABUS_FILIERES existe
            // déjà plus haut (ordre 18, voir sa réactivation dans
            // 2026_10_29_000003_activer_syllabus_filieres.php).
            ['code' => 'STATISTIQUE_INGRIDD', 'libelle' => 'Statistiques INGRIDD', 'ordre' => 34],
            ['code' => 'RAPPORT_RENTREE', 'libelle' => 'Rapport de rentrée', 'ordre' => 35],
            ['code' => 'RAPPORT_FIN_ANNEE', 'libelle' => "Rapport de fin d'année", 'ordre' => 36],
            ['code' => 'CANEVAS_MEMOIRE', 'libelle' => 'Canevas de mémoire', 'ordre' => 37],
            ['code' => 'CURRICULUM', 'libelle' => 'Curriculum', 'ordre' => 38],
            // Fiches de renseignement / Dossier INGRIDD / Cahier pédagogique
            // — demande explicite du client (voir App\Support\TypesEcranDedie
            // pour le détail). CAHIER_PEDAGOGIQUE existe déjà plus haut
            // (ordre 6, voir sa réactivation dans
            // 2026_10_31_000003_activer_cahier_pedagogique.php).
            ['code' => 'FICHE_RENSEIGNEMENT', 'libelle' => 'Fiche de renseignement', 'ordre' => 39],
            ['code' => 'DOSSIER_INGRIDD', 'libelle' => 'Dossier INGRIDD', 'ordre' => 40],
            // "Sessions de soutenance" — demande explicite du client (voir
            // App\Support\TypesEcranDedie pour le détail).
            ['code' => 'PROGRAMME_SOUTENANCE', 'libelle' => 'Programme de soutenance', 'ordre' => 41],
            ['code' => 'LISTE_ATTESTATIONS_SOUTENANCE', 'libelle' => 'Liste des attestations (soutenance)', 'ordre' => 42],
            // "Autres documents" — demande explicite du client (voir
            // App\Support\TypesEcranDedie pour le détail). À ne pas
            // confondre avec 'AUTRE' ci-dessous, le type générique
            // préexistant de l'écran principal "Documents".
            ['code' => 'AUTRE_DOCUMENT', 'libelle' => 'Autre document', 'ordre' => 43],
            // "Gestion des sorties d'étude" — demande explicite du client,
            // voir self::CONFIGURATION ci-dessus. Code ENTIÈREMENT NOUVEAU.
            ['code' => 'SORTIE_ETUDE', 'libelle' => "Sortie d'étude", 'ordre' => 44],
            // Cinq nouveaux menus "annuels" façon États financiers — demande
            // explicite du client, voir self::CODES_ACTIFS_PAR_DEFAUT
            // ci-dessus. Codes ENTIÈREMENT NOUVEAUX.
            ['code' => 'CLASSEMENT_MESRI', 'libelle' => 'Classement du MESRI', 'ordre' => 45],
            ['code' => 'CERTIFICAT_SALUBRITE', 'libelle' => 'Certificat de salubrité', 'ordre' => 46],
            ['code' => 'VISA_PUBLICITE', 'libelle' => 'Visa de publicité', 'ordre' => 47],
            ['code' => 'ASSURANCE', 'libelle' => 'Assurance', 'ordre' => 48],
            ['code' => 'OST', 'libelle' => 'OST (visite médicale et visite des locaux)', 'ordre' => 49],
            // Fichier joint optionnel sur "Courrier — Arrivée"/"Courrier —
            // Départ" (demande explicite du client, revirement sur le choix
            // initial "sans document" — voir le docblock de
            // database/migrations/2026_11_04_000001_add_document_id_to_courriers_arrivee_table.php).
            // Codes ENTIÈREMENT NOUVEAUX, dédiés à ce fichier joint (le code
            // `COURRIER` préexistant est désormais réutilisé pour tout autre
            // chose, "Correspondance et lettre de partenariat", voir plus
            // haut — impossible de le réutiliser ici sans ambiguïté). "Notes
            // d'information" réutilise en revanche directement le code
            // `NOTE_INFORMATION` déjà présent plus haut (ordre 23) : son
            // libellé ("Note d'information") correspond déjà exactement à ce
            // nouveau fichier joint — pas besoin d'un code séparé, voir
            // App\Http\Controllers\NoteInformationController::typeDocument().
            ['code' => 'COURRIER_ARRIVEE', 'libelle' => 'Courrier — Arrivée', 'ordre' => 50],
            ['code' => 'COURRIER_DEPART', 'libelle' => 'Courrier — Départ', 'ordre' => 51],
            ['code' => 'RELEVE_BANCAIRE', 'libelle' => 'Relevé bancaire', 'ordre' => 60],
            ['code' => 'IMPOT_ATTESTATION', 'libelle' => 'Impôts — Attestation', 'ordre' => 61],
            ['code' => 'IMPOT_CORRESPONDANCE', 'libelle' => 'Impôts — Correspondance', 'ordre' => 62],
            ['code' => 'AUTRE', 'libelle' => 'Autre', 'ordre' => 99],
        ];

        $drapeauxParDefaut = [
            'champs_diplome_actifs' => false,
            'champs_soutenance_actifs' => false,
            'champ_semestre_actif' => false,
            'epingle_secretariat' => false,
        ];

        foreach ($types as $type) {
            $drapeaux = $drapeauxParDefaut;
            $drapeaux = array_merge($drapeaux, self::CONFIGURATION[$type['code']] ?? []);

            // `actif` n'est repris de CODES_ACTIFS_PAR_DEFAUT que pour une
            // ligne qui n'existe pas encore (première installation) — une
            // fois créée, sa valeur appartient à l'administrateur (voir le
            // docblock de la classe), ce seeder ne la touche plus jamais.
            $actifExistant = TypeDocument::query()->where('code', $type['code'])->value('actif');
            $actif = $actifExistant ?? in_array($type['code'], self::CODES_ACTIFS_PAR_DEFAUT, true);

            TypeDocument::query()->updateOrCreate(['code' => $type['code']], $type + $drapeaux + ['actif' => $actif]);
        }

        // Types de l'ancienne liste sans équivalent évident dans la nouvelle
        // — désactivés, jamais supprimés (voir le docblock ci-dessus). On
        // utilise `updateOrCreate` (et non un simple `update()` sur les
        // lignes existantes) : sur une base déjà en service, la ligne
        // existe déjà et est juste désactivée ; sur une base neuve
        // (nouvelle installation, tests), ces lignes n'existent pas encore
        // et doivent bien être créées désactivées, sinon un document
        // existant qui y serait déjà classé n'aurait plus de type valide.
        $typesRetires = [
            ['code' => 'LISTE_ETUDIANTS', 'libelle' => 'Liste des étudiants', 'ordre' => 90],
            ['code' => 'DIPLOME', 'libelle' => 'Diplôme', 'ordre' => 91],
            ['code' => 'FACTURE', 'libelle' => 'Facture', 'ordre' => 92],
            ['code' => 'RAPPORT', 'libelle' => 'Rapport', 'ordre' => 93],
        ];

        foreach ($typesRetires as $type) {
            $drapeaux = array_merge($drapeauxParDefaut, self::CONFIGURATION[$type['code']] ?? []);

            TypeDocument::query()->updateOrCreate(
                ['code' => $type['code']],
                ['libelle' => $type['libelle'], 'ordre' => $type['ordre'], 'actif' => false] + $drapeaux
            );
        }
    }
}
