<?php

namespace App\Support;

use App\Http\Controllers\AssuranceController;
use App\Http\Controllers\AttestationController;
use App\Http\Controllers\BilanCoursSoirController;
use App\Http\Controllers\CahierPedagogiqueController;
use App\Http\Controllers\CandidatBtsController;
use App\Http\Controllers\CertificatSalubriteController;
use App\Http\Controllers\ChampSupplementaireController;
use App\Http\Controllers\ClassementMesriController;
use App\Http\Controllers\ConseilController;
use App\Http\Controllers\ContratController;
use App\Http\Controllers\CourrierArriveeController;
use App\Http\Controllers\CourrierDepartController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DossierIngriddController;
use App\Http\Controllers\EtatFinancierController;
use App\Http\Controllers\EnseignantController;
use App\Http\Controllers\EtudiantController;
use App\Http\Controllers\ImpotDocumentController;
use App\Http\Controllers\ListeFinanceEtudiantController;
use App\Http\Controllers\NoteInformationController;
use App\Http\Controllers\OstController;
use App\Http\Controllers\PersonnelController;
use App\Http\Controllers\ProgrammeController;
use App\Http\Controllers\PvSoutenanceController;
use App\Http\Controllers\RecetteDossierController;
use App\Http\Controllers\RecetteScolariteController;
use App\Http\Controllers\ReferentielController;
use App\Http\Controllers\ReleveBancaireController;
use App\Http\Controllers\ReunionController;
use App\Http\Controllers\SessionDeliberationController;
use App\Http\Controllers\SessionReleveController;
use App\Http\Controllers\SessionSoutenanceController;
use App\Http\Controllers\SortieEtudeController;
use App\Http\Controllers\SyllabusController;
use App\Http\Controllers\TypeAutreDocumentController;
use App\Http\Controllers\TypeCongeController;
use App\Http\Controllers\TypeContratController;
use App\Http\Controllers\TypeDepenseController;
use App\Http\Controllers\TypeDocumentController;
use App\Http\Controllers\TypeFicheRenseignementController;
use App\Http\Controllers\TypePieceEnseignantController;
use App\Http\Controllers\TypePieceEtudiantController;
use App\Http\Controllers\TypePiecePersonnelController;
use App\Http\Controllers\VisaPubliciteController;
use App\Models\AnneeAcademique;
use App\Models\Assurance;
use App\Models\Attestation;
use App\Models\BilanCoursSoir;
use App\Models\CahierPedagogique;
use App\Models\CandidatBts;
use App\Models\CertificatSalubrite;
use App\Models\ChampSupplementaire;
use App\Models\ClassementMesri;
use App\Models\Conseil;
use App\Models\Contrat;
use App\Models\CourrierArrivee;
use App\Models\CourrierDepart;
use App\Models\Document;
use App\Models\DossierIngriddPiece;
use App\Models\Enseignant;
use App\Models\EtatFinancier;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Grade;
use App\Models\ImpotDocument;
use App\Models\ListeFinanceEtudiant;
use App\Models\Niveau;
use App\Models\NoteInformation;
use App\Models\Ost;
use App\Models\Personnel;
use App\Models\Programme;
use App\Models\ProgrammeModule;
use App\Models\PvSoutenance;
use App\Models\RecetteDossier;
use App\Models\RecetteScolarite;
use App\Models\Reunion;
use App\Models\ReleveBancaire;
use App\Models\SessionDeliberation;
use App\Models\SessionReleve;
use App\Models\SessionSoutenance;
use App\Models\SortieEtude;
use App\Models\TypeAutreDocument;
use App\Models\TypeConge;
use App\Models\TypeContrat;
use App\Models\TypeDepense;
use App\Models\TypeDocument;
use App\Models\TypeFicheRenseignement;
use App\Models\TypePieceEnseignant;
use App\Models\TypePieceEtudiant;
use App\Models\TypePiecePersonnel;
use App\Models\VisaPublicite;
use Illuminate\Http\Request;

/**
 * Vue d'ensemble de TOUTES les corbeilles de l'application — demande
 * explicite du client après discussion sur les insuffisances de la corbeille
 * ("il n'existe aucune vue d'ensemble... le compteur du tableau de bord ne
 * compte que les documents génériques, exclut tout le reste"). Centralise,
 * pour CHAQUE écran ayant sa propre corbeille (un modèle avec SoftDeletes et
 * un écran de gestion dédié), le nombre d'éléments actuellement à la
 * corbeille et un lien direct vers cet écran en mode corbeille — pour qu'un
 * administrateur n'ait plus besoin de visiter une quinzaine d'écrans un par
 * un pour savoir ce qui traîne, ni se fier à un chiffre de tableau de bord
 * qui n'en comptait qu'une petite partie.
 *
 * Deux familles d'entrées (voir elements()) :
 * - un écran "simple" (une seule corbeille, ex. Réunions, Dossier étudiant,
 *   Recettes/Scolarité) : une ligne fixe, toujours affichée (même à 0, pour
 *   confirmer que c'est bien vérifié plutôt que silencieusement absent) ;
 * - un écran à onglets par catégorie OUVERTE (Dépenses, Contrats — voir
 *   App\Models\TypeDepense/TypeContrat, gérées depuis l'administration) :
 *   une ligne PAR CATÉGORIE ACTIVE, puisqu'une catégorie peut avoir sa
 *   propre corbeille avec son propre lien.
 *
 * Toute entrée est filtrée par App\Support\ResourceAccess::can($ressource,
 * 'delete') — même droit déjà utilisé par chaque écran pour afficher SON
 * propre lien "Corbeille" (voir par exemple ContratController::index()) :
 * cette vue ne montre jamais plus que ce que l'utilisateur pourrait déjà
 * voir en visitant chaque écran un par un, juste rassemblé au même endroit.
 *
 * Actions groupées (demande explicite du client, voir le docblock de
 * App\Http\Controllers\CorbeilleGlobaleController) : chaque ligne porte en
 * plus une "cle" (identifiant stable, unique même pour les lignes
 * dynamiques — deux catégories de dépenses actives partagent la même
 * "ressource" mais pas la même "cle") et les moyens d'agir dessus
 * (peut_vider_groupe/peut_restaurer_groupe + les closures vider()/
 * restaurer()/idsCorbeille() ci-dessous, voir action()). PRINCIPE CENTRAL :
 * on ne réinvente RIEN — chaque closure appelle la méthode
 * viderCorbeille()/restaurerGroupe() DÉJÀ EXISTANTE du contrôleur de cet
 * écran (celle que son propre bouton "Vider la corbeille"/"Restaurer la
 * sélection" utilise déjà), pour profiter de sa logique métier propre
 * (fichiers physiques, Document lié, garde-fous "encore utilisé"/
 * "verrouillé", etc.) plutôt que de faire un UPDATE/DELETE générique en
 * base qui la contournerait. Vérifié un par un dans routes/web.php et
 * chaque contrôleur avant écriture : AUCUNE convention de nommage uniforme
 * n'existe (ex. le champ attendu par restaurerGroupe() va de 'ids' à
 * 'documents', 'pvSoutenances', 'etats_financiers', 'conseils'... selon
 * l'écran) — toute hypothèse de type "forcément 'ids'" aurait cassé la
 * moitié des écrans en silence.
 *
 * Certains écrans n'ont PAS (encore) d'action groupée possible :
 * - Recettes (Scolarité/Retrait diplôme/Frais de soutenance) et Dossier
 *   INGRIDD : seule "viderCorbeille()" existe côté contrôleur (pas de
 *   restaurerGroupe()) — "Restaurer la sélection" est donc indisponible
 *   pour ces lignes précises, "Vider la sélection" reste possible ;
 * - Catégories de congé : pas de restaurerGroupe() dans TypeCongeController
 *   (restauration une à une depuis son écran).
 *
 * Les dépenses (par catégorie) ne figurent plus ici depuis le 07/12/2026 :
 * aucune route ne permet de mettre une dépense à la corbeille, la ligne
 * restait donc toujours à 0.
 */
class CorbeillesGlobales
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function elements(): array
    {
        $elements = array_merge(
            self::ecransSimples(),
            // Dépenses retirées le 07/12/2026 : une dépense ne peut pas être
            // mise à la corbeille (lignes générées automatiquement), ces
            // lignes restaient donc toujours à 0.
            self::categoriesContrats(),
        );

        return array_values(array_filter(
            $elements,
            fn (array $element) => ResourceAccess::can($element['ressource'], 'delete')
        ));
    }

    /** Total toutes corbeilles confondues — déjà filtré par les droits de l'utilisateur courant (voir elements()), utilisé par la carte "En corbeille" du tableau de bord. */
    public static function total(): int
    {
        return array_sum(array_column(self::elements(), 'compteur'));
    }

    /**
     * Retrouve UNE ligne précise de elements() par sa "cle" — utilisé par
     * CorbeilleGlobaleController::viderSelection()/restaurerSelection() pour
     * ré-exécuter, au moment de l'action, exactement les mêmes vérifications
     * de droits et de disponibilité que celles qui ont produit la case à
     * cocher cliquée (aucune confiance dans ce que le navigateur renvoie).
     */
    public static function trouver(string $cle): ?array
    {
        foreach (self::elements() as $element) {
            if ($element['cle'] === $cle) {
                return $element;
            }
        }

        return null;
    }

    /**
     * Écrans à une seule corbeille — un modèle, une route "index" fixe.
     * Reprend App\Support\ResourceAccess::RESSOURCES/ICONES pour le libellé
     * et l'icône plutôt que de les redéfinir ici : toujours synchronisé avec
     * ce qu'affiche déjà le menu/l'écran Rôles & permissions pour la même
     * ressource.
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function ecransSimples(): array
    {
        $lignes = [
            // Exclut les mêmes types à écran dédié que DocumentController::
            // index()/DashboardController — sinon un document "Contrat" ou
            // "PV de réunion" encore non migré compterait deux fois (ici ET
            // dans sa propre ligne ci-dessous).
            array_merge(
                ['ressource' => 'documents', 'cle' => 'documents', 'compteur' => Document::onlyTrashed()->whereNotIn('type_document_id', TypesEcranDedie::ids())->count(), 'url' => route('gestion.documents.index', ['corbeille' => 1])],
                self::action('documents', DocumentController::class, 'viderCorbeille', 'restaurerGroupe', 'documents', [], fn () => Document::onlyTrashed()->whereNotIn('type_document_id', TypesEcranDedie::ids())->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'sessions_deliberation', 'cle' => 'sessions_deliberation', 'compteur' => SessionDeliberation::onlyTrashed()->count(), 'url' => route('gestion.sessions-deliberation.index', ['corbeille' => 1])],
                self::action('sessions_deliberation', SessionDeliberationController::class, 'viderCorbeille', 'restaurerGroupe', 'sessions', [], fn () => SessionDeliberation::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'sessions_releves', 'cle' => 'sessions_releves', 'compteur' => SessionReleve::onlyTrashed()->count(), 'url' => route('gestion.sessions-releves.index', ['corbeille' => 1])],
                self::action('sessions_releves', SessionReleveController::class, 'viderCorbeille', 'restaurerGroupe', 'sessions', [], fn () => SessionReleve::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'pv_soutenances', 'cle' => 'pv_soutenances', 'compteur' => PvSoutenance::onlyTrashed()->count(), 'url' => route('gestion.pv-soutenances.index', ['corbeille' => 1])],
                self::action('pv_soutenances', PvSoutenanceController::class, 'viderCorbeille', 'restaurerGroupe', 'pvSoutenances', [], fn () => PvSoutenance::onlyTrashed()->pluck('id')->all())
            ),
            // "Sessions de soutenance" — demande explicite du client, voir
            // le docblock de App\Http\Controllers\SessionSoutenanceController.
            array_merge(
                ['ressource' => 'sessions_soutenance', 'cle' => 'sessions_soutenance', 'compteur' => SessionSoutenance::onlyTrashed()->count(), 'url' => route('gestion.sessions-soutenance.index', ['corbeille' => 1])],
                self::action('sessions_soutenance', SessionSoutenanceController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => SessionSoutenance::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'reunions', 'cle' => 'reunions', 'compteur' => Reunion::onlyTrashed()->count(), 'url' => route('gestion.reunions.index', ['corbeille' => 1])],
                self::action('reunions', ReunionController::class, 'viderCorbeille', 'restaurerGroupe', 'reunions', [], fn () => Reunion::onlyTrashed()->pluck('id')->all())
            ),
            // Conseil scientifique / Conseil d'établissement — mêmes
            // principe que "reunions" ci-dessus (écrans simples, voir le
            // docblock d'App\Http\Controllers\ConseilController), une ligne
            // PAR TYPE puisque chacun garde son propre droit ResourceAccess
            // malgré la table `conseils` partagée.
            array_merge(
                ['ressource' => 'conseil_scientifique', 'cle' => 'conseil_scientifique', 'compteur' => Conseil::onlyTrashed()->duType(Conseil::TYPE_SCIENTIFIQUE)->count(), 'url' => route('gestion.conseils.index', ['typeConseil' => 'scientifique', 'corbeille' => 1])],
                self::action('conseil_scientifique', ConseilController::class, 'viderCorbeille', 'restaurerGroupe', 'conseils', ['scientifique'], fn () => Conseil::onlyTrashed()->duType(Conseil::TYPE_SCIENTIFIQUE)->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'conseil_etablissement', 'cle' => 'conseil_etablissement', 'compteur' => Conseil::onlyTrashed()->duType(Conseil::TYPE_ETABLISSEMENT)->count(), 'url' => route('gestion.conseils.index', ['typeConseil' => 'etablissement', 'corbeille' => 1])],
                self::action('conseil_etablissement', ConseilController::class, 'viderCorbeille', 'restaurerGroupe', 'conseils', ['etablissement'], fn () => Conseil::onlyTrashed()->duType(Conseil::TYPE_ETABLISSEMENT)->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'etudiants', 'cle' => 'etudiants', 'compteur' => Etudiant::onlyTrashed()->count(), 'url' => route('gestion.etudiants.index', ['corbeille' => 1])],
                self::action('etudiants', EtudiantController::class, 'viderCorbeille', 'restaurerGroupe', 'etudiants', [], fn () => Etudiant::onlyTrashed()->pluck('id')->all())
            ),
            // Ajouts du 07/12/2026 (vérification complète des corbeilles) :
            // ces écrans avaient leur propre corbeille mais n'apparaissaient
            // pas dans cette vue d'ensemble.
            array_merge(
                ['ressource' => 'personnel', 'cle' => 'personnel', 'compteur' => Personnel::onlyTrashed()->count(), 'url' => route('gestion.personnel.index', ['corbeille' => 1])],
                self::action('personnel', PersonnelController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => Personnel::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'enseignants', 'cle' => 'enseignants', 'compteur' => Enseignant::onlyTrashed()->count(), 'url' => route('gestion.enseignants.index', ['corbeille' => 1])],
                self::action('enseignants', EnseignantController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => Enseignant::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'etats_financiers', 'cle' => 'etats_financiers', 'compteur' => EtatFinancier::onlyTrashed()->count(), 'url' => route('gestion.etats-financiers.index', ['corbeille' => 1])],
                self::action('etats_financiers', EtatFinancierController::class, 'viderCorbeille', 'restaurerGroupe', 'etats_financiers', [], fn () => EtatFinancier::onlyTrashed()->pluck('id')->all())
            ),
            // Gestion des recettes : trois écrans distincts partageant le
            // même droit "recettes" (voir resources/views/gestion/recettes/
            // _onglets.blade.php) — une ligne par écran, avec un libellé
            // précisé entre parenthèses puisque les trois partagent la même
            // ressource/le même libellé générique "Gestion des recettes".
            // PAS de restaurerGroupe() côté contrôleur pour ces trois
            // lignes (vérifié dans routes/web.php) : "Restaurer la
            // sélection" reste indisponible ici, "Vider la sélection" oui.
            array_merge(
                ['ressource' => 'recettes', 'cle' => 'recettes_scolarite', 'libelle_suffixe' => ' — Scolarité', 'compteur' => RecetteScolarite::onlyTrashed()->count(), 'url' => route('gestion.recettes.scolarite.index', ['corbeille' => 1])],
                self::action('recettes', RecetteScolariteController::class, 'viderCorbeille', null, null)
            ),
            array_merge(
                ['ressource' => 'recettes', 'cle' => 'recettes_retrait_diplome', 'libelle_suffixe' => ' — Retrait diplôme', 'compteur' => RecetteDossier::onlyTrashed()->where('type', RecetteDossier::TYPE_RETRAIT_DIPLOME)->count(), 'url' => route('gestion.recettes.dossiers.index', ['type' => 'retrait-diplome', 'corbeille' => 1])],
                self::action('recettes', RecetteDossierController::class, 'viderCorbeille', null, null, ['retrait-diplome'])
            ),
            array_merge(
                ['ressource' => 'recettes', 'cle' => 'recettes_frais_soutenance', 'libelle_suffixe' => ' — Frais de soutenance', 'compteur' => RecetteDossier::onlyTrashed()->where('type', RecetteDossier::TYPE_FRAIS_SOUTENANCE)->count(), 'url' => route('gestion.recettes.dossiers.index', ['type' => 'frais-soutenance', 'corbeille' => 1])],
                self::action('recettes', RecetteDossierController::class, 'viderCorbeille', null, null, ['frais-soutenance'])
            ),
            array_merge(
                ['ressource' => 'listes_finances_etudiants', 'cle' => 'listes_finances_etudiants', 'compteur' => ListeFinanceEtudiant::onlyTrashed()->count(), 'url' => route('gestion.listes-finances-etudiants.index', ['corbeille' => 1])],
                self::action('listes_finances_etudiants', ListeFinanceEtudiantController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => ListeFinanceEtudiant::onlyTrashed()->pluck('id')->all())
            ),
            // Comptabilité (07/12/2026) — Relevés bancaires, Dossier impôts.
            array_merge(
                ['ressource' => 'releves_bancaires', 'cle' => 'releves_bancaires', 'compteur' => ReleveBancaire::onlyTrashed()->count(), 'url' => route('gestion.releves-bancaires.index', ['corbeille' => 1])],
                self::action('releves_bancaires', ReleveBancaireController::class, 'viderCorbeille', 'restaurerGroupe', 'releves', [], fn () => ReleveBancaire::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'dossier_impots', 'cle' => 'dossier_impots_attestations', 'libelle_suffixe' => ' — Attestations', 'compteur' => ImpotDocument::onlyTrashed()->duType(ImpotDocument::TYPE_ATTESTATION)->count(), 'url' => route('gestion.impots.index', ['volet' => 'attestations', 'corbeille' => 1])],
                self::action('dossier_impots', ImpotDocumentController::class, 'viderCorbeille', 'restaurerGroupe', 'impots', ['attestations'], fn () => ImpotDocument::onlyTrashed()->duType(ImpotDocument::TYPE_ATTESTATION)->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'dossier_impots', 'cle' => 'dossier_impots_correspondances', 'libelle_suffixe' => ' — Correspondances', 'compteur' => ImpotDocument::onlyTrashed()->duType(ImpotDocument::TYPE_CORRESPONDANCE)->count(), 'url' => route('gestion.impots.index', ['volet' => 'correspondances', 'corbeille' => 1])],
                self::action('dossier_impots', ImpotDocumentController::class, 'viderCorbeille', 'restaurerGroupe', 'impots', ['correspondances'], fn () => ImpotDocument::onlyTrashed()->duType(ImpotDocument::TYPE_CORRESPONDANCE)->pluck('id')->all())
            ),
            // Référentiels (Administration > Référentiels).
            array_merge(
                ['ressource' => 'types_documents', 'cle' => 'types_documents', 'compteur' => TypeDocument::onlyTrashed()->count(), 'url' => route('gestion.types-documents.index', ['corbeille' => 1])],
                self::action('types_documents', TypeDocumentController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => TypeDocument::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'filieres', 'cle' => 'filieres', 'compteur' => Filiere::onlyTrashed()->count(), 'url' => route('gestion.referentiels.index', ['referentiel' => 'filieres', 'corbeille' => 1])],
                self::action('filieres', ReferentielController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', ['filieres'], fn () => Filiere::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'niveaux', 'cle' => 'niveaux', 'compteur' => Niveau::onlyTrashed()->count(), 'url' => route('gestion.referentiels.index', ['referentiel' => 'niveaux', 'corbeille' => 1])],
                self::action('niveaux', ReferentielController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', ['niveaux'], fn () => Niveau::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'annees_academiques', 'cle' => 'annees_academiques', 'compteur' => AnneeAcademique::onlyTrashed()->count(), 'url' => route('gestion.referentiels.index', ['referentiel' => 'annees-academiques', 'corbeille' => 1])],
                self::action('annees_academiques', ReferentielController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', ['annees-academiques'], fn () => AnneeAcademique::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'grades', 'cle' => 'grades', 'compteur' => Grade::onlyTrashed()->count(), 'url' => route('gestion.referentiels.index', ['referentiel' => 'grades', 'corbeille' => 1])],
                self::action('grades', ReferentielController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', ['grades'], fn () => Grade::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'champs_supplementaires', 'cle' => 'champs_supplementaires', 'compteur' => ChampSupplementaire::onlyTrashed()->count(), 'url' => route('gestion.champs-supplementaires.index', ['corbeille' => 1])],
                self::action('champs_supplementaires', ChampSupplementaireController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => ChampSupplementaire::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'types_pieces_etudiants', 'cle' => 'types_pieces_etudiants', 'compteur' => TypePieceEtudiant::onlyTrashed()->count(), 'url' => route('gestion.types-pieces-etudiants.index', ['corbeille' => 1])],
                self::action('types_pieces_etudiants', TypePieceEtudiantController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => TypePieceEtudiant::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'types_pieces_personnel', 'cle' => 'types_pieces_personnel', 'compteur' => TypePiecePersonnel::onlyTrashed()->count(), 'url' => route('gestion.types-pieces-personnel.index', ['corbeille' => 1])],
                self::action('types_pieces_personnel', TypePiecePersonnelController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => TypePiecePersonnel::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'types_pieces_enseignant', 'cle' => 'types_pieces_enseignant', 'compteur' => TypePieceEnseignant::onlyTrashed()->count(), 'url' => route('gestion.types-pieces-enseignant.index', ['corbeille' => 1])],
                self::action('types_pieces_enseignant', TypePieceEnseignantController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => TypePieceEnseignant::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'types_autres_documents', 'cle' => 'types_autres_documents', 'compteur' => TypeAutreDocument::onlyTrashed()->count(), 'url' => route('gestion.types-autres-documents.index', ['corbeille' => 1])],
                self::action('types_autres_documents', TypeAutreDocumentController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => TypeAutreDocument::onlyTrashed()->pluck('id')->all())
            ),
            // Catégories de congé : pas de restauration groupée dans
            // TypeCongeController (restauration une à une depuis l'écran).
            array_merge(
                ['ressource' => 'types_conges', 'cle' => 'types_conges', 'compteur' => TypeConge::onlyTrashed()->count(), 'url' => route('gestion.types-conges.index', ['corbeille' => 1])],
                self::action('types_conges', TypeCongeController::class, 'viderCorbeille', null, null)
            ),
            array_merge(
                ['ressource' => 'types_depenses', 'cle' => 'types_depenses', 'compteur' => TypeDepense::onlyTrashed()->count(), 'url' => route('gestion.types-depenses.index', ['corbeille' => 1])],
                self::action('types_depenses', TypeDepenseController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => TypeDepense::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'types_contrats', 'cle' => 'types_contrats', 'compteur' => TypeContrat::onlyTrashed()->count(), 'url' => route('gestion.types-contrats.index', ['corbeille' => 1])],
                self::action('types_contrats', TypeContratController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => TypeContrat::onlyTrashed()->pluck('id')->all())
            ),
            // "Document INGRIDD" — seul le volet "Curricula" (App\Models\Programme)
            // a une corbeille au sens de cet écran (une ligne, une URL
            // fixe) : Statistiques/Rapports/Canevas des mémoires sont des
            // "cases" toujours existantes (jamais supprimées elles-mêmes,
            // voir leurs docblocks respectifs) ; Syllabus (App\Models\
            // ProgrammeModule) est une corbeille NESTED par programme, sans
            // URL unique — volontairement absente d'ici, voir le docblock
            // de la classe pour la distinction "écran simple" vs "nested".
            array_merge(
                ['ressource' => 'curricula', 'cle' => 'curricula', 'compteur' => Programme::onlyTrashed()->count(), 'url' => route('gestion.curricula.index', ['corbeille' => 1])],
                self::action('curricula', ProgrammeController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => Programme::onlyTrashed()->pluck('id')->all())
            ),
            // Syllabus : la corbeille de chaque curriculum est séparée dans
            // SyllabusController ; ici les actions bouclent sur chacun.
            array_merge(
                ['ressource' => 'syllabus', 'cle' => 'syllabus', 'compteur' => ProgrammeModule::onlyTrashed()->count(), 'url' => route('gestion.syllabus.index')],
                self::actionSyllabus()
            ),
            // Fiches de renseignement / Dossier INGRIDD / Cahier pédagogique
            // — demande explicite du client (voir App\Support\TypesEcranDedie).
            // "fiches_renseignement" (les cases elles-mêmes) est VOLONTAIREMENT
            // absente d'ici : table `fiches_renseignement` sans SoftDeletes
            // (voir le docblock de 2026_10_31_000005_create_fiches_renseignement_table.php),
            // seul son référentiel "types_fiches_renseignement" a une
            // corbeille au sens de cet écran.
            array_merge(
                ['ressource' => 'types_fiches_renseignement', 'cle' => 'types_fiches_renseignement', 'compteur' => TypeFicheRenseignement::onlyTrashed()->count(), 'url' => route('gestion.types-fiche-renseignement.index', ['corbeille' => 1])],
                self::action('types_fiches_renseignement', TypeFicheRenseignementController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => TypeFicheRenseignement::onlyTrashed()->pluck('id')->all())
            ),
            // Dossier INGRIDD : pas de restaurerGroupe() côté contrôleur
            // (vérifié dans routes/web.php) — "Vider la sélection"
            // uniquement, comme les Recettes ci-dessus.
            array_merge(
                ['ressource' => 'dossier_ingridd', 'cle' => 'dossier_ingridd', 'compteur' => DossierIngriddPiece::onlyTrashed()->count(), 'url' => route('gestion.dossier-ingridd.index', ['corbeille' => 1])],
                self::action('dossier_ingridd', DossierIngriddController::class, 'viderCorbeille', null, null)
            ),
            array_merge(
                ['ressource' => 'cahiers_pedagogiques', 'cle' => 'cahiers_pedagogiques', 'compteur' => CahierPedagogique::onlyTrashed()->count(), 'url' => route('gestion.cahiers-pedagogiques.index', ['corbeille' => 1])],
                self::action('cahiers_pedagogiques', CahierPedagogiqueController::class, 'viderCorbeille', 'restaurerGroupe', 'ids', [], fn () => CahierPedagogique::onlyTrashed()->pluck('id')->all())
            ),
            // BUG CORRIGÉ ICI : ces modules ont pourtant une vraie corbeille
            // fonctionnelle (voir App\Console\Commands\PurgerCorbeilles, qui
            // purge déjà chacun d'eux automatiquement) mais n'apparaissaient
            // jamais dans cette vue d'ensemble, ce qui contredisait le
            // docblock de la classe ("CHAQUE écran ayant sa propre
            // corbeille") et faisait sous-compter le total du tableau de
            // bord (voir total() ci-dessous).
            array_merge(
                ['ressource' => 'classement_mesri', 'cle' => 'classement_mesri', 'compteur' => ClassementMesri::onlyTrashed()->count(), 'url' => route('gestion.classement-mesri.index', ['corbeille' => 1])],
                self::action('classement_mesri', ClassementMesriController::class, 'viderCorbeille', 'restaurerGroupe', 'classements', [], fn () => ClassementMesri::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'certificats_salubrite', 'cle' => 'certificats_salubrite', 'compteur' => CertificatSalubrite::onlyTrashed()->count(), 'url' => route('gestion.certificats-salubrite.index', ['corbeille' => 1])],
                self::action('certificats_salubrite', CertificatSalubriteController::class, 'viderCorbeille', 'restaurerGroupe', 'certificats', [], fn () => CertificatSalubrite::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'visas_publicite', 'cle' => 'visas_publicite', 'compteur' => VisaPublicite::onlyTrashed()->count(), 'url' => route('gestion.visas-publicite.index', ['corbeille' => 1])],
                self::action('visas_publicite', VisaPubliciteController::class, 'viderCorbeille', 'restaurerGroupe', 'visas', [], fn () => VisaPublicite::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'assurances', 'cle' => 'assurances', 'compteur' => Assurance::onlyTrashed()->count(), 'url' => route('gestion.assurances.index', ['corbeille' => 1])],
                self::action('assurances', AssuranceController::class, 'viderCorbeille', 'restaurerGroupe', 'assurances', [], fn () => Assurance::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'ost', 'cle' => 'ost', 'compteur' => Ost::onlyTrashed()->count(), 'url' => route('gestion.ost.index', ['corbeille' => 1])],
                self::action('ost', OstController::class, 'viderCorbeille', 'restaurerGroupe', 'lignes', [], fn () => Ost::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'courriers_arrivee', 'cle' => 'courriers_arrivee', 'compteur' => CourrierArrivee::onlyTrashed()->count(), 'url' => route('gestion.courriers-arrivee.index', ['corbeille' => 1])],
                self::action('courriers_arrivee', CourrierArriveeController::class, 'viderCorbeille', 'restaurerGroupe', 'courriers_arrivee', [], fn () => CourrierArrivee::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'courriers_depart', 'cle' => 'courriers_depart', 'compteur' => CourrierDepart::onlyTrashed()->count(), 'url' => route('gestion.courriers-depart.index', ['corbeille' => 1])],
                self::action('courriers_depart', CourrierDepartController::class, 'viderCorbeille', 'restaurerGroupe', 'courriers_depart', [], fn () => CourrierDepart::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'notes_information', 'cle' => 'notes_information', 'compteur' => NoteInformation::onlyTrashed()->count(), 'url' => route('gestion.notes-information.index', ['corbeille' => 1])],
                self::action('notes_information', NoteInformationController::class, 'viderCorbeille', 'restaurerGroupe', 'notes_information', [], fn () => NoteInformation::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'sorties_etude', 'cle' => 'sorties_etude', 'compteur' => SortieEtude::onlyTrashed()->count(), 'url' => route('gestion.sortie-etude.index', ['corbeille' => 1])],
                self::action('sorties_etude', SortieEtudeController::class, 'viderCorbeille', 'restaurerGroupe', 'sorties', [], fn () => SortieEtude::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'attestations', 'cle' => 'attestations', 'compteur' => Attestation::onlyTrashed()->count(), 'url' => route('gestion.attestations.index', ['corbeille' => 1])],
                self::action('attestations', AttestationController::class, 'viderCorbeille', 'restaurerGroupe', 'attestations', [], fn () => Attestation::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'bilans_cours_soir', 'cle' => 'bilans_cours_soir', 'compteur' => BilanCoursSoir::onlyTrashed()->count(), 'url' => route('gestion.bilan-cours-soir.index', ['corbeille' => 1])],
                self::action('bilans_cours_soir', BilanCoursSoirController::class, 'viderCorbeille', 'restaurerGroupe', 'bilans', [], fn () => BilanCoursSoir::onlyTrashed()->pluck('id')->all())
            ),
            array_merge(
                ['ressource' => 'candidats_bts', 'cle' => 'candidats_bts', 'compteur' => CandidatBts::onlyTrashed()->count(), 'url' => route('gestion.candidats-bts.index', ['corbeille' => 1])],
                self::action('candidats_bts', CandidatBtsController::class, 'viderCorbeille', 'restaurerGroupe', 'candidats', [], fn () => CandidatBts::onlyTrashed()->pluck('id')->all())
            ),
        ];

        return array_map(fn (array $ligne) => self::completer($ligne), $lignes);
    }

    /** Corbeilles des contrats, une ligne par catégorie (App\Models\TypeContrat). */
    protected static function categoriesContrats(): array
    {
        return TypeContrat::query()->where('actif', true)->orderBy('ordre')->get()
            ->map(fn (TypeContrat $categorie) => self::completer(array_merge([
                'ressource' => 'contrats',
                'cle' => 'contrats_'.$categorie->code,
                'libelle_suffixe' => ' — '.$categorie->libelle,
                'compteur' => Contrat::onlyTrashed()->where('type_contrat_id', $categorie->id)->count(),
                'url' => route('gestion.contrats.index', ['typeContrat' => $categorie->code, 'corbeille' => 1]),
            ], self::action('contrats', ContratController::class, 'viderCorbeille', 'restaurerGroupe', 'contrats', [$categorie], fn () => Contrat::onlyTrashed()->where('type_contrat_id', $categorie->id)->pluck('id')->all())))
            )
            ->all();
    }

    /**
     * Construit les moyens d'agir sur UNE ligne — "vider"/"restaurer" sont
     * des closures qui, une fois appelées, invoquent directement la méthode
     * EXISTANTE du contrôleur de cet écran (jamais de logique dupliquée
     * ici). `$champRestaurer` est le nom du champ que la méthode
     * restaurerGroupe() de CE contrôleur attend dans sa Request — vérifié
     * individuellement pour chaque écran (voir le docblock de la classe),
     * jamais supposé uniforme.
     *
     * Les deux permissions sont vérifiées ICI, au moment de la construction
     * de la ligne (donc déjà à jour dans le Blade), ET RE-vérifiées à
     * l'intérieur de chaque méthode de contrôleur appelée (abort_unless
     * déjà présent dans son code — defense in depth, inchangé) :
     * - "vider" (suppression définitive) exige 'delete_definitif' — un
     *   droit plus strict que 'delete' (déjà filtré par elements()), donc
     *   une ressource peut être VISIBLE dans ce tableau (droit 'delete')
     *   sans que "Vider la sélection" y soit proposé ;
     * - "restaurer" exige 'delete', déjà garanti par elements().
     *
     * @param  class-string|null  $controleur
     * @param  array<int, mixed>  $parametresSupplementaires  Paramètres additionnels attendus par les méthodes du contrôleur (ex. le type de conseil, le référentiel, la catégorie TypeContrat...), dans l'ordre, après la Request pour restaurerGroupe().
     * @param  (\Closure():array<int,int>)|null  $idsCorbeille  Closure renvoyant les ids ACTUELLEMENT à la corbeille pour cette ligne — recalculée à l'instant de l'action (jamais mise en cache), passée telle quelle à restaurerGroupe().
     * @return array{peut_vider_groupe: bool, peut_restaurer_groupe: bool, vider: (\Closure():mixed)|null, restaurer: (\Closure(array<int,int>):mixed)|null, idsCorbeille: (\Closure():array<int,int>)|null}
     */
    protected static function action(
        string $ressource,
        ?string $controleur,
        ?string $methodeVider,
        ?string $methodeRestaurer,
        ?string $champRestaurer,
        array $parametresSupplementaires = [],
        ?\Closure $idsCorbeille = null,
    ): array {
        $peutVider = $controleur !== null && $methodeVider !== null && ResourceAccess::can($ressource, 'delete_definitif');
        $peutRestaurer = $controleur !== null && $methodeRestaurer !== null && $champRestaurer !== null && $idsCorbeille !== null && ResourceAccess::can($ressource, 'delete');

        return [
            'peut_vider_groupe' => $peutVider,
            'peut_restaurer_groupe' => $peutRestaurer,
            'vider' => $peutVider
                ? fn () => app($controleur)->{$methodeVider}(...$parametresSupplementaires)
                : null,
            'restaurer' => $peutRestaurer
                ? function (array $ids) use ($controleur, $methodeRestaurer, $champRestaurer, $parametresSupplementaires) {
                    $requete = Request::create('', 'POST', [$champRestaurer => $ids]);

                    return app($controleur)->{$methodeRestaurer}($requete, ...$parametresSupplementaires);
                }
                : null,
            'idsCorbeille' => $peutRestaurer ? $idsCorbeille : null,
        ];
    }

    /**
     * Complète une ligne partielle (ressource/compteur/url, et éventuellement
     * libelle_suffixe) avec le libellé et l'icône tirés de
     * App\Support\ResourceAccess — un seul endroit à modifier si un libellé
     * change un jour, jamais dupliqué ici.
     *
     * @param  array<string, mixed>  $ligne
     * @return array<string, mixed>
     */
    /** Actions groupées du Syllabus, réparties par curriculum (voir ecransSimples()). */
    protected static function actionSyllabus(): array
    {
        $peutVider = ResourceAccess::can('syllabus', 'delete_definitif');
        $peutRestaurer = ResourceAccess::can('syllabus', 'delete');
        $programmes = fn () => Programme::withTrashed()
            ->whereIn('id', ProgrammeModule::onlyTrashed()->distinct()->pluck('programme_id'))
            ->get();

        return [
            'peut_vider_groupe' => $peutVider,
            'peut_restaurer_groupe' => $peutRestaurer,
            'vider' => $peutVider
                ? function () use ($programmes) {
                    foreach ($programmes() as $programme) {
                        app(SyllabusController::class)->viderCorbeille($programme);
                    }
                }
                : null,
            'restaurer' => $peutRestaurer
                ? function (array $ids) {
                    $parProgramme = ProgrammeModule::onlyTrashed()->whereIn('id', $ids)->get()->groupBy('programme_id');

                    foreach ($parProgramme as $programmeId => $modules) {
                        $programme = Programme::withTrashed()->find($programmeId);

                        if ($programme) {
                            app(SyllabusController::class)->restaurerGroupe(
                                Request::create('', 'POST', ['ids' => $modules->pluck('id')->all()]),
                                $programme
                            );
                        }
                    }
                }
                : null,
            'idsCorbeille' => $peutRestaurer ? fn () => ProgrammeModule::onlyTrashed()->pluck('id')->all() : null,
        ];
    }

    protected static function completer(array $ligne): array
    {
        return array_merge($ligne, [
            'libelle' => (ResourceAccess::RESSOURCES[$ligne['ressource']] ?? $ligne['ressource']).($ligne['libelle_suffixe'] ?? ''),
            'icone' => ResourceAccess::ICONES[$ligne['ressource']] ?? 'bi-trash3',
        ]);
    }
}
