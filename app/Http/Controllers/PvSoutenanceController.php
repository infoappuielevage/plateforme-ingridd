<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListeTriable;
use App\Http\Controllers\Concerns\VerifieVerrouillage;
use App\Models\ChampSupplementaire;
use App\Models\Document;
use App\Models\Filiere;
use App\Models\Parametre;
use App\Models\PvSoutenance;
use App\Models\PvSoutenanceFichier;
use App\Models\SessionSoutenance;
use App\Models\TypeDocument;
use App\Support\FichiersExcel;
use App\Support\ResourceAccess;
use App\Support\TypesFichiers;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gestion des PV de soutenance — structure dédiée (demande explicite du
 * client, à partir d'un exemple de registre papier), en remplacement du
 * simple "un document = un fichier" utilisé jusqu'ici pour le type
 * PV_SOUTENANCE. Voir le docblock de la migration
 * 2026_10_04_000001_create_pv_soutenances_table.php pour le contexte complet.
 *
 * Contrairement à SessionDeliberationController/SessionReleveController (un
 * enregistrement = une filière entière pour une session), un enregistrement
 * ici concerne UN SEUL étudiant : pas de pré-check de combinaison en amont
 * (comme pour sessions_deliberation), les deux contraintes d'unicité
 * (numero_ordre_registre par niveau, numero_pv globalement) sont validées
 * directement via Rule::unique() dans valider() ci-dessous.
 *
 * Chaque fichier réellement déposé (diplôme, image du registre, champ
 * supplémentaire) reste un vrai App\Models\Document, rattaché à une "case"
 * (App\Models\PvSoutenanceFichier) — même principe que pour le PV de
 * délibération/le Relevé de notes.
 *
 * Import Excel groupé (formulaireImport()/modeleImport()/import()) — demande
 * explicite du client pour saisir d'un coup toute la liste d'une session de
 * soutenances plutôt qu'un par un via create()/store(), les fichiers restant
 * ensuite à déposer case par case comme d'habitude. Voir le docblock
 * d'import() pour le détail (notamment "N° PV" comme clé de création/mise à
 * jour, MÊME PRINCIPE que EtudiantController::import() avec le matricule).
 */
class PvSoutenanceController extends Controller
{
    use ListeTriable, VerifieVerrouillage;

    /** Jamais SVG (format texte pouvant contenir du JavaScript) — même liste et même raisonnement que ProfilController::TYPES_AVATAR_ACCEPTES. */
    protected const TYPES_PHOTO_ACCEPTES = ['image/png', 'image/jpeg', 'image/webp'];

    public function __construct()
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'view'), 403);
    }

    public function index(Request $request): View
    {
        $corbeille = $request->boolean('corbeille');

        $pvSoutenances = $this->requeteListe($request, $corbeille)->paginate(\App\Support\ParPage::valeur(8))->withQueryString();

        // [clé, direction] résolus SANS requête (voir ListeTriable) pour que
        // la vue marque la colonne active dans l'en-tête — même principe que
        // niveauActif ci-dessous.
        [$triActuel, $directionActuelle] = $this->resoudreTri($request, $this->colonnesTriables(), 'date_soutenance', 'desc');

        return view('gestion.pv-soutenances.index', [
            'pvSoutenances' => $pvSoutenances,
            'corbeille' => $corbeille,
            // Ignore les filtres actifs (onglet niveau, recherche...) —
            // "Vider la corbeille" agit toujours sur TOUS les PV corbeillés,
            // jamais seulement ceux affichés à l'écran (voir viderCorbeille()).
            'corbeillePeutEtreVidee' => $corbeille && PvSoutenance::onlyTrashed()->exists(),
            'filieres' => Filiere::query()->orderBy('ordre')->get(),
            // Filtre "Session de soutenance" (voir requeteListe() ci-dessous)
            // — demande explicite du client ("revoir les filtre et
            // recherche afin qu'on puissent filter en fonction des periode,
            // session, etc."), le choix d'une session filtre indirectement
            // par période puisque chaque session porte sa propre période.
            'sessionsSoutenance' => SessionSoutenance::query()->orderByDesc('date_debut')->get(),
            'onglets' => ['tous' => 'Tous'] + PvSoutenance::NIVEAUX,
            'niveauActif' => $this->ongletNiveauValide($request),
            'triActuel' => $triActuel,
            'directionActuelle' => $directionActuelle,
            'anneesSoutenance' => PvSoutenance::query()->whereNotNull('date_soutenance')->pluck('date_soutenance')
                ->map(fn ($d) => (int) $d->format('Y'))->unique()->sortDesc()->values(),
            'aSuivre' => $corbeille ? [] : $this->chiffresASuivre($request),
        ]);
    }

    /**
     * Raccourcis « À suivre » de la liste (08/12/2026) : nombre de PV de
     * l'onglet de niveau en cours dans chaque situation à traiter, avec les
     * filtres qui les affichent.
     *
     * @return array<int, array{0: string, 1: string, 2: int, 3: array<string, string>}>
     */
    protected function chiffresASuivre(Request $request): array
    {
        $niveau = $this->ongletNiveauValide($request);
        $base = fn () => PvSoutenance::query()->when($niveau !== 'tous', fn ($q) => $q->where('niveau', $niveau));

        return [
            ['bi-mortarboard', 'Diplômes à remettre', $base()->where('decision_jury', PvSoutenance::DECISION_ADMIS)->whereNull('diplome_date_retrait')->count(), ['decision' => PvSoutenance::DECISION_ADMIS, 'diplome_retrait' => 'non_retire']],
            ['bi-award', 'Attestations à remettre', $base()->where('decision_jury', PvSoutenance::DECISION_ADMIS)->whereNull('attestation_succes_date_retrait')->count(), ['decision' => PvSoutenance::DECISION_ADMIS, 'attestation_retrait' => 'non_retire']],
            ['bi-folder-x', 'Documents incomplets', $base()->whereHas('fichiers', fn ($f) => $f->whereNull('document_id'))->count(), ['documents' => 'incomplets']],
            ['bi-person-x', 'Sans dossier étudiant', $base()->whereNull('etudiant_id')->count(), ['dossier' => 'non_rattache']],
        ];
    }

    /**
     * Export Excel (.xlsx) de la liste — demandé par le client, respecte
     * EXACTEMENT les mêmes filtres que l'écran (voir requeteListe()
     * ci-dessous, partagée avec index()), simplement sans pagination.
     */
    public function export(Request $request): StreamedResponse
    {
        $corbeille = $request->boolean('corbeille');
        $pvSoutenances = $this->requeteListe($request, $corbeille)->get();

        $lignes = $pvSoutenances->map(fn (PvSoutenance $pv) => [
            $pv->numero_pv,
            $pv->nom,
            $pv->prenoms,
            $pv->niveauLibelle(),
            $pv->filiere?->libelle,
            $pv->date_soutenance?->format('d/m/Y'),
            $pv->decisionLibelle(),
            $pv->mention ? $pv->mentionLibelle() : null,
            $pv->estDiplomeRetire() ? 'Retiré le '.$pv->diplome_date_retrait->format('d/m/Y') : 'Non retiré',
            $pv->estAttestationSuccesRetiree() ? 'Retirée le '.$pv->attestation_succes_date_retrait->format('d/m/Y') : 'Non retirée',
        ]);

        return FichiersExcel::exporter(
            'pv-soutenances-'.now()->format('Y-m-d').'.xlsx',
            ['N° PV', 'Nom', 'Prénoms', 'Niveau', 'Filière', 'Date de soutenance', 'Décision', 'Mention', 'Diplôme', 'Attestation de succès'],
            $lignes
        );
    }

    /**
     * Statistiques de soutenance — demande explicite du client ("il faudrait
     * aussi prévoir un onglet ou bouton pour qu'on puisse avoir les
     * statistiques de soutenance"). Porte sur TOUS les PV de soutenance non
     * corbeillés (aucun filtre de niveau/filière — une vue d'ensemble), voir
     * le bouton "Statistiques" sur resources/views/gestion/pv-soutenances/
     * index.blade.php.
     *
     * Chaque bloc est une simple agrégation SQL (groupBy + count), sans
     * modèle ni table dédiés — ces chiffres sont entièrement dérivés des
     * colonnes déjà existantes sur `pv_soutenances` (niveau, mention,
     * decision_jury, structure_stage, president_jury, nationalite,
     * diplome_date_retrait), aucune donnée supplémentaire à saisir.
     */
    public function statistiques(): View
    {
        $base = PvSoutenance::query();

        $total = $base->clone()->count();

        $parNiveau = $base->clone()
            ->selectRaw('niveau, count(*) as total')
            ->groupBy('niveau')
            ->pluck('total', 'niveau');

        $parMention = $base->clone()
            ->selectRaw('mention, count(*) as total')
            ->groupBy('mention')
            ->pluck('total', 'mention');

        // "Diplômés" = décision du jury "Admis" — demande explicite du
        // client ("statistique des diplômés par nationalité"), une
        // soutenance "Ajourné" n'aboutit pas à un diplôme.
        $diplomesParNationalite = $base->clone()
            ->where('decision_jury', PvSoutenance::DECISION_ADMIS)
            ->whereNotNull('nationalite')
            ->selectRaw('nationalite, count(*) as total')
            ->groupBy('nationalite')
            ->orderByDesc('total')
            ->pluck('total', 'nationalite');

        $structuresStage = $base->clone()
            ->whereNotNull('structure_stage')
            ->where('structure_stage', '!=', '')
            ->selectRaw('structure_stage, count(*) as total')
            ->groupBy('structure_stage')
            ->orderByDesc('total')
            ->pluck('total', 'structure_stage');

        // "Nombre de fois où le même président du jury est intervenu" —
        // demande explicite du client. `president_jury` est un simple champ
        // texte (pas un référentiel dédié) : deux saisies légèrement
        // différentes pour la même personne compteraient comme deux
        // présidents distincts — limite connue, signalée au client plutôt
        // que masquée.
        $jurysPresidents = $base->clone()
            ->selectRaw('president_jury, count(*) as total')
            ->groupBy('president_jury')
            ->orderByDesc('total')
            ->pluck('total', 'president_jury');

        $diplomesRetiresParNiveau = $base->clone()
            ->whereNotNull('diplome_date_retrait')
            ->selectRaw('niveau, count(*) as total')
            ->groupBy('niveau')
            ->pluck('total', 'niveau');

        // ACTUALISATION (demande explicite du client, "actualise les
        // statitistique des soutenance et permet qu'on ait une idée du
        // nombre de diplomer par niveau et tout ce qui pourrais servir a
        // l'avenir") — $parNiveau ci-dessus compte TOUTES les soutenances
        // (admis + ajournés) par niveau ; $diplomesParNiveau ne compte que
        // les admis, EXACT MIROIR de $diplomesParNationalite plus haut mais
        // par niveau plutôt que par nationalité.
        $diplomesParNiveau = $base->clone()
            ->where('decision_jury', PvSoutenance::DECISION_ADMIS)
            ->selectRaw('niveau, count(*) as total')
            ->groupBy('niveau')
            ->pluck('total', 'niveau');

        // Taux de réussite global — simple ratio admis/total, utile pour
        // situer les chiffres ci-dessus sans avoir à les recalculer à la main.
        $nombreDiplomes = $base->clone()->where('decision_jury', PvSoutenance::DECISION_ADMIS)->count();
        $tauxReussite = $total > 0 ? round($nombreDiplomes / $total * 100, 1) : null;

        // Diplômés par filière — EXACT MIROIR de $diplomesParNationalite,
        // utile pour une vue d'ensemble par filière en plus du niveau
        // ci-dessus (demande du client d'intégrer "tout ce qui pourrait
        // servir à l'avenir"). Jointure manuelle plutôt que ->groupBy('filiere_id')
        // suivi d'un ->with('filiere') (impossible après un ->selectRaw()
        // groupé) : un simple tableau id => libellé, chargé une seule fois.
        $libellesFilieres = Filiere::query()->pluck('libelle', 'id');
        $diplomesParFiliere = $base->clone()
            ->where('decision_jury', PvSoutenance::DECISION_ADMIS)
            ->whereNotNull('filiere_id')
            ->selectRaw('filiere_id, count(*) as total')
            ->groupBy('filiere_id')
            ->orderByDesc('total')
            ->pluck('total', 'filiere_id')
            ->mapWithKeys(fn ($nombre, $filiereId) => [$libellesFilieres[$filiereId] ?? '—' => $nombre]);

        // Évolution par année — calculée en PHP plutôt qu'en SQL brut
        // (fonction "YEAR()" non portable entre MySQL et SQLite, voir le
        // docblock d'App\Console\Commands\CreerSauvegarde pour le même souci
        // de portabilité ailleurs dans le projet) : `date_soutenance` est un
        // champ obligatoire (voir valider() plus bas), donc toujours présent.
        $parAnnee = $base->clone()
            ->select('date_soutenance', 'decision_jury')
            ->get()
            ->groupBy(fn (PvSoutenance $pv) => $pv->date_soutenance?->format('Y') ?? 'Année inconnue')
            ->map(fn ($groupe) => [
                'total' => $groupe->count(),
                'diplomes' => $groupe->where('decision_jury', PvSoutenance::DECISION_ADMIS)->count(),
            ])
            ->sortKeys();

        // Attestations de succès retirées par niveau — EXACT MIROIR de
        // $diplomesRetiresParNiveau ci-dessus (même mécanisme de retrait,
        // voir le docblock d'App\Models\PvSoutenance), jamais couvert par
        // les statistiques jusqu'ici.
        $attestationsRetireesParNiveau = $base->clone()
            ->whereNotNull('attestation_succes_date_retrait')
            ->selectRaw('niveau, count(*) as total')
            ->groupBy('niveau')
            ->pluck('total', 'niveau');

        return view('gestion.pv-soutenances.statistiques', [
            'total' => $total,
            'parNiveau' => $parNiveau,
            'parMention' => $parMention,
            'diplomesParNationalite' => $diplomesParNationalite,
            'structuresStage' => $structuresStage,
            'jurysPresidents' => $jurysPresidents,
            'diplomesRetiresParNiveau' => $diplomesRetiresParNiveau,
            'diplomesParNiveau' => $diplomesParNiveau,
            'nombreDiplomes' => $nombreDiplomes,
            'tauxReussite' => $tauxReussite,
            'diplomesParFiliere' => $diplomesParFiliere,
            'parAnnee' => $parAnnee,
            'attestationsRetireesParNiveau' => $attestationsRetireesParNiveau,
        ]);
    }

    /**
     * Formulaire d'import — se contente d'afficher la page, voir import()
     * pour le traitement. La liste des filières est transmise pour le
     * rappel de leurs codes affiché sur la page (demande explicite du
     * client, "importer la liste des étudiants avec toutes les
     * informations") : contrairement à "Niveau"/"Décision"/"Mention" (des
     * constantes PHP fixes, rappelées directement dans le modèle et sur
     * cette page), les codes filière viennent d'un référentiel que
     * l'utilisateur ne connaît pas forcément par cœur.
     */
    public function formulaireImport(): View
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'create'), 403);

        return view('gestion.pv-soutenances.import', [
            'filieres' => Filiere::query()->where('actif', true)->orderBy('ordre')->get(),
        ]);
    }

    /** Modèle .xlsx vide (une ligne d'exemple) à remplir avant import — MÊME ORDRE DE COLONNES que import() ci-dessous. */
    public function modeleImport(): StreamedResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'create'), 403);

        return FichiersExcel::exporter(
            'modele-import-pv-soutenances.xlsx',
            [
                'Niveau (code : '.implode(', ', array_keys(PvSoutenance::NIVEAUX)).')',
                'Date de soutenance (jj/mm/aaaa)',
                "N° d'ordre au registre",
                'Nom',
                'Prénoms',
                'Date de naissance (jj/mm/aaaa)',
                'Lieu de naissance',
                'N° PV',
                'Filière (code)',
                'Thème',
                'Décision du jury (code : '.implode(', ', array_keys(PvSoutenance::DECISIONS)).')',
                'Moyenne (/20)',
                'Mention (code : '.implode(', ', array_keys(PvSoutenance::MENTIONS)).')',
                'Président du jury',
                'Directeur de mémoire',
                'Rapporteur',
                'Maître de stage',
            ],
            [[
                'licence', '15/06/2026', '42', 'Ouédraogo', 'Aïcha', '01/01/2000', 'Ouagadougou',
                'PV-2026-001', 'INFO', 'Étude comparative des systèmes de gestion des archives',
                'admis', '14.5', 'bien', 'Pr. Jean Kaboré', '', '', '',
            ]]
        );
    }

    /**
     * Import groupé depuis un fichier Excel — demande explicite du client
     * ("il faudrait également qu'on puisse importer la liste des étudiants
     * avec toutes les informations à travers un fichier excel, après on
     * pourrait importer les fichiers comme ce qui est déjà en place") :
     * remplace la saisie un par un via create()/store() pour renseigner
     * d'un coup tous les PV d'une session de soutenances, chaque fichier
     * (diplôme, image du registre, champs supplémentaires) restant ensuite
     * à déposer case par case EXACTEMENT comme avant, voir uploaderFichier()
     * ci-dessous (inchangé). La photo de l'étudiant n'est volontairement PAS
     * gérée ici (c'est un fichier image, pas une colonne Excel) : elle reste
     * à ajouter depuis la fiche après coup si besoin.
     *
     * MÊME FORMAT que modeleImport() ci-dessus (17 colonnes dans cet ordre
     * précis, lues par position — voir FichiersExcel::lireLignes()). Chaque
     * ligne est traitée indépendamment (sa propre transaction) : une ligne
     * invalide est signalée et sautée, elle ne fait jamais échouer le reste
     * du fichier.
     *
     * "N° PV" sert de clé naturelle pour décider création/mise à jour (un
     * même numéro de PV désigne toujours le même enregistrement) — réimporter
     * le même fichier après correction d'une erreur met donc simplement à
     * jour les PV déjà créés, sans jamais les dupliquer. Même précaution que
     * EtudiantController::import() pour un numéro qui correspondrait à un PV
     * dans la corbeille : jamais restauré silencieusement, la ligne est
     * signalée pour que l'utilisateur restaure lui-même en connaissance de
     * cause. Un PV mis à jour par cet import garde ses cases/fichiers déjà
     * déposés (aucune case n'est recréée ni supprimée), exactement comme un
     * passage par update() ci-dessus.
     */
    public function import(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'create'), 403);

        $donneesRequete = $request->validate([
            'fichier' => ['required', 'file', \App\Rules\FichierAutorise::pourExtensions(['xlsx', 'xls', 'xlsm', 'ods'])],
        ]);

        return $this->terminerImport($this->traiterImport($donneesRequete['fichier']->getRealPath()));
    }

    /**
     * Aperçu avant import (08/12/2026, même principe que l'import du suivi
     * des étudiants) — étape 1 : le fichier est conservé, l'import est
     * SIMULÉ (tout est annulé à la fin) et le résultat de chaque ligne est
     * affiché ; rien n'est enregistré avant « Confirmer ».
     */
    public function apercuImport(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'create'), 403);

        $donnees = $request->validate([
            'fichier' => ['required', 'file', \App\Rules\FichierAutorise::pourExtensions(['xlsx', 'xls', 'xlsm', 'ods'])],
        ]);

        $disque = \Illuminate\Support\Facades\Storage::disk('local');
        foreach ($disque->files('imports') as $ancien) {
            if (str_starts_with(basename($ancien), 'apercu-pv-') && $disque->lastModified($ancien) < now()->subDay()->getTimestamp()) {
                $disque->delete($ancien);
            }
        }

        $jeton = \Illuminate\Support\Str::random(24);
        $extension = strtolower($donnees['fichier']->getClientOriginalExtension() ?: 'xlsx');
        $disque->putFileAs('imports', $donnees['fichier'], "apercu-pv-{$jeton}.{$extension}");

        try {
            $rapport = $this->traiterImport($disque->path("imports/apercu-pv-{$jeton}.{$extension}"), true);
        } catch (\Throwable $exception) {
            report($exception);
            $disque->delete("imports/apercu-pv-{$jeton}.{$extension}");

            return redirect()->route('gestion.pv-soutenances.import.formulaire')
                ->withErrors(['fichier' => 'Fichier illisible : '.$exception->getMessage()]);
        }

        $disque->put("imports/apercu-pv-{$jeton}.json", json_encode([
            'nom' => $donnees['fichier']->getClientOriginalName(),
            'extension' => $extension,
            'rapport' => $rapport,
        ], JSON_UNESCAPED_UNICODE));

        return redirect()->route('gestion.pv-soutenances.import.apercu', $jeton);
    }

    /** Étape 2 : l'aperçu, ligne par ligne. */
    public function afficherApercuImport(string $jeton): View
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'create'), 403);
        $apercu = $this->apercuImportStocke($jeton);

        return view('gestion.pv-soutenances.import-apercu', [
            'jeton' => $jeton,
            'nomFichier' => $apercu['nom'],
            'rapport' => $apercu['rapport'],
        ]);
    }

    /** Étape 3 : import réel du fichier de l'aperçu. */
    public function confirmerImport(string $jeton): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'create'), 403);
        $apercu = $this->apercuImportStocke($jeton);
        $disque = \Illuminate\Support\Facades\Storage::disk('local');
        $fichier = "imports/apercu-pv-{$jeton}.{$apercu['extension']}";

        try {
            return $this->terminerImport($this->traiterImport($disque->path($fichier)));
        } finally {
            $disque->delete([$fichier, "imports/apercu-pv-{$jeton}.json"]);
        }
    }

    public function annulerImport(string $jeton): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'create'), 403);
        $apercu = $this->apercuImportStocke($jeton);
        \Illuminate\Support\Facades\Storage::disk('local')->delete(["imports/apercu-pv-{$jeton}.{$apercu['extension']}", "imports/apercu-pv-{$jeton}.json"]);

        return redirect()->route('gestion.pv-soutenances.import.formulaire')->with('succes', "Import annulé : rien n'a été enregistré.");
    }

    /** @return array{nom: string, extension: string, rapport: array<string, mixed>} */
    protected function apercuImportStocke(string $jeton): array
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{24}$/', $jeton) === 1, 404);
        $disque = \Illuminate\Support\Facades\Storage::disk('local');

        if (! $disque->exists("imports/apercu-pv-{$jeton}.json")) {
            abort(404, "Cet aperçu n'existe plus (déjà importé, annulé ou expiré) : renvoyez le fichier.");
        }

        return json_decode((string) $disque->get("imports/apercu-pv-{$jeton}.json"), true);
    }

    /** @param  array<string, mixed>  $rapport */
    protected function terminerImport(array $rapport): RedirectResponse
    {
        return redirect()->route('gestion.pv-soutenances.index')->with('resultatImport', [
            'crees' => $rapport['crees'],
            'mis_a_jour' => $rapport['mis_a_jour'],
            'inchanges' => $rapport['inchanges'],
            'rattaches' => $rapport['rattaches'],
            'erreurs' => $rapport['erreurs'],
        ]);
    }

    /**
     * Lit le fichier et importe chaque ligne ; en simulation ($simuler),
     * tout est fait dans une transaction annulée à la fin : l'aperçu montre
     * exactement ce que donnera l'import (doublons dans le fichier compris).
     *
     * @return array{crees: int, mis_a_jour: int, inchanges: int, rattaches: int, erreurs: array<int, string>, lignes: array<int, array<string, mixed>>}
     */
    protected function traiterImport(string $chemin, bool $simuler = false): array
    {
        if ($simuler) {
            DB::beginTransaction();
        }

        try {
            // Colonnes retrouvées par leur nom (ordre libre), sinon par position
            // — voir FichiersExcel::lireLignes() (rendu tolérant le 07/12/2026).
            $lignes = FichiersExcel::lireLignes($chemin, [
                ['Niveau'],
                ['Date de soutenance'],
                ["N° d'ordre au registre", "Numéro d'ordre", "N° d'ordre"],
                ['Nom', 'Noms'],
                ['Prénoms', 'Prénom'],
                ['Date de naissance'],
                ['Lieu de naissance'],
                ['N° PV', 'Numéro PV', 'Numéro du PV'],
                ['Filière', 'Cursus'],
                ['Thème', 'Thème du mémoire'],
                ['Décision du jury', 'Décision'],
                ['Moyenne', 'Moyenne (/20)', 'Note'],
                ['Mention'],
                ['Président du jury', 'Président'],
                ['Directeur de mémoire', 'Directeur'],
                ['Rapporteur'],
                ['Maître de stage'],
            ]);

            $crees = 0;
            $misAJour = 0;
            $inchanges = 0;
            $erreurs = [];
            $lignesRapport = [];
            $noter = function (int $numero, string $resultat, array $donnees, string $detail) use (&$lignesRapport) {
                $lignesRapport[] = [
                    'ligne' => $numero,
                    'resultat' => $resultat,
                    'numero_pv' => $donnees['numero_pv'] ?? null,
                    'nom' => trim(($donnees['nom'] ?? '').' '.($donnees['prenoms'] ?? '')),
                    'niveau' => PvSoutenance::NIVEAUX[$donnees['niveau'] ?? ''] ?? ($donnees['niveau'] ?? null),
                    'detail' => $detail,
                ];
            };

            foreach ($lignes as $numeroLigne => $ligne) {
                [
                    $codeNiveau, $dateSoutenanceBrute, $numeroOrdreRegistre, $nom, $prenoms,
                    $dateNaissanceBrute, $lieuNaissance, $numeroPv, $codeFiliere, $theme,
                    $codeDecision, $moyenneBrute, $codeMention, $presidentJury, $directeurMemoire,
                    $rapporteur, $maitreStage,
                ] = array_pad($ligne, 17, null);

                // Une cellule à l'apparence purement numérique (ex. un numéro
                // d'ordre au registre "42") revient d'Excel comme un entier/
                // flottant PHP plutôt qu'une chaîne (voir PhpOffice\PhpSpreadsheet\
                // Cell::setValue()) — normalisée ici pour chaque champ texte,
                // sans quoi la règle de validation "string" ci-dessous
                // échouerait à tort sur une valeur par ailleurs parfaitement
                // valide. Ramène aussi une cellule vide à null (plutôt que ''),
                // pour que les règles "nullable" des champs optionnels
                // fonctionnent comme attendu.
                $codeNiveau = $this->normaliserTexteImport($codeNiveau);
                $numeroOrdreRegistre = $this->normaliserTexteImport($numeroOrdreRegistre);
                $nom = $this->normaliserTexteImport($nom);
                $prenoms = $this->normaliserTexteImport($prenoms);
                $lieuNaissance = $this->normaliserTexteImport($lieuNaissance);
                $numeroPv = $this->normaliserTexteImport($numeroPv);
                $codeFiliere = $this->normaliserTexteImport($codeFiliere);
                $theme = $this->normaliserTexteImport($theme);
                $codeDecision = $this->normaliserTexteImport($codeDecision);
                $codeMention = $this->normaliserTexteImport($codeMention);
                $presidentJury = $this->normaliserTexteImport($presidentJury);
                $directeurMemoire = $this->normaliserTexteImport($directeurMemoire);
                $rapporteur = $this->normaliserTexteImport($rapporteur);
                $maitreStage = $this->normaliserTexteImport($maitreStage);

                $dateSoutenance = $this->convertirDateImport($dateSoutenanceBrute);
                $dateNaissance = $this->convertirDateImport($dateNaissanceBrute);
                // Un classeur Excel réglé en français utilise la virgule comme
                // séparateur décimal (ex. "14,5") — convertie ici avant
                // validation, sans quoi une moyenne par ailleurs correcte serait
                // signalée à tort comme invalide.
                $moyenne = is_string($moyenneBrute) ? str_replace(',', '.', trim($moyenneBrute)) : $moyenneBrute;

                // "N° PV" dans la corbeille : jamais restauré silencieusement
                // (même précaution que EtudiantController::import() pour le
                // matricule).
                if ($numeroPv && PvSoutenance::onlyTrashed()->where('numero_pv', $numeroPv)->exists()) {
                    $erreurs[] = "Ligne {$numeroLigne} : le N° PV \"{$numeroPv}\" correspond à un PV dans la corbeille — restaurez-le avant de l'importer.";
                    $noter($numeroLigne, 'erreur', ['numero_pv' => $numeroPv, 'nom' => $nom, 'prenoms' => $prenoms, 'niveau' => $codeNiveau], "Ce N° PV est dans la corbeille : restaurez le PV avant de l'importer.");

                    continue;
                }

                $pvExistant = $numeroPv ? PvSoutenance::query()->where('numero_pv', $numeroPv)->first() : null;

                $valide = Validator::make(
                    compact(
                        'codeNiveau', 'dateSoutenance', 'numeroOrdreRegistre', 'nom', 'prenoms',
                        'dateNaissance', 'lieuNaissance', 'numeroPv', 'codeFiliere', 'theme',
                        'codeDecision', 'moyenne', 'codeMention', 'presidentJury', 'directeurMemoire',
                        'rapporteur', 'maitreStage'
                    ),
                    [
                        'codeNiveau' => ['required', Rule::in(array_keys(PvSoutenance::NIVEAUX))],
                        'dateSoutenance' => ['required', 'date'],
                        'numeroOrdreRegistre' => [
                            'required', 'string', 'max:50',
                            Rule::unique('pv_soutenances', 'numero_ordre_registre')
                                ->where(fn ($q) => $q->where('niveau', $codeNiveau))
                                ->ignore($pvExistant?->id),
                        ],
                        'nom' => ['required', 'string', 'max:150'],
                        'prenoms' => ['required', 'string', 'max:150'],
                        'dateNaissance' => ['required', 'date'],
                        'lieuNaissance' => ['required', 'string', 'max:150'],
                        'numeroPv' => ['required', 'string', 'max:50'],
                        'codeFiliere' => ['required', 'string', Rule::exists('filieres', 'code')],
                        'theme' => ['required', 'string', 'max:2000'],
                        'codeDecision' => ['required', Rule::in(array_keys(PvSoutenance::DECISIONS))],
                        'moyenne' => ['required', 'numeric', 'between:0,20'],
                        'codeMention' => ['required', Rule::in(array_keys(PvSoutenance::MENTIONS))],
                        'presidentJury' => ['required', 'string', 'max:150'],
                        'directeurMemoire' => ['nullable', 'string', 'max:150'],
                        'rapporteur' => ['nullable', 'string', 'max:150'],
                        'maitreStage' => ['nullable', 'string', 'max:150'],
                    ],
                    [
                        'codeNiveau.in' => 'Niveau inconnu — valeurs acceptées : '.implode(', ', array_keys(PvSoutenance::NIVEAUX)).'.',
                        'dateSoutenance.date' => 'Date de soutenance invalide — utilisez le format jj/mm/aaaa.',
                        'dateNaissance.date' => 'Date de naissance invalide — utilisez le format jj/mm/aaaa.',
                        'numeroOrdreRegistre.unique' => 'Ce numéro d\'ordre au registre est déjà utilisé pour ce niveau.',
                        'codeFiliere.exists' => 'Le code filière indiqué n\'existe pas dans le référentiel (Référentiels > Filières).',
                        'codeDecision.in' => 'Décision du jury inconnue — valeurs acceptées : '.implode(', ', array_keys(PvSoutenance::DECISIONS)).'.',
                        'codeMention.in' => 'Mention inconnue — valeurs acceptées : '.implode(', ', array_keys(PvSoutenance::MENTIONS)).'.',
                    ]
                );

                if ($valide->fails()) {
                    $erreurs[] = "Ligne {$numeroLigne} : ".$valide->errors()->first();
                    $noter($numeroLigne, 'erreur', ['numero_pv' => $numeroPv, 'nom' => $nom, 'prenoms' => $prenoms, 'niveau' => $codeNiveau], $valide->errors()->first());

                    continue;
                }

                $filiere = Filiere::where('code', $codeFiliere)->first();

                $donnees = [
                    'niveau' => $codeNiveau,
                    'date_soutenance' => $dateSoutenance,
                    'numero_ordre_registre' => $numeroOrdreRegistre,
                    'nom' => $nom,
                    'prenoms' => $prenoms,
                    'date_naissance' => $dateNaissance,
                    'lieu_naissance' => $lieuNaissance,
                    'numero_pv' => $numeroPv,
                    'filiere_id' => $filiere->id,
                    'theme' => $theme,
                    'decision_jury' => $codeDecision,
                    'moyenne' => $moyenne,
                    'mention' => $codeMention,
                    'president_jury' => $presidentJury,
                    'directeur_memoire' => $directeurMemoire ?: null,
                    'rapporteur' => $rapporteur ?: null,
                    'maitre_stage' => $maitreStage ?: null,
                ];

                try {
                    $changements = $pvExistant ? $this->champsModifies($pvExistant, $donnees) : [];

                    if ($pvExistant && $changements === []) {
                        $inchanges++;
                        $noter($numeroLigne, 'inchange', $donnees, 'Déjà à jour, rien ne change.');

                        continue;
                    }

                    DB::transaction(function () use ($donnees, $pvExistant, &$crees, &$misAJour) {
                        if ($pvExistant) {
                            $pvExistant->update($donnees);
                            $misAJour++;
                        } else {
                            $donnees['created_by'] = Auth::id();
                            $nouveauPv = PvSoutenance::create($donnees);
                            $this->creerCasesVides($nouveauPv);
                            $crees++;
                        }
                    });

                    $noter($numeroLigne, $pvExistant ? 'mis_a_jour' : 'nouveau', $donnees, $pvExistant
                        ? 'Modifié : '.implode(' ; ', $changements).'.'
                        : 'Nouveau PV : '.$filiere->code.', '.(PvSoutenance::DECISIONS[$codeDecision] ?? $codeDecision).', '
                            .number_format((float) $moyenne, 2, ',', '').'/20, '.(PvSoutenance::MENTIONS[$codeMention] ?? $codeMention)
                            .', soutenu le '.\Illuminate\Support\Carbon::parse($dateSoutenance)->format('d/m/Y').'.');
                } catch (\Throwable $exception) {
                    report($exception);
                    $erreurs[] = "Ligne {$numeroLigne} : erreur inattendue — voir les journaux du serveur.";
                    $noter($numeroLigne, 'erreur', ['numero_pv' => $numeroPv, 'nom' => $nom, 'prenoms' => $prenoms, 'niveau' => $codeNiveau], 'Erreur inattendue — voir les journaux du serveur.');
                }
            }

            // PV nouvellement créés : rattachés aux dossiers étudiants quand
            // la correspondance est certaine (même règle que partout ailleurs).
            $rattaches = $crees > 0 ? \App\Support\Etudiants\Rattachement::tout()['pv'] : 0;
        } finally {
            if ($simuler) {
                DB::rollBack();
            }
        }

        return [
            'crees' => $crees,
            'mis_a_jour' => $misAJour,
            'inchanges' => $inchanges,
            'rattaches' => $rattaches,
            'erreurs' => $erreurs,
            'lignes' => $lignesRapport,
        ];
    }

    /**
     * Champs qu'une ligne d'import changerait sur un PV existant, avec
     * l'ancienne et la nouvelle valeur (affichés dans l'aperçu).
     *
     * @param  array<string, mixed>  $donnees
     * @return array<int, string>
     */
    protected function champsModifies(PvSoutenance $pv, array $donnees): array
    {
        $libelles = [
            'niveau' => 'niveau', 'date_soutenance' => 'date de soutenance', 'numero_ordre_registre' => "n° d'ordre",
            'nom' => 'nom', 'prenoms' => 'prénoms', 'date_naissance' => 'date de naissance', 'lieu_naissance' => 'lieu de naissance',
            'filiere_id' => 'filière', 'theme' => 'thème', 'decision_jury' => 'décision', 'moyenne' => 'moyenne', 'mention' => 'mention',
            'president_jury' => 'président du jury', 'directeur_memoire' => 'directeur de mémoire', 'rapporteur' => 'rapporteur', 'maitre_stage' => 'maître de stage',
        ];
        $changements = [];

        foreach ($libelles as $champ => $libelle) {
            if (! array_key_exists($champ, $donnees)) {
                continue;
            }

            $avant = $pv->{$champ};
            $apres = $donnees[$champ];

            $avantTexte = match (true) {
                $avant instanceof \DateTimeInterface => $avant->format('Y-m-d'),
                $champ === 'moyenne' => $avant === null ? null : number_format((float) $avant, 2, '.', ''),
                default => $avant === null || $avant === '' ? null : trim((string) $avant),
            };
            $apresTexte = $champ === 'moyenne'
                ? number_format((float) $apres, 2, '.', '')
                : ($apres === null || $apres === '' ? null : trim((string) $apres));

            if ($avantTexte === $apresTexte) {
                continue;
            }

            $changements[] = match ($champ) {
                'theme' => 'thème',
                'filiere_id' => 'filière',
                'date_soutenance', 'date_naissance' => $libelle.' ('.($avantTexte ? \Illuminate\Support\Carbon::parse($avantTexte)->format('d/m/Y') : '—').' → '.\Illuminate\Support\Carbon::parse($apresTexte)->format('d/m/Y').')',
                'moyenne' => 'moyenne ('.($avantTexte !== null ? str_replace('.', ',', $avantTexte) : '—').' → '.str_replace('.', ',', $apresTexte).')',
                default => $libelle.' ('.($avantTexte ?? '—').' → '.($apresTexte ?? '—').')',
            };
        }

        return $changements;
    }

    /**
     * Normalise une valeur de cellule texte lue depuis Excel pour import() —
     * voir le commentaire à son point d'appel pour le détail (conversion
     * entier/flottant → chaîne, cellule vide → null).
     */
    protected function normaliserTexteImport(mixed $valeur): ?string
    {
        if ($valeur === null) {
            return null;
        }

        $valeur = trim((string) $valeur);

        return $valeur === '' ? null : $valeur;
    }

    /**
     * Convertit une date saisie en texte (format jj/mm/aaaa attendu par le
     * modèle d'import, voir modeleImport() ci-dessus) en chaîne Y-m-d
     * exploitable par la règle de validation "date" — quelques formats de
     * repli (Y-m-d, d-m-Y, d.m.Y) acceptés au cas où Excel aurait reformaté
     * la cellule différemment. La vérification par aller-retour
     * (`$date->format($format) === $valeur`) évite l'interprétation
     * "souple" de DateTime (ex. "32/13/2026" ne doit jamais être
     * silencieusement transformé en une autre date valide). Retourne null si
     * la valeur est vide ou ne correspond à aucun format connu — la règle de
     * validation "date" se charge ensuite de signaler l'erreur à l'utilisateur.
     */
    protected function convertirDateImport(mixed $valeur): ?string
    {
        // Délégué à FichiersExcel::date() (07/12/2026) : accepte aussi
        // « 2/1/2018 » (jour/mois sans zéro) et les numéros de série Excel.
        return FichiersExcel::date($valeur);
    }

    /** Date jj/mm/aaaa ou aaaa-mm-jj d'un filtre « du » / « au », sinon null. */
    protected function dateFiltre(Request $request, string $champ): ?string
    {
        return $request->filled($champ) ? FichiersExcel::date($request->input($champ)) : null;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<PvSoutenance> */
    protected function requeteListe(Request $request, bool $corbeille): \Illuminate\Database\Eloquent\Builder
    {
        $niveau = $this->ongletNiveauValide($request);

        $query = PvSoutenance::query()
            ->with(['filiere', 'fichiers'])
            ->when($corbeille, fn ($q) => $q->onlyTrashed())
            // Onglet "niveau" (voir index()/resources/views/gestion/pv-soutenances/index.blade.php)
            // — remplace l'ancien filtre "Niveau" à liste déroulante, demande
            // explicite du client ("enlever le filtre Niveau et faire plutôt
            // trois tableau, BTS, LICENCE, MASTER"). 'tous' = aucun filtre.
            ->when($niveau !== 'tous', fn ($q) => $q->where('niveau', $niveau))
            ->when($request->filled('filiere_id'), fn ($q) => $q->where('filiere_id', $request->integer('filiere_id')))
            // Remplace l'ancien écran Documents filtré par type (ex.
            // /gestion/documents?type_document_id=...), destiné à disparaître
            // au profit de cette liste — demande explicite du client : ce
            // filtre permet de retrouver en un clic les diplômes encore à
            // retirer, ou au contraire déjà remis.
            ->when($request->filled('diplome_retrait'), fn ($q) => $request->string('diplome_retrait')->toString() === 'retire'
                ? $q->whereNotNull('diplome_date_retrait')
                : $q->whereNull('diplome_date_retrait'))
            // "N° PV" : champ de recherche DÉDIÉ, distinct de "Recherche"
            // (nom/prénoms) ci-dessous — demande explicite du client
            // ("qu'on puisse chercher en fonction du N° PV").
            ->when($request->filled('numero_pv'), fn ($q) => $q->where('numero_pv', 'like', '%'.$request->string('numero_pv').'%'))
            // "Session de soutenance" — demande explicite du client, voir le
            // docblock de index() ci-dessus.
            ->when($request->filled('session_soutenance_id'), fn ($q) => $q->where('session_soutenance_id', $request->integer('session_soutenance_id')))
            // Filtres ajoutés le 08/12/2026 (liste revue) : décision, mention,
            // année ou période de soutenance, attestation, documents,
            // rattachement au dossier étudiant.
            ->when(in_array($request->input('decision'), array_keys(PvSoutenance::DECISIONS), true), fn ($q) => $q->where('decision_jury', $request->input('decision')))
            ->when(in_array($request->input('mention'), array_keys(PvSoutenance::MENTIONS), true), fn ($q) => $q->where('mention', $request->input('mention')))
            ->when($request->integer('annee') > 1900, fn ($q) => $q->whereBetween('date_soutenance', [$request->integer('annee').'-01-01', $request->integer('annee').'-12-31']))
            ->when($this->dateFiltre($request, 'du'), fn ($q, $du) => $q->whereDate('date_soutenance', '>=', $du))
            ->when($this->dateFiltre($request, 'au'), fn ($q, $au) => $q->whereDate('date_soutenance', '<=', $au))
            ->when($request->filled('attestation_retrait'), fn ($q) => $request->string('attestation_retrait')->toString() === 'retire'
                ? $q->whereNotNull('attestation_succes_date_retrait')
                : $q->whereNull('attestation_succes_date_retrait'))
            ->when($request->input('documents') === 'incomplets', fn ($q) => $q->whereHas('fichiers', fn ($f) => $f->whereNull('document_id')))
            ->when($request->input('documents') === 'complets', fn ($q) => $q->whereDoesntHave('fichiers', fn ($f) => $f->whereNull('document_id')))
            ->when($request->input('dossier') === 'rattache', fn ($q) => $q->whereNotNull('etudiant_id'))
            ->when($request->input('dossier') === 'non_rattache', fn ($q) => $q->whereNull('etudiant_id'))
            // Recherche : nom, prénoms, mais aussi N° PV, thème et jury.
            ->when($request->filled('recherche'), function ($q) use ($request) {
                $terme = $request->string('recherche');
                $q->where(function ($q) use ($terme) {
                    $q->where('nom', 'like', "%{$terme}%")
                        ->orWhere('prenoms', 'like', "%{$terme}%")
                        ->orWhere('numero_pv', 'like', "%{$terme}%")
                        ->orWhere('theme', 'like', "%{$terme}%")
                        ->orWhere('president_jury', 'like', "%{$terme}%");
                });
            });

        $this->appliquerTri($query, $this->colonnesTriables(), $this->resoudreTri($request, $this->colonnesTriables(), 'date_soutenance', 'desc'));

        return $query;
    }

    /**
     * Colonnes triables de la liste (voir App\Http\Controllers\Concerns\ListeTriable)
     * — demande explicite du client ("ajoute la fonctionnalité de trier sur
     * les tableaux"). "Étudiant" trie sur le nom de famille (colonne `nom`) ;
     * "Filière" n'est pas une colonne de pv_soutenances mais une relation,
     * donc une sous-requête corrélée plutôt qu'un orderBy direct —
     * App\Models\Filiere::select('libelle')->whereColumn(...) évite une
     * jointure qui dupliquerait des lignes ou entrerait en conflit avec les
     * filtres déjà appliqués ci-dessus. "Documents déposés" est un compteur
     * calculé (withCount conditionnel), pas une colonne réelle, d'où la
     * Closure qui l'ajoute à la volée avant de trier dessus.
     *
     * @return array<string, string|\Closure>
     */
    protected function colonnesTriables(): array
    {
        return [
            'numero_pv' => 'numero_pv',
            'nom' => 'nom',
            'niveau' => 'niveau',
            'filiere' => fn ($query, string $direction) => $query->orderBy(
                Filiere::select('libelle')->whereColumn('filieres.id', 'pv_soutenances.filiere_id'),
                $direction
            ),
            'date_soutenance' => 'date_soutenance',
            'decision_jury' => 'decision_jury',
            'diplome_date_retrait' => 'diplome_date_retrait',
            'documents_deposes' => function ($query, string $direction) {
                $query->withCount(['fichiers as documents_deposes_count' => fn ($q) => $q->whereNotNull('document_id')])
                    ->orderBy('documents_deposes_count', $direction);
            },
        ];
    }

    /**
     * Onglet "niveau" valide pour la liste — 'tous' (aucun filtre) ou l'une
     * des valeurs de PvSoutenance::NIVEAUX. Un lien externe/favori obsolète
     * pointant vers une valeur inconnue retombe silencieusement sur 'tous'
     * plutôt qu'une erreur SQL — même principe que
     * App\Support\FamillesDocument::ongletValide() pour la liste Documents.
     */
    protected function ongletNiveauValide(Request $request): string
    {
        $valeur = $request->string('niveau')->toString();

        return array_key_exists($valeur, PvSoutenance::NIVEAUX) ? $valeur : 'tous';
    }

    public function create(): View
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'create'), 403);

        return view('gestion.pv-soutenances.form', [
            'pvSoutenance' => null,
            'filieres' => Filiere::query()->where('actif', true)->orderBy('ordre')->get(),
            'niveaux' => PvSoutenance::NIVEAUX,
            'decisions' => PvSoutenance::DECISIONS,
            'mentions' => PvSoutenance::MENTIONS,
            'sessionsSoutenance' => SessionSoutenance::query()->orderByDesc('date_debut')->get(),
            'tailleMaxPhotoMo' => Parametre::actuel()->taille_max_avatar_mo,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'create'), 403);

        $donnees = $this->valider($request);
        $donnees['created_by'] = Auth::id();

        // `photo` n'est pas dans PvSoutenance::$fillable (voir son docblock) :
        // extraite ici plutôt que laissée dans $donnees, où create() en
        // mass-assignment l'ignorerait silencieusement de toute façon — mais
        // autant ne pas y laisser traîner l'objet UploadedFile.
        $fichierPhoto = $request->file('photo');
        unset($donnees['photo']);

        $pvSoutenance = DB::transaction(function () use ($donnees, $fichierPhoto) {
            $pvSoutenance = PvSoutenance::create($donnees);
            $this->creerCasesVides($pvSoutenance);

            if ($fichierPhoto) {
                $pvSoutenance->forceFill(['photo' => $fichierPhoto->store('pv-soutenances-photos', 'public')])->save();
            }

            return $pvSoutenance;
        });

        return redirect()
            ->route('gestion.pv-soutenances.show', $pvSoutenance)
            ->with('succes', 'PV de soutenance créé. Vous pouvez maintenant y déposer les documents.');
    }

    public function show(PvSoutenance $pvSoutenance): View
    {
        $pvSoutenance->load(['filiere', 'creePar', 'sessionSoutenance', 'fichiers.document', 'fichiers.champSupplementaire']);

        $fixes = $pvSoutenance->fichiers
            ->whereIn('role', array_keys(PvSoutenanceFichier::ROLES_FIXES))
            ->sortBy(fn (PvSoutenanceFichier $f) => array_search($f->role, array_keys(PvSoutenanceFichier::ROLES_FIXES), true));

        // Champs supplémentaires ajoutés depuis l'administration (voir
        // App\Models\ChampSupplementaire) — triés par leur "ordre" plutôt que
        // par id, pour que l'administration garde la main sur l'affichage.
        $supplementaires = $pvSoutenance->fichiers
            ->where('role', PvSoutenanceFichier::ROLE_SUPPLEMENTAIRE)
            ->sortBy(fn (PvSoutenanceFichier $f) => $f->champSupplementaire?->ordre ?? 0);

        $parametres = Parametre::actuel();

        return view('gestion.pv-soutenances.show', [
            'pvSoutenance' => $pvSoutenance,
            'fixes' => $fixes,
            'supplementaires' => $supplementaires,
            'tailleMaxMo' => $parametres->taille_max_document_mo,
        ]);
    }

    /**
     * Télécharge un PDF récapitulant TOUTES les informations de l'étudiant
     * saisies sur ce PV (identité, filière/niveau, thème, jury, décision,
     * mention, retraits du diplôme/de l'attestation de succès...) —
     * demande explicite du client ("pour le PV de soutenance... prepare un
     * fichier qui puissent prendre en compte tout les informations de
     * l'etudiant en pdf"). Généré à la volée (barryvdh/laravel-dompdf, déjà
     * une dépendance du projet) à partir de resources/views/gestion/
     * pv-soutenances/pdf.blade.php — jamais une simple impression de la
     * page HTML : ce PDF reste un document autonome, utilisable hors de la
     * plateforme (archivage papier, envoi par courriel...).
     *
     * La photo de l'étudiant (si renseignée) est intégrée en base64
     * directement dans le PDF plutôt que référencée par URL : dompdf n'a
     * ainsi jamais besoin d'aller chercher un fichier externe (serveur local
     * sans accès réseau sortant, ou disque "public" non exposé) pour la
     * restituer.
     */
    public function telechargerPdf(PvSoutenance $pvSoutenance): Response
    {
        $pvSoutenance->load(['filiere', 'sessionSoutenance', 'etudiant', 'fichiers.document', 'fichiers.champSupplementaire']);

        $photoBase64 = null;
        if ($pvSoutenance->photo && Storage::disk('public')->exists($pvSoutenance->photo)) {
            $extensionPhoto = pathinfo($pvSoutenance->photo, PATHINFO_EXTENSION) ?: 'png';
            $photoBase64 = 'data:image/'.$extensionPhoto.';base64,'.base64_encode(Storage::disk('public')->get($pvSoutenance->photo));
        }

        $pdf = Pdf::loadView('gestion.pv-soutenances.pdf', [
            'pvSoutenance' => $pvSoutenance,
            'photoBase64' => $photoBase64,
            // Logo de l'établissement (Administration > Paramètres), même
            // traitement en base64 que la photo ci-dessus.
            'logoBase64' => $this->logoBase64(),
        ])->setPaper('a4', 'portrait');

        $nomTelecharge = 'PV-soutenance-'.Str::slug($pvSoutenance->numero_pv ?: $pvSoutenance->nomComplet()).'.pdf';

        return $pdf->download($nomTelecharge);
    }

    /** Logo de l'établissement (Administration > Paramètres) en base64, ou null si aucun logo n'a été déposé — EXACT MIROIR d'App\Http\Controllers\EtudiantController::logoBase64(). */
    protected function logoBase64(): ?string
    {
        $logo = Parametre::actuel()->logo;

        if (! $logo || ! Storage::disk('public')->exists($logo)) {
            return null;
        }

        $extension = pathinfo($logo, PATHINFO_EXTENSION) ?: 'png';

        return 'data:image/'.$extension.';base64,'.base64_encode(Storage::disk('public')->get($logo));
    }

    public function edit(PvSoutenance $pvSoutenance): View
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'edit'), 403);

        return view('gestion.pv-soutenances.form', [
            'pvSoutenance' => $pvSoutenance,
            'filieres' => Filiere::query()->where('actif', true)->orderBy('ordre')->get(),
            'niveaux' => PvSoutenance::NIVEAUX,
            'decisions' => PvSoutenance::DECISIONS,
            'mentions' => PvSoutenance::MENTIONS,
            'sessionsSoutenance' => SessionSoutenance::query()->orderByDesc('date_debut')->get(),
            'tailleMaxPhotoMo' => Parametre::actuel()->taille_max_avatar_mo,
        ]);
    }

    /**
     * Contrairement à PV de délibération/Relevé de notes (description
     * uniquement modifiable après création) : ici, TOUS les champs restent
     * modifiables — ce sont des données factuelles propres à un étudiant
     * (nom, dates, moyenne, jury...), saisies à la main depuis un registre
     * papier, donc susceptibles de correction après coup. Les deux
     * contraintes d'unicité (numero_ordre_registre par niveau, numero_pv)
     * restent bien sûr revalidées ici, en ignorant l'enregistrement courant.
     */
    public function update(Request $request, PvSoutenance $pvSoutenance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'edit'), 403);

        $donnees = $this->valider($request, $pvSoutenance);

        $fichierPhoto = $request->file('photo');
        unset($donnees['photo']);

        $pvSoutenance->update($donnees);

        // Remplace la photo seulement si un nouveau fichier a bien été
        // envoyé (laisser le champ vide garde la photo actuelle — voir le
        // form-text correspondant dans form.blade.php). L'ancienne n'est
        // supprimée qu'APRÈS avoir enregistré la nouvelle avec succès, même
        // ordre que ProfilController::update() pour `avatar`.
        if ($fichierPhoto) {
            $anciennePhoto = $pvSoutenance->photo;
            $pvSoutenance->forceFill(['photo' => $fichierPhoto->store('pv-soutenances-photos', 'public')])->save();

            if ($anciennePhoto) {
                Storage::disk('public')->delete($anciennePhoto);
            }
        }

        return redirect()
            ->route('gestion.pv-soutenances.show', $pvSoutenance)
            ->with('succes', 'PV de soutenance modifié.');
    }

    public function destroy(PvSoutenance $pvSoutenance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'delete'), 403);

        $pvSoutenance->delete();
        $this->mettreFichiersALaCorbeille($pvSoutenance);

        return redirect()->route('gestion.pv-soutenances.index')->with('succes', 'PV de soutenance mis à la corbeille.');
    }

    public function restore(int $pvSoutenance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'delete'), 403);

        $pvSoutenanceTrouve = PvSoutenance::onlyTrashed()->findOrFail($pvSoutenance);
        $pvSoutenanceTrouve->restore();
        $this->restaurerFichiers($pvSoutenanceTrouve);

        return back()->with('succes', 'PV de soutenance restauré.');
    }

    /**
     * Cascade MISE À LA CORBEILLE — demande explicite du client ("cascade
     * incohérente" : voir le docblock équivalent de ReunionController pour
     * le détail du problème signalé). Même garde-fou (document déjà à la
     * corbeille ignoré).
     */
    protected function mettreFichiersALaCorbeille(PvSoutenance $pvSoutenance): void
    {
        $pvSoutenance->loadMissing('fichiers');

        foreach ($pvSoutenance->fichiers as $fichier) {
            if (! $fichier->document_id) {
                continue;
            }

            $document = Document::query()->find($fichier->document_id);
            if ($document && ! $document->trashed()) {
                $document->delete();
            }
        }

        // Les deux pièces justificatives de retrait (procuration, voir
        // creerDocumentRetrait()) vivent directement sur le PV, pas dans la
        // relation `fichiers` ci-dessus — mêmes garde-fous.
        foreach ($this->documentsRetraitIds($pvSoutenance) as $documentId) {
            $document = Document::query()->find($documentId);
            if ($document && ! $document->trashed()) {
                $document->delete();
            }
        }
    }

    /** Cascade RESTAURATION, symétrique à mettreFichiersALaCorbeille() ci-dessus. */
    protected function restaurerFichiers(PvSoutenance $pvSoutenance): void
    {
        $pvSoutenance->loadMissing('fichiers');

        foreach ($pvSoutenance->fichiers as $fichier) {
            if ($fichier->document_id) {
                Document::onlyTrashed()->find($fichier->document_id)?->restore();
            }
        }

        foreach ($this->documentsRetraitIds($pvSoutenance) as $documentId) {
            Document::onlyTrashed()->find($documentId)?->restore();
        }
    }

    /**
     * Les deux documents de retrait (procuration diplôme/attestation de
     * succès) éventuellement déposés — voir creerDocumentRetrait(). Centralisé
     * ici pour que les six cascades (mise à la corbeille/restauration/
     * suppression définitive, simples et groupées) les traitent toutes de la
     * même façon, sans dupliquer `array_filter([...])` à chaque fois.
     *
     * @return array<int, int>
     */
    protected function documentsRetraitIds(PvSoutenance $pvSoutenance): array
    {
        return array_values(array_filter([
            $pvSoutenance->diplome_retrait_document_id,
            $pvSoutenance->attestation_succes_retrait_document_id,
        ]));
    }

    /**
     * Suppression définitive : supprime aussi (mise à la corbeille) chaque
     * Document encore attaché à une case de ce PV — même raisonnement que
     * SessionDeliberationController::forceDestroy().
     */
    public function forceDestroy(int $pvSoutenance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'delete_definitif'), 403);

        $pv = PvSoutenance::onlyTrashed()->with('fichiers')->findOrFail($pvSoutenance);

        foreach ($pv->fichiers as $fichier) {
            if ($fichier->document_id) {
                Document::query()->find($fichier->document_id)?->delete();
            }
        }

        foreach ($this->documentsRetraitIds($pv) as $documentId) {
            Document::query()->find($documentId)?->delete();
        }

        $pv->forceDelete();

        return redirect()->route('gestion.pv-soutenances.index', ['corbeille' => 1])->with('succes', 'PV de soutenance supprimé définitivement.');
    }

    /**
     * "Vider la corbeille" : supprime définitivement TOUS les PV de
     * soutenance corbeillés en un clic — même principe que
     * DocumentController::viderCorbeille(). Porte sur TOUTE la corbeille,
     * jamais seulement la page affichée (ni un seul niveau/onglet).
     */
    public function viderCorbeille(): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'delete_definitif'), 403);

        $pvSoutenances = PvSoutenance::onlyTrashed()->with('fichiers')->get();

        foreach ($pvSoutenances as $pvSoutenance) {
            foreach ($pvSoutenance->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            foreach ($this->documentsRetraitIds($pvSoutenance) as $documentId) {
                Document::query()->find($documentId)?->delete();
            }

            $pvSoutenance->forceDelete();
        }

        return redirect()
            ->route('gestion.pv-soutenances.index', ['corbeille' => 1])
            ->with('succes', $pvSoutenances->count().' PV de soutenance supprimé(s) définitivement.');
    }

    /**
     * Pendant de viderCorbeille() ci-dessus pour App\Console\Commands\
     * PurgerCorbeilles (purge automatique) : MÊME cascade, limitée aux PV
     * mis à la corbeille depuis plus de $jours jours. Appelée depuis la
     * console (aucun utilisateur authentifié) — sans abort_unless ni
     * redirection.
     *
     * @return array{supprimes: int, ignores: int}
     */
    public function purgerAnciennes(int $jours): array
    {
        $pvSoutenances = PvSoutenance::onlyTrashed()->with('fichiers')->where('deleted_at', '<', now()->subDays($jours))->get();

        foreach ($pvSoutenances as $pvSoutenance) {
            foreach ($pvSoutenance->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            foreach ($this->documentsRetraitIds($pvSoutenance) as $documentId) {
                Document::query()->find($documentId)?->delete();
            }

            $pvSoutenance->forceDelete();
        }

        return ['supprimes' => $pvSoutenances->count(), 'ignores' => 0];
    }

    /**
     * Mise à la corbeille groupée : sélection multiple de PV (cases à
     * cocher, voir resources/views/gestion/pv-soutenances/index.blade.php)
     * mis à la corbeille en une seule action — MÊME PRINCIPE que
     * DocumentController::mettreCorbeilleGroupee(), sur demande explicite du
     * client ("permettre de faire des sélections pour des actions sur les
     * tableaux différents").
     */
    public function mettreCorbeilleGroupee(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'delete'), 403);

        $donnees = $request->validate([
            'pvSoutenances' => ['required', 'array', 'min:1'],
            'pvSoutenances.*' => ['integer'],
        ]);

        $pvSoutenances = PvSoutenance::query()->with('fichiers')->whereIn('id', $donnees['pvSoutenances'])->get();

        foreach ($pvSoutenances as $pvSoutenance) {
            $pvSoutenance->delete();
            $this->mettreFichiersALaCorbeille($pvSoutenance);
        }

        return back()->with('succes', $pvSoutenances->count().' PV de soutenance mis à la corbeille.');
    }

    /** Restauration groupée — pendant de mettreCorbeilleGroupee() pour la corbeille. */
    public function restaurerGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'delete'), 403);

        $donnees = $request->validate([
            'pvSoutenances' => ['required', 'array', 'min:1'],
            'pvSoutenances.*' => ['integer'],
        ]);

        $pvSoutenances = PvSoutenance::onlyTrashed()->with('fichiers')->whereIn('id', $donnees['pvSoutenances'])->get();

        foreach ($pvSoutenances as $pvSoutenance) {
            $pvSoutenance->restore();
            $this->restaurerFichiers($pvSoutenance);
        }

        return back()->with('succes', $pvSoutenances->count().' PV de soutenance restauré(s).');
    }

    /**
     * Suppression définitive groupée — MÊME RAISONNEMENT que forceDestroy()
     * ci-dessus : chaque document encore attaché à une case est mis à la
     * corbeille AVANT de supprimer le PV lui-même.
     */
    public function forceDestroyGroupe(Request $request): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'delete_definitif'), 403);

        $donnees = $request->validate([
            'pvSoutenances' => ['required', 'array', 'min:1'],
            'pvSoutenances.*' => ['integer'],
        ]);

        $pvSoutenances = PvSoutenance::onlyTrashed()->with('fichiers')->whereIn('id', $donnees['pvSoutenances'])->get();

        foreach ($pvSoutenances as $pvSoutenance) {
            foreach ($pvSoutenance->fichiers as $fichier) {
                if ($fichier->document_id) {
                    Document::query()->find($fichier->document_id)?->delete();
                }
            }

            foreach ($this->documentsRetraitIds($pvSoutenance) as $documentId) {
                Document::query()->find($documentId)?->delete();
            }

            $pvSoutenance->forceDelete();
        }

        return back()->with('succes', $pvSoutenances->count().' PV de soutenance supprimé(s) définitivement.');
    }

    /**
     * Dépose (ou remplace) le fichier d'UNE case. Crée un vrai
     * App\Models\Document derrière (voir le docblock de la classe) — s'il y
     * en avait déjà un, l'ancien est mis à la corbeille (jamais supprimé
     * physiquement tout de suite, même règle que DocumentController::update()).
     */
    public function uploaderFichier(Request $request, PvSoutenance $pvSoutenance, PvSoutenanceFichier $fichier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'edit'), 403);
        abort_if($fichier->pv_soutenance_id !== $pvSoutenance->id, 404);

        $reponse = $this->refuserSiVerrouille($fichier->document);
        if ($reponse) {
            return $reponse;
        }

        // `type_document_id` est obligatoire (NOT NULL, restrictOnDelete) sur
        // App\Models\Document — un renommage/une suppression malencontreuse
        // du type PV_SOUTENANCE (voir TypeDocumentSeeder) casserait sinon ce
        // dépôt avec une erreur SQL brute plutôt qu'un message clair.
        $type = $this->typeDocumentPvSoutenance();
        abort_if(! $type, 500, "Le type de document \"PV_SOUTENANCE\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;

        $donnees = $request->validate([
            'fichier' => [
                'required',
                'file',
                'max:'.$tailleMaxKo,
                \App\Support\TypesFichiers::regle($parametres->types_fichiers_autorises),
            ],
        ]);

        $fichierUploade = $donnees['fichier'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        $document = Document::create([
            'description' => $pvSoutenance->niveauLibelle().' — '.$pvSoutenance->nomComplet().' — '.$fichier->libelle(),
            'type_document_id' => $type->id,
            'sous_type_document_id' => null,
            'filiere_id' => $pvSoutenance->filiere_id,
            'niveau_id' => null,
            'annee_academique_id' => null,
            'semestre' => null,
            'theme_memoire' => $pvSoutenance->theme,
            'date_soutenance' => $pvSoutenance->date_soutenance,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);

        $ancienDocumentId = $fichier->document_id;
        $fichier->update(['document_id' => $document->id]);

        if ($ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Document déposé.');
    }

    public function supprimerFichier(PvSoutenance $pvSoutenance, PvSoutenanceFichier $fichier): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'delete'), 403);
        abort_if($fichier->pv_soutenance_id !== $pvSoutenance->id, 404);

        $reponse = $this->refuserSiVerrouille($fichier->document);
        if ($reponse) {
            return $reponse;
        }

        if ($fichier->document_id) {
            Document::query()->find($fichier->document_id)?->delete();
            $fichier->update(['document_id' => null]);
        }

        return back()->with('succes', 'Document retiré. La case reste disponible pour un nouveau dépôt.');
    }

    /**
     * Enregistre (ou corrige) le retrait du diplôme — demande explicite du
     * client : savoir non seulement SI le diplôme a été retiré, mais QUI est
     * venu le chercher (l'étudiant lui-même, ou une autre personne — auquel
     * cas son nom ET son contact sont précisés) et À QUELLE DATE. Voir le
     * docblock de App\Models\PvSoutenance pour la distinction entre
     * `diplome_date_retrait` (saisie à la main) et
     * `diplome_retrait_enregistre_le` (toujours "maintenant", jamais
     * modifiable). Peut être rappelée plusieurs fois pour corriger une saisie
     * (pas de verrou après le premier enregistrement).
     *
     * Trois ajouts (demande explicite du client, "renseigner le contact de
     * celui qui est venu prendre... un champ (libellé à renseigner)... une
     * option pour importer le fichier") : `diplome_contact_retirant` (simple
     * texte), le champ libre `diplome_champ_libre_libelle`/`_valeur` (tous
     * deux facultatifs et saisis par l'utilisateur, voir le docblock du
     * modèle), et un fichier facultatif (ex. une procuration) déposé via
     * creerDocumentRetrait() ci-dessous — un nouveau fichier envoyé REMPLACE
     * l'ancien (même règle que uploaderFichier()), un champ laissé vide
     * GARDE le fichier déjà déposé.
     */
    public function enregistrerRetraitDiplome(Request $request, PvSoutenance $pvSoutenance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'edit'), 403);

        $donnees = $request->validate([
            'diplome_retirant' => ['required', Rule::in(array_keys(PvSoutenance::RETIRANTS))],
            'diplome_nom_retirant' => [
                'nullable', 'string', 'max:150',
                'required_if:diplome_retirant,'.PvSoutenance::RETIRANT_AUTRE,
            ],
            'diplome_contact_retirant' => ['nullable', 'string', 'max:30'],
            'diplome_champ_libre_libelle' => ['nullable', 'string', 'max:150', 'required_with:diplome_champ_libre_valeur'],
            'diplome_champ_libre_valeur' => ['nullable', 'string', 'max:500', 'required_with:diplome_champ_libre_libelle'],
            // "before_or_equal:today" + comparaison avec date_soutenance —
            // demande explicite du client, incohérence signalée sur les champs
            // date/année : on ne retire pas un diplôme dans le futur, ni avant
            // la date de la soutenance elle-même (comparaison avec un attribut
            // du modèle, pas un autre champ du formulaire — Rule::date()
            // n'aide pas ici, d'où la closure).
            'diplome_date_retrait' => [
                'required', 'date', 'before_or_equal:today',
                function (string $attribute, $value, \Closure $fail) use ($pvSoutenance) {
                    if ($pvSoutenance->date_soutenance && \Illuminate\Support\Carbon::parse($value)->lt($pvSoutenance->date_soutenance)) {
                        $fail('La date de retrait ne peut pas être antérieure à la date de soutenance ('.$pvSoutenance->date_soutenance->format('d/m/Y').').');
                    }
                },
            ],
        ]);

        // "L'étudiant lui-même" : on efface un éventuel nom/contact saisi
        // avant un changement de choix, pour ne jamais garder un nom orphelin
        // en base.
        if ($donnees['diplome_retirant'] === PvSoutenance::RETIRANT_ETUDIANT) {
            $donnees['diplome_nom_retirant'] = null;
            $donnees['diplome_contact_retirant'] = null;
        }

        $donnees['diplome_retrait_enregistre_par_id'] = Auth::id();
        $donnees['diplome_retrait_enregistre_le'] = now();

        $ancienDocumentId = $pvSoutenance->diplome_retrait_document_id;
        $nouveauDocument = $this->creerDocumentRetrait($request, $pvSoutenance, 'Procuration — retrait du diplôme');
        if ($nouveauDocument) {
            $donnees['diplome_retrait_document_id'] = $nouveauDocument->id;
        }

        $pvSoutenance->update($donnees);

        if ($nouveauDocument && $ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', 'Retrait du diplôme enregistré.');
    }

    /** Annule un retrait enregistré par erreur — remet le diplôme à "Non retiré", et met à la corbeille l'éventuel fichier joint (procuration). */
    public function annulerRetraitDiplome(PvSoutenance $pvSoutenance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'edit'), 403);

        if ($pvSoutenance->diplome_retrait_document_id) {
            Document::query()->find($pvSoutenance->diplome_retrait_document_id)?->delete();
        }

        $pvSoutenance->update([
            'diplome_retirant' => null,
            'diplome_nom_retirant' => null,
            'diplome_contact_retirant' => null,
            'diplome_champ_libre_libelle' => null,
            'diplome_champ_libre_valeur' => null,
            'diplome_retrait_document_id' => null,
            'diplome_date_retrait' => null,
            'diplome_retrait_enregistre_par_id' => null,
            'diplome_retrait_enregistre_le' => null,
        ]);

        return back()->with('succes', 'Retrait du diplôme annulé.');
    }

    /**
     * Enregistre (ou corrige) le retrait de l'attestation de succès — EXACT
     * MIROIR de enregistrerRetraitDiplome() ci-dessus (demande explicite du
     * client, "comme pour le diplôme"), voir le docblock de
     * App\Models\PvSoutenance pour le détail des deux dates distinctes.
     */
    public function enregistrerRetraitAttestationSucces(Request $request, PvSoutenance $pvSoutenance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'edit'), 403);

        $donnees = $request->validate([
            'attestation_succes_retirant' => ['required', Rule::in(array_keys(PvSoutenance::RETIRANTS))],
            'attestation_succes_nom_retirant' => [
                'nullable', 'string', 'max:150',
                'required_if:attestation_succes_retirant,'.PvSoutenance::RETIRANT_AUTRE,
            ],
            'attestation_succes_contact_retirant' => ['nullable', 'string', 'max:30'],
            'attestation_succes_champ_libre_libelle' => ['nullable', 'string', 'max:150', 'required_with:attestation_succes_champ_libre_valeur'],
            'attestation_succes_champ_libre_valeur' => ['nullable', 'string', 'max:500', 'required_with:attestation_succes_champ_libre_libelle'],
            // EXACT MIROIR du garde-fou diplome_date_retrait ci-dessus.
            'attestation_succes_date_retrait' => [
                'required', 'date', 'before_or_equal:today',
                function (string $attribute, $value, \Closure $fail) use ($pvSoutenance) {
                    if ($pvSoutenance->date_soutenance && \Illuminate\Support\Carbon::parse($value)->lt($pvSoutenance->date_soutenance)) {
                        $fail('La date de retrait ne peut pas être antérieure à la date de soutenance ('.$pvSoutenance->date_soutenance->format('d/m/Y').').');
                    }
                },
            ],
        ]);

        if ($donnees['attestation_succes_retirant'] === PvSoutenance::RETIRANT_ETUDIANT) {
            $donnees['attestation_succes_nom_retirant'] = null;
            $donnees['attestation_succes_contact_retirant'] = null;
        }

        $donnees['attestation_succes_retrait_enregistre_par_id'] = Auth::id();
        $donnees['attestation_succes_retrait_enregistre_le'] = now();

        $ancienDocumentId = $pvSoutenance->attestation_succes_retrait_document_id;
        $nouveauDocument = $this->creerDocumentRetrait($request, $pvSoutenance, "Procuration — retrait de l'attestation de succès");
        if ($nouveauDocument) {
            $donnees['attestation_succes_retrait_document_id'] = $nouveauDocument->id;
        }

        $pvSoutenance->update($donnees);

        if ($nouveauDocument && $ancienDocumentId) {
            Document::query()->find($ancienDocumentId)?->delete();
        }

        return back()->with('succes', "Retrait de l'attestation de succès enregistré.");
    }

    /** Annule un retrait enregistré par erreur — EXACT MIROIR de annulerRetraitDiplome() ci-dessus. */
    public function annulerRetraitAttestationSucces(PvSoutenance $pvSoutenance): RedirectResponse
    {
        abort_unless(ResourceAccess::can('pv_soutenances', 'edit'), 403);

        if ($pvSoutenance->attestation_succes_retrait_document_id) {
            Document::query()->find($pvSoutenance->attestation_succes_retrait_document_id)?->delete();
        }

        $pvSoutenance->update([
            'attestation_succes_retirant' => null,
            'attestation_succes_nom_retirant' => null,
            'attestation_succes_contact_retirant' => null,
            'attestation_succes_champ_libre_libelle' => null,
            'attestation_succes_champ_libre_valeur' => null,
            'attestation_succes_retrait_document_id' => null,
            'attestation_succes_date_retrait' => null,
            'attestation_succes_retrait_enregistre_par_id' => null,
            'attestation_succes_retrait_enregistre_le' => null,
        ]);

        return back()->with('succes', "Retrait de l'attestation de succès annulé.");
    }

    /**
     * Dépose, si envoyé, le fichier justificatif FACULTATIF d'un retrait
     * (ex. une procuration — demande explicite du client, "une option pour
     * importer le fichier") — partagé par enregistrerRetraitDiplome()/
     * enregistrerRetraitAttestationSucces() ci-dessus. Retourne null si aucun
     * fichier n'a été envoyé (le champ est facultatif, contrairement à
     * uploaderFichier() où le fichier est obligatoire) : dans ce cas l'appelant
     * garde simplement le document déjà déposé, s'il y en avait un.
     */
    protected function creerDocumentRetrait(Request $request, PvSoutenance $pvSoutenance, string $libellePiece): ?Document
    {
        if (! $request->hasFile('fichier_retrait')) {
            return null;
        }

        $type = $this->typeDocumentPvSoutenance();
        abort_if(! $type, 500, "Le type de document \"PV_SOUTENANCE\" est introuvable — contactez l'administrateur.");

        $parametres = Parametre::actuel();
        $tailleMaxKo = $parametres->taille_max_document_mo * 1024;

        $donnees = $request->validate([
            'fichier_retrait' => [
                'file',
                'max:'.$tailleMaxKo,
                \App\Support\TypesFichiers::regle($parametres->types_fichiers_autorises),
            ],
        ]);

        $fichierUploade = $donnees['fichier_retrait'];
        $chemin = $fichierUploade->store('uploads', 'documents');

        return Document::create([
            'description' => $pvSoutenance->niveauLibelle().' — '.$pvSoutenance->nomComplet().' — '.$libellePiece,
            'type_document_id' => $type->id,
            'filiere_id' => $pvSoutenance->filiere_id,
            'chemin' => $chemin,
            'nom_original' => $fichierUploade->getClientOriginalName(),
            'extension' => pathinfo($fichierUploade->getClientOriginalName(), PATHINFO_EXTENSION),
            'taille' => $fichierUploade->getSize(),
            'uploaded_by' => Auth::id(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function valider(Request $request, ?PvSoutenance $pvSoutenance = null): array
    {
        $tailleMaxPhotoKo = Parametre::actuel()->taille_max_avatar_mo * 1024;

        return $request->validate([
            'photo' => ['nullable', 'image', 'mimetypes:'.implode(',', self::TYPES_PHOTO_ACCEPTES), 'max:'.$tailleMaxPhotoKo],
            'niveau' => ['required', Rule::in(array_keys(PvSoutenance::NIVEAUX))],
            // "before_or_equal:today" — demande explicite du client, incohérence
            // signalée sur les champs date/année : une soutenance déjà tenue ne
            // peut pas être enregistrée avec une date dans le futur.
            'date_soutenance' => ['required', 'date', 'before_or_equal:today'],
            // Unique PAR NIVEAU (chaque registre papier a sa propre
            // numérotation) — voir le docblock de la migration
            // 2026_10_04_000001_create_pv_soutenances_table.php.
            // BUG CORRIGÉ ICI : l'unicité ignorait les lignes à la corbeille,
            // alors que la table n'a plus de contrainte unique brute en base
            // — sans ce ->whereNull('deleted_at'), impossible de créer un
            // NOUVEAU PV pour un niveau/numéro dont l'ancien est seulement à
            // la corbeille. Sans rapport avec le garde-fou "jamais restauré
            // silencieusement" d'import() ci-dessus : ce dernier concerne la
            // mise à jour d'un PV existant via sa clé naturelle, pas la
            // création d'un nouvel enregistrement indépendant comme ici.
            'numero_ordre_registre' => [
                'required', 'string', 'max:50',
                Rule::unique('pv_soutenances', 'numero_ordre_registre')
                    ->where(fn ($q) => $q->where('niveau', $request->input('niveau'))->whereNull('deleted_at'))
                    ->ignore($pvSoutenance?->id),
            ],
            'nom' => ['required', 'string', 'max:150'],
            'prenoms' => ['required', 'string', 'max:150'],
            // "before:today" — même garde-fou que date_soutenance ci-dessus :
            // une date de naissance ne peut pas être aujourd'hui ni dans le futur.
            'date_naissance' => ['required', 'date', 'before:today'],
            'lieu_naissance' => ['required', 'string', 'max:150'],
            // Facultatifs (demande explicite du client, "ajoute le contact
            // de l'étudiant, la structure de stage, la nationalité") — voir
            // le docblock d'App\Models\PvSoutenance.
            'contact_etudiant' => ['nullable', 'string', 'max:30'],
            'nationalite' => ['nullable', 'string', 'max:100'],
            // Unique pour toute la plateforme.
            // BUG CORRIGÉ ICI : même correction que numero_ordre_registre
            // ci-dessus — l'unicité ignorait les lignes à la corbeille.
            'numero_pv' => [
                'required', 'string', 'max:50',
                Rule::unique('pv_soutenances', 'numero_pv')
                    ->where(fn ($q) => $q->whereNull('deleted_at'))
                    ->ignore($pvSoutenance?->id),
            ],
            // Rattachement OPTIONNEL à une session de soutenance — voir le
            // docblock de App\Models\PvSoutenance (décision explicite du
            // client, "Facultatif (Recommandé)").
            'session_soutenance_id' => ['nullable', Rule::exists('sessions_soutenance', 'id')],
            'filiere_id' => ['required', Rule::exists('filieres', 'id')],
            'theme' => ['required', 'string', 'max:2000'],
            'decision_jury' => ['required', Rule::in(array_keys(PvSoutenance::DECISIONS))],
            'moyenne' => ['required', 'numeric', 'between:0,20'],
            'mention' => ['required', Rule::in(array_keys(PvSoutenance::MENTIONS))],
            'president_jury' => ['required', 'string', 'max:150'],
            'directeur_memoire' => ['nullable', 'string', 'max:150'],
            'rapporteur' => ['nullable', 'string', 'max:150'],
            'maitre_stage' => ['nullable', 'string', 'max:150'],
            // Facultatif (demande explicite du client) — voir le docblock
            // d'App\Models\PvSoutenance.
            'structure_stage' => ['nullable', 'string', 'max:150'],
        ]);
    }

    /**
     * Crée toutes les cases vides d'un PV à sa création : les deux rôles
     * fixes (diplôme, image du registre) + une case par champ supplémentaire
     * actif applicable à ce niveau (voir creerCasesChampsSupplementaires()
     * ci-dessous).
     */
    protected function creerCasesVides(PvSoutenance $pvSoutenance): void
    {
        foreach (array_keys(PvSoutenanceFichier::ROLES_FIXES) as $role) {
            PvSoutenanceFichier::create([
                'pv_soutenance_id' => $pvSoutenance->id,
                'role' => $role,
                'champ_supplementaire_id' => null,
                'document_id' => null,
            ]);
        }

        $this->creerCasesChampsSupplementaires($pvSoutenance);
    }

    /**
     * Cases pour les champs supplémentaires actifs applicables à CE niveau
     * (voir App\Models\ChampSupplementaire::applicableSoutenance()) — réponse
     * du client à la question posée lors de la construction de cet écran
     * ("Oui, via l'administration"), ajoutables depuis Référentiels > Champs
     * supplémentaires sans toucher au code. Les mêmes cases sont ajoutées
     * rétroactivement sur les PV déjà existants par
     * App\Http\Controllers\ChampSupplementaireController::synchroniserCasesRetroactives()
     * quand un champ est créé/modifié après coup.
     */
    protected function creerCasesChampsSupplementaires(PvSoutenance $pvSoutenance): void
    {
        ChampSupplementaire::query()
            ->where('actif', true)
            ->where('pour_soutenance', true)
            ->get()
            ->filter(fn (ChampSupplementaire $champ) => $champ->applicableSoutenance($pvSoutenance->niveau))
            ->each(function (ChampSupplementaire $champ) use ($pvSoutenance) {
                PvSoutenanceFichier::create([
                    'pv_soutenance_id' => $pvSoutenance->id,
                    'role' => PvSoutenanceFichier::ROLE_SUPPLEMENTAIRE,
                    'champ_supplementaire_id' => $champ->id,
                    'document_id' => null,
                ]);
            });
    }

    /** Type de document PV_SOUTENANCE déjà existant (voir TypeDocumentSeeder) — jamais recréé ici. */
    protected function typeDocumentPvSoutenance(): ?TypeDocument
    {
        return TypeDocument::query()->where('code', 'PV_SOUTENANCE')->first();
    }
}
