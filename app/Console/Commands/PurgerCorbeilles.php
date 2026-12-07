<?php

namespace App\Console\Commands;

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
use App\Http\Controllers\EtudiantController;
use App\Http\Controllers\ImpotDocumentController;
use App\Http\Controllers\ListeFinanceEtudiantController;
use App\Http\Controllers\NoteInformationController;
use App\Http\Controllers\OstController;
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
use App\Http\Controllers\TypeContratController;
use App\Http\Controllers\TypeCongeController;
use App\Http\Controllers\TypeDepenseController;
use App\Http\Controllers\TypeAutreDocumentController;
use App\Http\Controllers\TypeDocumentController;
use App\Http\Controllers\TypeFicheRenseignementController;
use App\Http\Controllers\TypePieceEnseignantController;
use App\Http\Controllers\TypePieceEtudiantController;
use App\Http\Controllers\TypePiecePersonnelController;
use App\Http\Controllers\VisaPubliciteController;
use App\Models\Parametre;
use App\Models\User;
use App\Notifications\PurgeCorbeillesNotification;
use App\Support\ResourceAccess;
use Illuminate\Console\Command;

/**
 * Purge automatique de la corbeille — demande explicite du client, réglable
 * (nombre de jours, désactivée par défaut) depuis Administration >
 * Paramètres > Corbeilles (voir App\Models\Parametre::$purge_corbeille_jours
 * et sa migration). Planifiée quotidiennement (voir routes/console.php).
 *
 * VOLONTAIREMENT une commande dédiée plutôt que le trait natif Prunable de
 * Laravel (déjà utilisé par App\Models\AuditLog, voir sa méthode
 * prunable()) : Prunable se contente d'un forceDelete() automatique par
 * modèle, ce qui laisserait orphelins les documents attachés (relation
 * `fichiers`) de la plupart des ressources de ce tableau — exactement le
 * même problème de "cascade incohérente" déjà signalé par le client pour la
 * mise à la corbeille, qu'il ne faut pas réintroduire ici. Chaque ressource
 * ci-dessous délègue donc à sa propre méthode purgerAnciennes($jours),
 * ajoutée À CÔTÉ de la méthode viderCorbeille() déjà existante dans son
 * contrôleur (voir leurs docblocks) : MÊME logique de cascade/garde-fou,
 * simplement filtrée par ancienneté (`deleted_at < now()->subDays($jours)`)
 * au lieu de "tout ce qui est à la corbeille" — pour que "Vider la
 * corbeille" (manuel) et la purge automatique restent strictement
 * cohérents entre eux, un seul endroit à modifier si cette logique change
 * un jour pour une ressource donnée.
 *
 * Couvre l'intégralité des écrans à corbeille de la plateforme : Contrats et
 * Dossiers (Recettes) sont purgés TOUTES CATÉGORIES confondues, pas scopés
 * comme le sont leurs boutons "Vider la corbeille" respectifs (voir le
 * docblock de ContratController::purgerAnciennes() et
 * RecetteDossierController::purgerAnciennes()).
 *
 * Aucun utilisateur authentifié dans ce contexte (tâche planifiée) : les
 * méthodes purgerAnciennes() de chaque contrôleur ne doivent donc jamais
 * échouer sur une vérification ResourceAccess ni une redirection, contrairement
 * à viderCorbeille() — cette commande elle-même est le seul point de contrôle
 * (réservée à l'admin via le réglage qui l'active). Chaque contrôleur vérifie
 * pourtant ce droit dans SON CONSTRUCTEUR (pas seulement dans
 * viderCorbeille()), donc app(XxxController::class) suffit à déclencher un
 * abort(403) avant même d'atteindre purgerAnciennes() : voir purger()
 * ci-dessous, qui enveloppe chaque appel dans
 * ResourceAccess::pendantTachePlanifiee() pour neutraliser spécifiquement
 * cette vérification, sans toucher à Auth::user() (App\Models\Concerns\
 * Auditable continue donc de journaliser ces suppressions sans utilisateur).
 */
class PurgerCorbeilles extends Command
{
    protected $signature = 'ingridd:purger-corbeilles';

    protected $description = 'Supprime définitivement les éléments de la corbeille plus anciens que le réglage "Purge automatique" (Administration > Système > Corbeilles (bouton Purge automatique))';

    public function handle(): int
    {
        $jours = Parametre::actuel()->purge_corbeille_jours;

        // Désactivée (réglage vide) : voir le docblock de la migration qui
        // ajoute cette colonne — c'est le réglage par défaut, aucune purge
        // ne doit jamais se déclencher tant que l'administrateur ne l'a pas
        // explicitement activée. Le planificateur (routes/console.php)
        // évite déjà ce cas via ->when(), mais cette commande reste prudente
        // même lancée manuellement (`php artisan ingridd:purger-corbeilles`).
        if ($jours === null) {
            $this->info('Purge automatique désactivée : aucun nombre de jours n\'est renseigné dans Administration > Système > Corbeilles (bouton Purge automatique).');

            return self::SUCCESS;
        }

        try {
            return $this->purger($jours);
        } catch (\Throwable $exception) {
            // Même filet de sécurité que App\Console\Commands\CreerSauvegarde :
            // une exception échappée d'une tâche planifiée se termine
            // silencieusement dans les journaux du planificateur, invisible
            // pour l'administrateur — on journalise explicitement et on
            // retourne un échec propre.
            report($exception);
            $this->error('Erreur inattendue pendant la purge de la corbeille : '.$exception->getMessage());

            return self::FAILURE;
        }
    }

    protected function purger(int $jours): int
    {
        /** @var array<string, callable(): array{supprimes: int, ignores: int}> $appels */
        $appels = [
            'Documents' => fn () => app(DocumentController::class)->purgerAnciennes($jours),
            'Réunions' => fn () => app(ReunionController::class)->purgerAnciennes($jours),
            'PV de soutenance' => fn () => app(PvSoutenanceController::class)->purgerAnciennes($jours),
            // "Sessions de soutenance" — demande explicite du client, voir
            // le docblock de App\Http\Controllers\SessionSoutenanceController.
            'Sessions de soutenance' => fn () => app(SessionSoutenanceController::class)->purgerAnciennes($jours),
            'Dossiers étudiants' => fn () => app(EtudiantController::class)->purgerAnciennes($jours),
            'États financiers' => fn () => app(EtatFinancierController::class)->purgerAnciennes($jours),
            'Recettes — Scolarité' => fn () => app(RecetteScolariteController::class)->purgerAnciennes($jours),
            'Recettes — Dossiers' => fn () => app(RecetteDossierController::class)->purgerAnciennes($jours),
            'Listes de finances étudiants' => fn () => app(ListeFinanceEtudiantController::class)->purgerAnciennes($jours),
            'Sessions de délibération' => fn () => app(SessionDeliberationController::class)->purgerAnciennes($jours),
            'Sessions de relevés' => fn () => app(SessionReleveController::class)->purgerAnciennes($jours),
            'Contrats' => fn () => app(ContratController::class)->purgerAnciennes($jours),
            'Types de pièce étudiant' => fn () => app(TypePieceEtudiantController::class)->purgerAnciennes($jours),
            // BUG CORRIGÉ ICI : ces trois référentiels ("Types de pièce
            // personnel/enseignant", "Types de fiches de renseignement")
            // avaient chacun leur propre corbeille et un bouton "Vider la
            // corbeille" opérationnel, mais n'étaient jamais câblés ici —
            // contrairement à "Types de pièce étudiant" ci-dessus, qui leur
            // est pourtant un MIROIR volontaire (voir leurs docblocks
            // respectifs) — leurs éléments mis à la corbeille n'étaient donc
            // jamais purgés automatiquement. Même correction pour "Types de
            // document divers" (TypeAutreDocumentController), absent lui
            // aussi sans raison documentée.
            'Types de pièce personnel' => fn () => app(TypePiecePersonnelController::class)->purgerAnciennes($jours),
            'Types de pièce enseignant' => fn () => app(TypePieceEnseignantController::class)->purgerAnciennes($jours),
            'Types de fiches de renseignement' => fn () => app(TypeFicheRenseignementController::class)->purgerAnciennes($jours),
            'Types de document divers' => fn () => app(TypeAutreDocumentController::class)->purgerAnciennes($jours),
            'Catégories de dépense' => fn () => app(TypeDepenseController::class)->purgerAnciennes($jours),
            'Catégories de congé' => fn () => app(TypeCongeController::class)->purgerAnciennes($jours),
            'Catégories de contrat' => fn () => app(TypeContratController::class)->purgerAnciennes($jours),
            'Types de document' => fn () => app(TypeDocumentController::class)->purgerAnciennes($jours),
            'Champs supplémentaires' => fn () => app(ChampSupplementaireController::class)->purgerAnciennes($jours),
            'Filières' => fn () => app(ReferentielController::class)->purgerAnciennes('filieres', $jours),
            'Niveaux' => fn () => app(ReferentielController::class)->purgerAnciennes('niveaux', $jours),
            'Années académiques' => fn () => app(ReferentielController::class)->purgerAnciennes('annees-academiques', $jours),
            // "Document INGRIDD" — Curricula (App\Models\Programme, URL
            // propre, voir App\Support\CorbeillesGlobales) ET Syllabus
            // (App\Models\ProgrammeModule, corbeille NESTED par programme,
            // sans URL unique — cette purge planifiée balaie malgré tout
            // TOUS les programmes à la fois, voir SyllabusController::
            // purgerAnciennes()).
            'Curricula' => fn () => app(ProgrammeController::class)->purgerAnciennes($jours),
            'Syllabus' => fn () => app(SyllabusController::class)->purgerAnciennes($jours),
            // Conseil scientifique / Conseil d'établissement — même principe
            // que "Filières"/"Niveaux"/"Années académiques" ci-dessus : un
            // seul contrôleur partagé, purgerAnciennes() prend le slug en
            // premier argument (voir le docblock d'App\Http\Controllers\ConseilController).
            'Conseil scientifique' => fn () => app(ConseilController::class)->purgerAnciennes('scientifique', $jours),
            "Conseil d'établissement" => fn () => app(ConseilController::class)->purgerAnciennes('etablissement', $jours),
            // Dossier INGRIDD / Cahier pédagogique — demande explicite du
            // client, voir le docblock de leurs contrôleurs respectifs.
            // "Fiches de renseignement" (les cases) n'a pas de purgerAnciennes() :
            // table sans SoftDeletes (voir App\Http\Controllers\
            // FicheRenseignementController) — ne pas confondre avec "Types de
            // fiches de renseignement" (son référentiel), câblé plus haut
            // avec "Types de pièce (enseignant)"/"Types de pièce (personnel)".
            'Dossier INGRIDD' => fn () => app(DossierIngriddController::class)->purgerAnciennes($jours),
            'Cahier pédagogique' => fn () => app(CahierPedagogiqueController::class)->purgerAnciennes($jours),
            // Cinq nouveaux menus "annuels" façon États financiers — demande
            // explicite du client, voir le docblock de
            // App\Http\Controllers\ClassementMesriController et consorts.
            // MÊME PRINCIPE que "États financiers" plus haut (un seul
            // fichier par enregistrement, sauf OST qui en a deux).
            'Classement du MESRI' => fn () => app(ClassementMesriController::class)->purgerAnciennes($jours),
            'Certificat de salubrité' => fn () => app(CertificatSalubriteController::class)->purgerAnciennes($jours),
            'Visa de publicité' => fn () => app(VisaPubliciteController::class)->purgerAnciennes($jours),
            'Assurances' => fn () => app(AssuranceController::class)->purgerAnciennes($jours),
            'OST' => fn () => app(OstController::class)->purgerAnciennes($jours),
            // Gestion des courriers (arrivée/départ) et des notes
            // d'information — demande explicite du client, voir le docblock
            // d'App\Http\Controllers\CourrierArriveeController et consorts.
            // Remplace les anciens appels (retirés) aux méthodes génériques
            // de documents pour les codes TypeDocument COURRIER/
            // NOTE_INFORMATION, devenues sans objet pour ce nouveau registre
            // dédié (qui n'a plus de document du tout).
            'Courrier — Arrivée' => fn () => app(CourrierArriveeController::class)->purgerAnciennes($jours),
            'Courrier — Départ' => fn () => app(CourrierDepartController::class)->purgerAnciennes($jours),
            "Notes d'information" => fn () => app(NoteInformationController::class)->purgerAnciennes($jours),
            // Sortie d'étude — demande explicite du client ("ajoute un menu
            // pour les sorties d'étude"), EXACT MIROIR de "Classement du
            // MESRI" ci-dessus (voir le docblock
            // d'App\Http\Controllers\SortieEtudeController).
            "Sortie d'étude" => fn () => app(SortieEtudeController::class)->purgerAnciennes($jours),
            // Attestations (demande explicite du client, voir le docblock
            // d'App\Http\Controllers\AttestationController) — EXACT MIROIR
            // de "Sortie d'étude" ci-dessus.
            'Attestations' => fn () => app(AttestationController::class)->purgerAnciennes($jours),
            // Bilan des cours du soir (renommé depuis "en ligne") /
            // Candidats BTS — audit du menu "Tous les documents", EXACT
            // MIROIR de "Sortie d'étude" ci-dessus.
            'Bilan des cours du soir' => fn () => app(BilanCoursSoirController::class)->purgerAnciennes($jours),
            'Candidats BTS' => fn () => app(CandidatBtsController::class)->purgerAnciennes($jours),
            // Comptabilité (07/12/2026).
            'Relevés bancaires' => fn () => app(ReleveBancaireController::class)->purgerAnciennes($jours),
            'Dossier impôts' => fn () => app(ImpotDocumentController::class)->purgerAnciennes($jours),
            // Ajouts du 07/12/2026 (vérification complète des corbeilles).
            'Dossiers personnel' => fn () => app(\App\Http\Controllers\PersonnelController::class)->purgerAnciennes($jours),
            'Dossiers enseignants' => fn () => app(\App\Http\Controllers\EnseignantController::class)->purgerAnciennes($jours),
            'Grades' => fn () => app(ReferentielController::class)->purgerAnciennes('grades', $jours),
        ];

        $supprimesTotal = 0;
        $ignoresTotal = 0;

        foreach ($appels as $libelle => $appel) {
            // Voir le docblock de la classe : app(XxxController::class)
            // déclenche à lui seul le abort_unless(ResourceAccess::can(...))
            // du constructeur du contrôleur, avant même d'atteindre
            // purgerAnciennes() — pendantTachePlanifiee() neutralise
            // uniquement cette vérification pour la durée de cet appel.
            $resultat = ResourceAccess::pendantTachePlanifiee($appel);

            if ($resultat['supprimes'] > 0 || $resultat['ignores'] > 0) {
                $this->info("{$libelle} : {$resultat['supprimes']} supprimé(s), {$resultat['ignores']} ignoré(s).");
            }

            $supprimesTotal += $resultat['supprimes'];
            $ignoresTotal += $resultat['ignores'];
        }

        if ($supprimesTotal === 0) {
            $this->info("Rien à purger (aucun élément de la corbeille n'a plus de {$jours} jour(s)).");

            return self::SUCCESS;
        }

        $this->info("Purge terminée : {$supprimesTotal} élément(s) supprimé(s) définitivement, {$ignoresTotal} ignoré(s).");

        $this->notifierAdmins($supprimesTotal, $ignoresTotal, $jours);

        return self::SUCCESS;
    }

    /**
     * Prévient chaque administrateur — SANS garde-fou de déduplication
     * (voir le docblock de App\Notifications\PurgeCorbeillesNotification) :
     * contrairement à une alerte persistante, chaque purge est un événement
     * distinct qui mérite sa propre notification.
     */
    protected function notifierAdmins(int $supprimesTotal, int $ignoresTotal, int $jours): void
    {
        $description = "{$supprimesTotal} élément(s) de la corbeille, âgé(s) de plus de {$jours} jour(s), ont été supprimés définitivement.";

        if ($ignoresTotal > 0) {
            $description .= " {$ignoresTotal} élément(s) ignoré(s) car encore utilisé(s) ailleurs dans l'application.";
        }

        User::query()->where('role', User::ROLE_ADMIN)->get()->each(
            fn (User $admin) => $admin->notify(new PurgeCorbeillesNotification($description))
        );
    }
}
