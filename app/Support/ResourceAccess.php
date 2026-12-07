<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Point d'entrée unique pour vérifier les droits d'un utilisateur sur une
 * ressource Filament. Les droits eux-mêmes ne sont pas codés en dur : ils
 * sont stockés sur chaque App\Models\Role (colonne `permissions`), modifiable
 * depuis Paramètres -> Rôles & permissions sans toucher au code.
 *
 * Repris du projet ingridd-platform (même principe éprouvé), adapté au
 * périmètre plus restreint de cette plateforme : documents, types de
 * documents, filières, niveaux, années académiques, historique.
 * RESSOURCES est la seule liste à modifier dans le code si un jour un
 * nouvel écran doit rejoindre le système de rôles.
 *
 * Les comptes utilisateurs et les rôles eux-mêmes (UserResource,
 * RoleResource) restent volontairement HORS de cette matrice, réservés en
 * dur au rôle "admin" : sinon, un rôle mal configuré pourrait s'accorder
 * lui-même les pleins pouvoirs (élévation de privilèges).
 */
class ResourceAccess
{
    public const RESSOURCES = [
        'documents' => 'Documents',
        'sessions_deliberation' => 'PV de délibération',
        'sessions_releves' => 'Relevés de notes',
        'pv_soutenances' => 'PV de soutenance',
        'reunions' => 'PV de réunion',
        'etudiants' => 'Dossiers étudiants',
        'etats_financiers' => 'États financiers',
        'recettes' => 'Gestion des recettes',
        'depenses' => 'Gestion des dépenses',
        'listes_finances_etudiants' => 'Situation financière des étudiants',
        'contrats' => 'Gestion des contrats',
        'types_documents' => 'Types de documents',
        'filieres' => 'Filières',
        'niveaux' => 'Niveaux',
        'annees_academiques' => 'Années académiques',
        // Référentiel des grades académiques (demande explicite du client,
        // voir le docblock de 2026_10_30_000001_create_grades_table.php).
        'grades' => 'Grades (enseignants)',
        'champs_supplementaires' => 'Champs supplémentaires',
        'types_pieces_etudiants' => 'Types de pièces (dossier étudiant)',
        'types_depenses' => 'Catégories de dépenses',
        'types_contrats' => 'Catégories de contrats',
        // Ressources humaines — demande explicite du client ("créer une
        // gestion des ressources humaines"), voir le docblock de
        // App\Http\Controllers\PersonnelController/EnseignantController.
        // Deux modules séparés (choix explicite du client), donc deux clés
        // distinctes plutôt qu'une seule "ressources_humaines" — même
        // principe que "etudiants"/"types_pieces_etudiants" déjà présents
        // ci-dessus.
        'personnel' => 'Dossier personnel',
        'enseignants' => 'Dossier enseignant',
        'types_pieces_personnel' => 'Types de pièces (personnel)',
        'types_pieces_enseignant' => 'Types de pièces (enseignant)',
        // "Document INGRIDD" (demande explicite du client, "comme pour les
        // PV de soutenance, je veux un menu pour Document INGRIDD") — cinq
        // droits distincts, un par volet (décision explicite du client :
        // un rôle peut voir/modifier certains volets sans les autres), voir
        // le docblock de App\Http\Controllers\StatistiqueIngriddController
        // et consorts.
        'statistiques_ingridd' => 'Statistiques INGRIDD',
        'rapports_ingridd' => "Rapports de rentrée et de fin d'année",
        'canevas_memoires' => 'Canevas des mémoires',
        'curricula' => 'Curricula',
        'syllabus' => 'Syllabus',
        // Sixième et septième volets de "Document INGRIDD" (demande
        // explicite du client, "on a la gestion du conseil scientifique et
        // la gestion du conseil d'établissement") — voir le docblock de
        // App\Http\Controllers\ConseilController. Deux droits distincts
        // malgré un seul contrôleur (même raisonnement que les cinq volets
        // ci-dessus).
        'conseil_scientifique' => 'Conseil scientifique',
        'conseil_etablissement' => "Conseil d'établissement",
        // Trois nouveaux volets de "Document INGRIDD" (demande explicite du
        // client, "la gestion des fiche de renseignement... la gestion des
        // dossier INGRIDD... Gestion Cahier Pédagogique") — voir le docblock
        // de App\Support\TypesEcranDedie. "types_fiches_renseignement" et
        // "fiches_renseignement" restent deux droits séparés (référentiel
        // des types vs dépôt des fiches elles-mêmes), même principe que
        // "types_pieces_enseignant"/"enseignants" plus haut.
        'types_fiches_renseignement' => 'Types de fiches de renseignement',
        'fiches_renseignement' => 'Fiches de renseignement',
        'dossier_ingridd' => 'Dossier INGRIDD',
        'cahiers_pedagogiques' => 'Cahier pédagogique',
        // "Autres documents" (demande explicite du client, "créer sur le
        // menu une gestion des autres documents... extensible") — même
        // séparation référentiel des types / dépôt des cases que
        // "types_fiches_renseignement"/"fiches_renseignement" ci-dessus.
        'types_autres_documents' => 'Types de documents divers',
        'autres_documents' => 'Autres documents',
        // "Sessions de soutenance" (demande explicite du client, "un menu
        // pour la gestion des PV soutenance generale") — menu distinct de
        // "pv_soutenances" (un enregistrement par étudiant), voir le
        // docblock de App\Http\Controllers\SessionSoutenanceController.
        'sessions_soutenance' => 'Sessions de soutenance',
        // Cinq nouveaux menus "annuels" façon États financiers (demande
        // explicite du client : "comme pour la gestion des états financiers,
        // j'ai besoin d'un menu pour la Gestion Classement du MESRI... Gestion
        // Certificat de Salubrité... Gestion Visa de Publicité... Gestion des
        // Assurances... Gestion OST (composé de la Visite médicale et la
        // visite des locaux)") — chacun un droit distinct, même principe que
        // "etats_financiers" ci-dessus, voir le docblock de
        // App\Http\Controllers\ClassementMesriController et consorts.
        'classement_mesri' => 'Classement du MESRI',
        'certificats_salubrite' => 'Certificat de salubrité',
        'visas_publicite' => 'Visa de publicité',
        'assurances' => 'Assurances',
        'ost' => 'OST (visite médicale et visite des locaux)',
        // Gestion des courriers (arrivée/départ) et des notes d'information
        // (demande explicite du client : "pour la gestion des couriers je ne
        // veux pas que sa soit relier au document... Il y'a la gestion des
        // courrier d'arrivé... et la gestion des courrier de depart") —
        // remplace l'ancien mécanisme générique "épinglé Secrétariat" (codes
        // TypeDocument COURRIER/NOTE_INFORMATION, voir le docblock de
        // database/migrations/2026_11_03_000001_retirer_courrier_note_information_du_secretariat.php).
        // Trois droits distincts (arrivée/départ/notes) car ce sont trois
        // écrans séparés avec leurs propres contrôleurs, même principe que
        // les cinq menus "annuels" ci-dessus.
        'courriers_arrivee' => 'Courrier — Arrivée',
        'courriers_depart' => 'Courrier — Départ',
        'notes_information' => "Notes d'information",
        // Sortie d'étude (demande explicite du client, "ajoute un menu pour
        // les sorties d'étude") — remplace l'ancien mécanisme générique
        // "épinglé Secrétariat" (code TypeDocument SORTIE_ETUDE, voir le
        // docblock de 2026_11_05_000002_retirer_sortie_etude_du_secretariat.php),
        // EXACT MIROIR structurel des cinq menus "annuels" ci-dessus (choix
        // explicite du client, "registre annuel simple").
        'sorties_etude' => "Sortie d'étude",
        // Bilan des cours du soir / Candidats BTS — types trouvés sans
        // écran dédié lors de l'audit du menu "Tous les documents" (demande
        // explicite du client), confirmés vraiment nouveaux par le client,
        // EXACT MIROIR structurel de 'sorties_etude' ci-dessus. Module
        // renommé "en ligne" -> "du soir" (demande explicite du client).
        'bilans_cours_soir' => 'Bilan des cours du soir',
        'candidats_bts' => 'Candidats BTS',
        // Attestations (demande explicite du client, "peut tu creer un
        // ecran dedier uniquement pour les attestations a part") — remplace
        // l'ancien mécanisme générique "épinglé Secrétariat" (code
        // TypeDocument ATTESTATION, voir le docblock de
        // 2026_11_10_000003_retirer_attestation_du_secretariat.php), EXACT
        // MIROIR structurel de 'sorties_etude' ci-dessus. À l'exception du
        // sous-type "Succès", pris en charge par le PV de soutenance (voir
        // App\Http\Controllers\AttestationController).
        'attestations' => 'Attestations',
        // Liste des étudiants (demande explicite du client, "COMME POUR LES
        // FICHES DE RENSEIGNEMENTS... FAIT DE MEME POUR LA GESTION DE LA
        // LISTE DES ETUDIANTS DANS UN ECRAN A PART") — remplace l'ancien
        // formulaire général "Documents" pour ce type (voir le docblock de
        // 2026_11_10_000007_activer_liste_etudiants.php), MIROIR structurel
        // de 'fiches_renseignement' ci-dessus (voir App\Http\Controllers\
        // ListeEtudiantController), sans référentiel "Types" séparé propre.
        'listes_etudiants' => 'Listes de classe',
        // Gestion des congés (demande explicite du client, "FAIT un autre
        // ecrran pour les AUTORISATION DE congés et reprise comme pour la
        // gestion des depenses") — MIROIR structurel de 'depenses' ci-dessus
        // (voir App\Http\Controllers\CongeController), catégories gérées à
        // part (voir 'types_conges' ci-dessous, même principe que
        // 'types_depenses').
        'conges' => 'Gestion des congés',
        'types_conges' => 'Catégories de congés',
        // Comptabilité (07/12/2026) — Relevés bancaires et Dossier impôts
        // (attestations + correspondances), voir ReleveBancaireController et
        // ImpotDocumentController.
        'releves_bancaires' => 'Relevés bancaires',
        'dossier_impots' => 'Dossier impôts',
        // Historique : toujours en lecture seule pour tout le monde, même
        // "admin" — seul le droit "Voir" a un effet ici (voir AuditLogResource).
        'audit_logs' => 'Historique (audit)',
        // Verrouillage : un seul geste possible (verrouiller/déverrouiller un
        // document), donc seul le droit "Modifier" a un effet ici — même
        // principe que "audit_logs" ci-dessus (voir RoleController::valider()
        // et gestion/roles/form.blade.php). Un rôle "admin" a de toute façon
        // toujours ce droit (voir can() ci-dessous), qu'il soit coché ou non
        // pour lui dans la matrice.
        'verrouillage_documents' => 'Verrouillage des documents',
        // Alertes "dossier RH incomplet" (demande explicite du client,
        // "intégrer également dans les rôles et permissions") : un seul
        // geste possible (recevoir l'alerte ou pas), donc seul le droit
        // "Voir" a un effet ici — même principe que "audit_logs"/
        // "verrouillage_documents" ci-dessus (voir RoleController::valider()
        // et gestion/roles/form.blade.php). Le rôle "admin" reçoit de toute
        // façon toujours ces alertes (voir App\Support\AlerteDossierRh),
        // qu'il soit coché ou non ici.
        'alertes_rh' => 'Alertes dossiers RH incomplets',
    ];

    public const ACTIONS = [
        'view' => 'Voir',
        'create' => 'Créer',
        'edit' => 'Modifier',
        'delete' => 'Supprimer',
        // Distinct de "delete" (demande explicite du client) : "delete" ne
        // couvre plus que la mise à la corbeille/restauration (réversible),
        // ce droit-ci couvre la purge irréversible (vider la corbeille,
        // "Supprimer définitivement") — voir RoleController::valider() et
        // gestion/roles/form.blade.php pour l'exception "depenses" (pas de
        // corbeille propre, donc ce droit n'a pas de sens pour cette
        // ressource) et les 17 contrôleurs dont les méthodes
        // forceDestroy()/viderCorbeille() vérifient maintenant ce droit au
        // lieu de "delete". Comme tout nouveau droit, les rôles existants en
        // base n'ont pas cette clé dans leur JSON `permissions` : can() la
        // traite donc comme false (désactivée) pour tout le monde sauf
        // "admin" jusqu'à ce qu'un administrateur l'active explicitement.
        'delete_definitif' => 'Supprimer définitivement',
    ];

    /**
     * Une icône Bootstrap Icons par ressource, uniquement pour l'affichage
     * (écran Rôles & permissions, voir gestion/roles/form.blade.php). Reprend
     * EXACTEMENT l'icône déjà utilisée ailleurs dans l'application pour la
     * même ressource (menu de navigation dans resources/views/layouts/
     * gestion.blade.php, ou écran Paramètres pour "audit_logs"/
     * "verrouillage_documents"), pour que le même pictogramme désigne
     * toujours la même chose partout. Ancienne version de cette constante :
     * des classes "heroicon-o-*" héritées de la version Filament du projet,
     * jamais utilisées par les vues Blade actuelles (confirmé : aucune
     * référence à ICONES ailleurs dans le code avant ce changement).
     */
    public const ICONES = [
        'documents' => 'bi-file-earmark-text-fill',
        'sessions_deliberation' => 'bi-clipboard2-check-fill',
        'sessions_releves' => 'bi-journal-text',
        'pv_soutenances' => 'bi-mortarboard-fill',
        'reunions' => 'bi-people-fill',
        'etudiants' => 'bi-person-vcard-fill',
        'etats_financiers' => 'bi-bar-chart-line-fill',
        'recettes' => 'bi-cash-coin',
        'depenses' => 'bi-credit-card-2-front-fill',
        'listes_finances_etudiants' => 'bi-people-fill',
        'contrats' => 'bi-vector-pen',
        'types_documents' => 'bi-tags-fill',
        'filieres' => 'bi-diagram-3-fill',
        'niveaux' => 'bi-bar-chart-steps',
        'annees_academiques' => 'bi-calendar-range-fill',
        'grades' => 'bi-award-fill',
        'champs_supplementaires' => 'bi-file-earmark-plus-fill',
        'types_pieces_etudiants' => 'bi-folder2-open',
        'types_depenses' => 'bi-credit-card-2-front-fill',
        'types_contrats' => 'bi-vector-pen',
        'personnel' => 'bi-person-badge-fill',
        'enseignants' => 'bi-easel2-fill',
        'types_pieces_personnel' => 'bi-folder2-open',
        'types_pieces_enseignant' => 'bi-folder2-open',
        'statistiques_ingridd' => 'bi-graph-up-arrow',
        'rapports_ingridd' => 'bi-file-earmark-bar-graph-fill',
        'canevas_memoires' => 'bi-journal-richtext',
        'curricula' => 'bi-signpost-split-fill',
        'syllabus' => 'bi-book-half',
        'conseil_scientifique' => 'bi-flask-fill',
        'conseil_etablissement' => 'bi-bank2',
        'types_fiches_renseignement' => 'bi-folder2-open',
        'fiches_renseignement' => 'bi-file-earmark-text',
        'dossier_ingridd' => 'bi-archive-fill',
        'cahiers_pedagogiques' => 'bi-journal-bookmark-fill',
        'types_autres_documents' => 'bi-folder2-open',
        'autres_documents' => 'bi-files',
        'sessions_soutenance' => 'bi-calendar2-range-fill',
        'classement_mesri' => 'bi-list-ol',
        'certificats_salubrite' => 'bi-droplet-fill',
        'visas_publicite' => 'bi-megaphone-fill',
        'assurances' => 'bi-shield-check',
        'ost' => 'bi-heart-pulse-fill',
        'courriers_arrivee' => 'bi-inbox-fill',
        'courriers_depart' => 'bi-send-fill',
        'notes_information' => 'bi-info-circle-fill',
        'sorties_etude' => 'bi-signpost-2-fill',
        'bilans_cours_soir' => 'bi-moon-stars-fill',
        'candidats_bts' => 'bi-person-badge-fill',
        'attestations' => 'bi-patch-check-fill',
        'listes_etudiants' => 'bi-people-fill',
        'conges' => 'bi-calendar2-x',
        'releves_bancaires' => 'bi-bank',
        'dossier_impots' => 'bi-receipt',
        'types_conges' => 'bi-calendar2-x',
        'audit_logs' => 'bi-clock-history',
        'verrouillage_documents' => 'bi-lock',
        'alertes_rh' => 'bi-exclamation-diamond-fill',
    ];

    /** Cache mémoire (durée d'une requête) pour éviter une requête SQL répétée par ressource/action. */
    protected static array $cache = [];

    /**
     * Bascule utilisée UNIQUEMENT par App\Console\Commands\PurgerCorbeilles
     * (tâche planifiée) : chaque contrôleur vérifie déjà ce droit dans SON
     * CONSTRUCTEUR (abort_unless(ResourceAccess::can(...), 403), voir
     * __construct() de chacun) — donc même purgerAnciennes(), qui ne doit
     * JAMAIS être soumise à ce contrôle (voir le docblock de
     * PurgerCorbeilles, "aucun utilisateur authentifié dans ce contexte"),
     * déclenche quand même cette vérification dès que
     * app(XxxController::class) instancie le contrôleur, avant même
     * d'appeler purgerAnciennes(). Plutôt que de retirer ce contrôle des 17
     * constructeurs (risque de régression sur leurs actions HTTP normales,
     * déjà couvertes par leurs propres tests), cette bascule fait répondre
     * can() "oui" sans condition, strictement pendant l'appel englobé par
     * pendantTachePlanifiee() ci-dessous. Elle n'affecte PAS Auth::user() :
     * App\Models\Concerns\Auditable continue donc de journaliser ces
     * suppressions sans utilisateur (user_id/user_name null), comme prévu.
     */
    protected static bool $viaTachePlanifiee = false;

    /** @param callable(): mixed $callback */
    public static function pendantTachePlanifiee(callable $callback): mixed
    {
        $precedent = self::$viaTachePlanifiee;
        self::$viaTachePlanifiee = true;

        try {
            return $callback();
        } finally {
            self::$viaTachePlanifiee = $precedent;
        }
    }

    public static function can(string $resourceKey, string $action): bool
    {
        if (self::$viaTachePlanifiee) {
            return true;
        }

        $user = Auth::user();

        if (! $user) {
            return false;
        }

        // Garde-fou : le rôle "admin" a toujours tous les droits, même si sa
        // ligne en base a été mal modifiée ou effacée par erreur.
        if ($user->role === User::ROLE_ADMIN) {
            return true;
        }

        $permissions = self::permissionsPourRole($user->role);

        return (bool) ($permissions[$resourceKey][$action] ?? false);
    }

    /**
     * Vrai dès qu'AU MOINS UN droit est accordé, sur N'IMPORTE QUELLE
     * ressource, pour ce rôle — utilisé par App\Http\Controllers\
     * DashboardController pour repérer un compte "agent dossier
     * uniquement" (demande explicite du client, "pour les agents qui
     * n'auront pas d'autre tâche à faire sur la plateforme") : un rôle créé
     * uniquement pour qu'un membre du personnel puisse se connecter et
     * gérer SON PROPRE dossier (voir App\Http\Controllers\
     * MonDossierPersonnelController, qui ne passe JAMAIS par cette classe —
     * un dossier personnel n'exige aucun droit ResourceAccess) n'a
     * normalement aucune ligne à "true" dans sa matrice, contrairement à un
     * rôle "secrétariat"/"chargée de cours" qui, lui, garde un tableau de
     * bord complet. Jamais appelée pour "admin" (toujours tous les droits,
     * voir can() ci-dessus) : à l'appelant de l'exclure en amont si
     * nécessaire.
     */
    public static function roleADesDroits(string $slug): bool
    {
        foreach (self::permissionsPourRole($slug) as $actions) {
            if (in_array(true, $actions, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vrai si le rôle `$slug` a le droit `$action` sur la ressource
     * `$resource` — utilisée par App\Support\AlerteDossierRh pour savoir
     * quels rôles reçoivent les alertes "dossier RH incomplet" (ressource
     * "alertes_rh", droit "view" uniquement, voir RESSOURCES ci-dessus).
     * Contrairement à can(), ne consulte PAS l'utilisateur connecté : prend
     * directement un slug de rôle en paramètre, pour pouvoir être testée
     * pour N'IMPORTE QUEL utilisateur (pas seulement celui actuellement
     * authentifié) lors d'un parcours de tous les comptes.
     */
    public static function roleAUnDroit(string $slug, string $resource, string $action): bool
    {
        return (bool) (self::permissionsPourRole($slug)[$resource][$action] ?? false);
    }

    /** @return array<string, array<string, bool>> */
    protected static function permissionsPourRole(string $slug): array
    {
        if (! array_key_exists($slug, self::$cache)) {
            self::$cache[$slug] = Role::query()->where('slug', $slug)->value('permissions') ?? [];
        }

        return self::$cache[$slug];
    }

    /**
     * Vide le cache mémoire de permissionsPourRole() — UNIQUEMENT pour les
     * tests (appelé depuis Tests\TestCase::setUp()). Ce cache est sain en
     * production : il vit pour la durée d'une seule requête HTTP (chaque
     * requête PHP-FPM démarre avec un self::$cache vide), donc jamais périmé
     * par une modification de rôle faite entre deux requêtes. Mais les
     * tests PHPUnit s'exécutent tous dans UN SEUL processus PHP : sans ce
     * reset, un rôle recréé avec le même `slug` dans un test suivant (
     * RefreshDatabase vide la table `roles` entre les tests, mais pas ce
     * cache mémoire statique) hériterait des permissions mises en cache par
     * un test précédent ayant utilisé le même slug — bug constaté avec le
     * slug "rh" réutilisé à la fois par PersonnelControllerTest et
     * EnseignantControllerTest (permissions différentes, même slug).
     */
    public static function reinitialiserCache(): void
    {
        self::$cache = [];
    }
}
