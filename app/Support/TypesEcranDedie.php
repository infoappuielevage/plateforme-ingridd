<?php

namespace App\Support;

use App\Models\TypeDocument;

/**
 * Types de document désormais gérés par un écran dédié plutôt que par le
 * formulaire général "Document" — PV de soutenance, PV de délibération,
 * Relevés de notes (voir PvSoutenanceController/SessionDeliberationController/
 * SessionReleveController). Chaque fichier reste un vrai App\Models\Document
 * "en coulisse" (même table, voir le docblock de chaque contrôleur dédié :
 * `type_document_id` y est toujours renseigné), mais la SAISIE ne doit plus
 * passer par ailleurs, sous peine de créer un document orphelin — sans
 * étudiant/session associé, invisible depuis l'écran dédié bien que toujours
 * présent dans "Tous les documents" (voir DocumentController::valider()).
 *
 * Liste FIXE de codes, contrairement à App\Support\TypesDiplome/
 * TypesPvSoutenance (qui lisent une colonne configurable de TypeDocument) :
 * "avoir un écran dédié" est un fait du CODE (ces cinq contrôleurs
 * existent réellement), pas un comportement qu'un administrateur peut
 * activer sur un type quelconque depuis l'administration — voir le docblock
 * de database/seeders/TypeDocumentSeeder.php pour le contexte complet du
 * nettoyage ("plus de doublons ailleurs que l'écran dédié").
 *
 * PV_REUNION a rejoint cette liste avec App\Http\Controllers\
 * ReunionController ("avançons sur le PV des réunions") — mêmes raisons que
 * les trois premiers.
 *
 * DOSSIER_ETUDIANT a rejoint cette liste à son tour avec App\Http\Controllers\
 * EtudiantController ("travaillons sur le dossier étudiant") — même raison :
 * les pièces d'un dossier étudiant se déposent uniquement depuis son écran
 * dédié, jamais depuis le formulaire général "Document".
 *
 * ETAT_FINANCIER (App\Http\Controllers\EtatFinancierController) et RECETTE
 * (partagé par App\Http\Controllers\RecetteScolariteController et
 * App\Http\Controllers\RecetteDossierController — demande explicite du
 * client, "intègre la gestion des États financières... PUIS intègre la
 * Gestion des Recette") ont rejoint la liste à leur tour, même raison. Un
 * seul code RECETTE pour les trois volets de Gestion des Recettes
 * (Scolarité/Retrait diplôme/Frais de soutenance) : ils partagent déjà la
 * même clé ResourceAccess ci-dessous, un code par volet n'apporterait rien.
 *
 * DEPENSE (App\Http\Controllers\DepenseController, un seul code partagé par
 * TOUTES les catégories — App\Models\TypeDepense — même raisonnement que
 * RECETTE ci-dessus) et LISTE_ETUDIANTS_FINANCES (App\Http\Controllers\
 * ListeFinanceEtudiantController) ont rejoint la liste à leur tour — demande
 * explicite du client, "intègre la GESTION des DEPENSES... intègre la
 * GESTION de la listes des etudiant".
 *
 * CONTRAT (App\Http\Controllers\ContratController, un seul code partagé par
 * TOUTES les catégories — App\Models\TypeContrat — même raisonnement que
 * DEPENSE/RECETTE ci-dessus) a rejoint la liste à son tour — demande
 * explicite du client, "intègre à présent la gestion des contrat".
 *
 * DOSSIER_PERSONNEL (App\Http\Controllers\PersonnelController) et
 * DOSSIER_ENSEIGNANT (App\Http\Controllers\EnseignantController) ont rejoint
 * la liste à leur tour avec le module "Ressources humaines" — même raison
 * que DOSSIER_ETUDIANT : les pièces d'un dossier personnel/enseignant se
 * déposent uniquement depuis leur écran dédié (ou, pour l'enseignant, depuis
 * son propre espace personnel — voir App\Http\Controllers\Portail\PortailController),
 * jamais depuis le formulaire général "Document". Particulièrement
 * important ici : ces documents (CNIB, acte de naissance, CV...) sont
 * personnels et ne doivent jamais apparaître dans "Tous les documents",
 * même pour un utilisateur ayant le droit générique "documents" -> "Voir".
 *
 * "Document INGRIDD" (demande explicite du client, "un menu pour Document
 * INGRIDD") a rejoint la liste à son tour avec ses cinq volets, chacun son
 * propre écran dédié et son propre droit App\Support\ResourceAccess — RAPPORT_RENTREE
 * et RAPPORT_FIN_ANNEE partagent 'rapports_ingridd' (même raisonnement que
 * RECETTE/DEPENSE/CONTRAT ci-dessus : un seul écran gère les deux).
 * SYLLABUS_FILIERES existait déjà dans le référentiel (voir
 * database/seeders/TypeDocumentSeeder.php) mais n'avait jusqu'ici aucun
 * écran dédié — voir 2026_10_29_000003_activer_syllabus_filieres.php pour sa
 * réactivation sur une base déjà en service.
 *
 * CONSEIL_SCIENTIFIQUE et CONSEIL_ETABLISSEMENT ont rejoint "Document
 * INGRIDD" à leur tour (demande explicite du client, "on a la gestion du
 * conseil scientifique et la gestion du conseil d'établissement") — MÊME
 * STRUCTURE que PV_REUNION (voir App\Http\Controllers\ConseilController,
 * MIROIR volontaire de ReunionController), mais CHACUN son propre droit
 * App\Support\ResourceAccess (décision déjà actée pour les cinq volets
 * ci-dessus : "un droit séparé par sous-section"), malgré un seul contrôleur
 * et une seule table `conseils` (discriminées par la colonne `type`) pour
 * les deux — voir App\Models\Conseil.
 *
 * FICHE_RENSEIGNEMENT, DOSSIER_INGRIDD et CAHIER_PEDAGOGIQUE ont rejoint
 * "Document INGRIDD" à leur tour (demande explicite du client, "la gestion
 * des fiche de renseignement... la gestion des dossier INGRIDD... Gestion
 * Cahier Pédagogique"). FICHE_RENSEIGNEMENT est un code ENTIÈREMENT NOUVEAU,
 * volontairement distinct de NOTICE_RENSEIGNEMENT (confirmé explicitement
 * par le client, "Non, c'est différent") — voir App\Http\Controllers\
 * FicheRenseignementController/App\Models\TypeFicheRenseignement.
 * DOSSIER_INGRIDD est également un code nouveau, partagé par toutes les
 * pièces du "Dossier INGRIDD" (même principe que RECETTE/DEPENSE/CONTRAT
 * ci-dessus : un seul écran, un seul code) — voir App\Http\Controllers\
 * DossierIngriddController. CAHIER_PEDAGOGIQUE existait déjà dans le
 * référentiel (voir database/seeders/TypeDocumentSeeder.php) mais n'avait
 * jusqu'ici aucun écran dédié — voir 2026_10_31_000003_activer_cahier_pedagogique.php
 * pour sa réactivation sur une base déjà en service, même principe que
 * SYLLABUS_FILIERES avant lui.
 *
 * COURRIER_ARRIVEE, COURRIER_DEPART et NOTE_INFORMATION ont rejoint la liste
 * à leur tour avec l'ajout du dépôt de fichier sur Courrier Arrivée/Départ
 * et Notes d'information (voir App\Http\Controllers\CourrierArriveeController/
 * CourrierDepartController/NoteInformationController, qui attachent un
 * App\Models\Document via un simple `document_id` sur leur propre table,
 * MÊME MIROIR que CLASSEMENT_MESRI et consorts). Précision explicite du
 * client une fois le fichier testé : la demande initiale "je ne veux pas
 * que ça soit relié au document" (voir les migrations) ne visait pas
 * l'impossibilité de joindre un fichier, mais le fait qu'il ne devait PAS
 * apparaître dans le menu "Tous les documents".
 *
 * CLASSEMENT_MESRI, CERTIFICAT_SALUBRITE, VISA_PUBLICITE, ASSURANCE, OST et
 * AUTRE_DOCUMENT ont rejoint la liste à leur tour (constaté par le client en
 * testant l'écran "Types de documents" : "il y'a des sous-menus qu'on a déjà
 * dans le menu... éviter qu'il n'y ait trop de redondance") — ces six-là
 * avaient chacun DÉJÀ leur propre écran dédié (voir App\Http\Controllers\
 * ClassementMesriController/CertificatSalubriteController/
 * VisaPubliciteController/AssuranceController/OstController/
 * AutreDocumentController, chacun avec son propre typeDocument()) mais
 * avaient été oubliés de cette liste lors de leur création, exactement
 * l'oubli que le docblock de App\Support\MenuDocuments décrit déjà plus haut
 * dans le projet pour PV_SOUTENANCE et consorts ("sans cette exclusion,
 * cliquer sur une entrée de ce menu... menait tout droit à une liste
 * TOUJOURS VIDE (lien mort)") : ils réapparaissaient donc en double dans le
 * seau "Autres types" du sous-menu "Types de documents" (voir
 * App\Support\MenuDocuments::elements()) en plus de leur propre lien de
 * premier niveau dans la sidebar, ET restaient visibles/modifiables depuis
 * "Tous les documents" malgré leur écran dédié — corrigé ici en les ajoutant
 * à CODES/RESSOURCE_PAR_CODE, exactement comme les autres volets ci-dessus.
 *
 * SORTIE_ETUDE a rejoint la liste à son tour avec l'ajout du nouveau menu
 * "Sortie d'étude" (demande explicite du client, "ajoute un menu pour les
 * sorties d'étude") — voir App\Http\Controllers\SortieEtudeController, EXACT
 * MIROIR structurel de CLASSEMENT_MESRI (choix explicite du client, "registre
 * annuel simple"). Remplace l'ancien fonctionnement "épinglé Secrétariat",
 * voir 2026_11_05_000002_retirer_sortie_etude_du_secretariat.php.
 *
 * BILAN_COURS_LIGNE et CANDIDAT_BTS ont rejoint la liste à leur tour —
 * trouvés sans écran dédié lors de l'audit du menu "Tous les documents"
 * demandé par le client ("verifiont le MENU tous les document pour les
 * types qui n'on pas d'ecran sur le menue creons en comme comme pour les
 * autres"). Contrairement à la plupart des autres types examinés lors de cet
 * audit (ORGANIGRAMME/CAHIER_CHARGE_MINISTERE/UNUPEL/LISTE_PERSONNEL rejoints
 * dans "Dossier INGRIDD", DOSSIER_EXTENSION_FILIERE/NOTICE_RENSEIGNEMENT/
 * SPOT_TELE_RADIO rejoints dans "Fiche de renseignement", et
 * CANEVAS_RAPPORT_RENTREE/LISTE_DIPLOME/BORDEREAU/COURRIER déjà couverts par
 * un écran existant — voir database/seeders/TypeDocumentSeeder.php pour le
 * détail), le client a confirmé que ces deux-là sont vraiment nouveaux : voir
 * App\Http\Controllers\BilanCoursSoirController/CandidatBtsController, EXACT
 * MIROIR structurel de SORTIE_ETUDE ci-dessus (même principe "registre annuel
 * simple").
 *
 * SORTIE_ETUDE, BILAN_COURS_LIGNE (renommé BILAN_COURS_SOIR) et CANDIDAT_BTS
 * ont ensuite été restructurés (demande explicite du client, voir le
 * docblock de SortieEtudeController/BilanCoursSoirController/
 * CandidatBtsController) : année civile remplacée par une relation vers
 * App\Models\AnneeAcademique, et pour les deux premiers un champ libellé
 * libre (qui lève la contrainte "un seul enregistrement par année"). Le code
 * BILAN_COURS_LIGNE devient BILAN_COURS_SOIR dans TypeDocument (voir
 * 2026_11_07_000003_renommer_type_bilan_cours_en_ligne_en_soir.php) ; les
 * anciens fichiers BilanCoursLigne/BilanCoursLigneController/
 * resources/views/gestion/bilan-cours-ligne/* restent sur le disque mais ne
 * sont plus référencés nulle part (contrainte technique : suppression de
 * fichier impossible depuis cette session).
 *
 * ATTESTATION a rejoint la liste à son tour avec le nouvel écran "Attestations"
 * (demande explicite du client, "peut tu creer un ecran dedier uniquement
 * pour les attestations a part, a l'exception de l'attestation de succes qui
 * sera inclut dans les PV de soutenance") — voir le docblock de la migration
 * 2026_11_10_000001_create_attestations_table.php et d'App\Http\Controllers\
 * AttestationController. DIFFÉRENCE avec le reste de cette liste : le
 * sous-type "Succès" n'est exclu QUE du formulaire du nouvel écran (voir
 * AttestationController::sousTypesSelectionnables()), jamais du référentiel
 * ni de la liste elle-même — il reste un sous-type valide d'ATTESTATION
 * (pris en charge par le PV de soutenance pour toute NOUVELLE attestation de
 * succès), le code ATTESTATION dans son ensemble rejoignant cette liste
 * comme n'importe quel autre type à écran dédié.
 *
 * LISTE_ETUDIANTS a rejoint la liste à son tour avec le nouvel écran "Liste
 * des étudiants" (demande explicite du client, "COMME POUR LES FICHES DE
 * RENSEIGNEMENTS... FAIT DE MEME POUR LA GESTION DE LA LISTE DES ETUDIANTS
 * DANS UN ECRAN A PART") — voir le docblock de la migration
 * 2026_11_10_000005_create_listes_etudiants_table.php et d'App\Http\Controllers\
 * ListeEtudiantController, MIROIR structurel de FICHE_RENSEIGNEMENT
 * ci-dessus (mêmes "cases" auto-synchronisées, jamais créées/supprimées à la
 * main), mais synchronisées sur Filière x Niveau x Année académique plutôt
 * que sur un référentiel "Types" dédié.
 *
 * CONGE a rejoint la liste à son tour avec le nouvel écran "Gestion des
 * congés" (demande explicite du client, "FAIT un autre ecrran pour les
 * AUTORISATION DE congés et reprise comme pour la gestion des depenses") —
 * voir le docblock de la migration 2026_11_10_000009_create_conges_table.php
 * et d'App\Http\Controllers\CongeController, MIROIR structurel de DEPENSE
 * ci-dessus (référentiel App\Models\TypeConge × année académique, un seul
 * code CONGE partagé par les deux cases fixes "autorisation" et "reprise").
 */
class TypesEcranDedie
{
    public const CODES = [
        'PV_SOUTENANCE', 'PV_DELIBERATION', 'RELEVE_NOTES', 'PV_REUNION', 'DOSSIER_ETUDIANT',
        'ETAT_FINANCIER', 'RECETTE', 'DEPENSE', 'LISTE_ETUDIANTS_FINANCES', 'CONTRAT',
        'DOSSIER_PERSONNEL', 'DOSSIER_ENSEIGNANT',
        'STATISTIQUE_INGRIDD', 'RAPPORT_RENTREE', 'RAPPORT_FIN_ANNEE', 'CANEVAS_MEMOIRE',
        'CURRICULUM', 'SYLLABUS_FILIERES', 'CONSEIL_SCIENTIFIQUE', 'CONSEIL_ETABLISSEMENT',
        'FICHE_RENSEIGNEMENT', 'DOSSIER_INGRIDD', 'CAHIER_PEDAGOGIQUE',
        // "Sessions de soutenance" (demande explicite du client) — voir
        // App\Http\Controllers\SessionSoutenanceController. PROGRAMME_SOUTENANCE
        // et LISTE_ATTESTATIONS_SOUTENANCE partagent 'sessions_soutenance'
        // (même raisonnement que RAPPORT_RENTREE/RAPPORT_FIN_ANNEE ci-dessus :
        // un seul écran gère les deux).
        'PROGRAMME_SOUTENANCE', 'LISTE_ATTESTATIONS_SOUTENANCE',
        // Courrier Arrivée/Départ et Notes d'information (voir le docblock de
        // classe ci-dessus) — demande explicite du client, pour ne PAS
        // apparaître dans "Tous les documents".
        'COURRIER_ARRIVEE', 'COURRIER_DEPART', 'NOTE_INFORMATION',
        // Oubli corrigé ici (voir le docblock de classe ci-dessus, "il y'a
        // des sous-menus qu'on a déjà dans le menu... éviter la redondance")
        // : ces six-là avaient déjà leur propre écran dédié mais n'avaient
        // jamais rejoint cette liste.
        'CLASSEMENT_MESRI', 'CERTIFICAT_SALUBRITE', 'VISA_PUBLICITE', 'ASSURANCE', 'OST',
        'AUTRE_DOCUMENT',
        // Sortie d'étude (voir le docblock de classe ci-dessus) — demande
        // explicite du client.
        'SORTIE_ETUDE',
        // Bilan des cours du soir (code renommé depuis BILAN_COURS_LIGNE) /
        // Candidats BTS (voir le docblock de classe ci-dessus) — audit du
        // menu "Tous les documents", confirmés vraiment nouveaux par le
        // client.
        'BILAN_COURS_SOIR', 'CANDIDAT_BTS',
        // Attestations (voir le docblock de classe ci-dessus) — demande
        // explicite du client, à l'exception du sous-type "Succès" (pris en
        // charge par le PV de soutenance).
        'ATTESTATION',
        // Liste des étudiants (voir le docblock de classe ci-dessus) —
        // demande explicite du client, MIROIR de FICHE_RENSEIGNEMENT.
        'LISTE_ETUDIANTS',
        // Congés (voir le docblock de classe ci-dessus) — demande explicite
        // du client, MIROIR de DEPENSE.
        'CONGE',
        // Comptabilité (07/12/2026) — voir ReleveBancaireController /
        // ImpotDocumentController.
        'RELEVE_BANCAIRE', 'IMPOT_ATTESTATION', 'IMPOT_CORRESPONDANCE',
    ];

    /**
     * Code de type de document => clé App\Support\ResourceAccess du module
     * propriétaire. Faille de sécurité corrigée ici (demande explicite du
     * client, "revoir la sécurité pour éviter l'accessibilité à des pages
     * confidentielles sans autorisation") : `documents.telecharger`/
     * `documents.voir` (voir routes/web.php) restent le mécanisme de
     * téléchargement PARTAGÉ par tous les écrans, dédiés ou non — un
     * utilisateur ayant uniquement le droit "documents" -> "Voir" (ex. le
     * rôle "Gestionnaire" du référentiel de départ, voir
     * database/seeders/RoleSeeder.php, qui n'a PAS le droit "etudiants") ne
     * doit pas pouvoir télécharger une pièce d'un dossier étudiant, un PV de
     * soutenance, etc. simplement parce qu'il a le droit générique
     * "documents" : il lui faut AUSSI le droit "Voir" du module propriétaire
     * — voir ressourcePourCode() ci-dessous, utilisée par ces deux routes.
     */
    public const RESSOURCE_PAR_CODE = [
        'PV_SOUTENANCE' => 'pv_soutenances',
        'PV_DELIBERATION' => 'sessions_deliberation',
        'RELEVE_NOTES' => 'sessions_releves',
        'PV_REUNION' => 'reunions',
        'DOSSIER_ETUDIANT' => 'etudiants',
        'ETAT_FINANCIER' => 'etats_financiers',
        'RECETTE' => 'recettes',
        'DEPENSE' => 'depenses',
        'LISTE_ETUDIANTS_FINANCES' => 'listes_finances_etudiants',
        'CONTRAT' => 'contrats',
        'DOSSIER_PERSONNEL' => 'personnel',
        'DOSSIER_ENSEIGNANT' => 'enseignants',
        'STATISTIQUE_INGRIDD' => 'statistiques_ingridd',
        'RAPPORT_RENTREE' => 'rapports_ingridd',
        'RAPPORT_FIN_ANNEE' => 'rapports_ingridd',
        'CANEVAS_MEMOIRE' => 'canevas_memoires',
        'CURRICULUM' => 'curricula',
        'SYLLABUS_FILIERES' => 'syllabus',
        'CONSEIL_SCIENTIFIQUE' => 'conseil_scientifique',
        'CONSEIL_ETABLISSEMENT' => 'conseil_etablissement',
        'FICHE_RENSEIGNEMENT' => 'fiches_renseignement',
        'DOSSIER_INGRIDD' => 'dossier_ingridd',
        'CAHIER_PEDAGOGIQUE' => 'cahiers_pedagogiques',
        'PROGRAMME_SOUTENANCE' => 'sessions_soutenance',
        'LISTE_ATTESTATIONS_SOUTENANCE' => 'sessions_soutenance',
        'COURRIER_ARRIVEE' => 'courriers_arrivee',
        'COURRIER_DEPART' => 'courriers_depart',
        'NOTE_INFORMATION' => 'notes_information',
        'CLASSEMENT_MESRI' => 'classement_mesri',
        'CERTIFICAT_SALUBRITE' => 'certificats_salubrite',
        'VISA_PUBLICITE' => 'visas_publicite',
        'ASSURANCE' => 'assurances',
        'OST' => 'ost',
        'AUTRE_DOCUMENT' => 'autres_documents',
        'SORTIE_ETUDE' => 'sorties_etude',
        'BILAN_COURS_SOIR' => 'bilans_cours_soir',
        'CANDIDAT_BTS' => 'candidats_bts',
        'ATTESTATION' => 'attestations',
        'LISTE_ETUDIANTS' => 'listes_etudiants',
        'CONGE' => 'conges',
        'RELEVE_BANCAIRE' => 'releves_bancaires',
        'IMPOT_ATTESTATION' => 'dossier_impots',
        'IMPOT_CORRESPONDANCE' => 'dossier_impots',
    ];

    /**
     * Les id des types concernés — peut être un tableau vide sur une base
     * qui n'a pas encore ces types (référentiel pas encore seedé), les
     * appelants doivent s'en accommoder plutôt que supposer un nombre
     * précis d'entrées (même principe défensif que TypesDiplome::ids()).
     */
    public static function ids(): array
    {
        return TypeDocument::query()->whereIn('code', self::CODES)->pluck('id')->all();
    }

    /** La clé ResourceAccess du module propriétaire pour ce code de type, ou null si ce type n'a pas d'écran dédié (document "libre", formulaire général). */
    public static function ressourcePourCode(?string $code): ?string
    {
        return $code ? (self::RESSOURCE_PAR_CODE[$code] ?? null) : null;
    }
}
