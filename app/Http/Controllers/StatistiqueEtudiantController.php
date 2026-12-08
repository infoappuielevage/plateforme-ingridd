<?php

namespace App\Http\Controllers;

use App\Models\Etudiant;
use App\Models\EtudiantParcours;
use App\Models\EtudiantStage;
use App\Models\Filiere;
use App\Support\ResourceAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Statistiques des étudiants (07/12/2026) — remplace les tableaux croisés
 * du fichier Excel « BD INGRIDD » du client : effectifs (année d'entrée,
 * sexe, statut à l'entrée), parcours (diplôme, filière, statut, diplômés
 * par année), devenir (situation, employeurs) et stages.
 *
 * Tout est calculé à partir des dossiers étudiants (hors corbeille) et de
 * leurs parcours / stages — aucune saisie supplémentaire. Les filtres
 * (année d'entrée, sexe, filière, diplôme) s'appliquent à tous les chiffres ;
 * filière et diplôme portent sur les parcours (un étudiant est retenu s'il a
 * au moins un parcours correspondant, et seuls ces parcours sont comptés).
 * Même droit que la liste des dossiers (« etudiants / view »).
 */
class StatistiqueEtudiantController extends Controller
{
    public function __construct()
    {
        abort_unless(ResourceAccess::can('etudiants', 'view'), 403);
    }

    public function index(Request $request): View
    {
        return view('gestion.statistiques-etudiants.index', $this->calculer($request) + [
            'filieres' => Filiere::query()->orderBy('ordre')->get(),
            'anneesEntree' => Etudiant::query()->whereNotNull('annee_entree')->distinct()->orderByDesc('annee_entree')->pluck('annee_entree'),
        ]);
    }

    /** Toutes les statistiques affichées, en un classeur Excel (un onglet par tableau). */
    public function export(Request $request): StreamedResponse
    {
        $s = $this->calculer($request);
        $classeur = new Spreadsheet;
        $classeur->removeSheetByIndex(0);

        $onglets = [
            'Synthèse' => [['Indicateur', 'Valeur'], collect($s['kpis'])->map(fn ($k) => [$k['libelle'], $k['valeur']])->values()->all()],
            'Année d\'entrée' => [['Année d\'entrée', 'Hommes', 'Femmes', 'Non renseigné', 'Total'], $s['parAnnee']->map(fn ($l, $annee) => [$annee, $l['M'], $l['F'], $l['?'], $l['total']])->values()->all()],
            'Filières' => [['Filière', 'Achevés', 'En cours', 'Abandons', 'Total', 'Taux d\'achèvement'], $s['parFiliere']->map(fn ($l) => [$l['libelle'], $l['acheve'], $l['en_cours'], $l['abandon'], $l['total'], $l['taux'] !== null ? $l['taux'].' %' : ''])->values()->all()],
            'Diplômes' => [['Diplôme', 'Achevés', 'En cours', 'Abandons', 'Total'], $s['parDiplome']->map(fn ($l) => [$l['libelle'], $l['acheve'], $l['en_cours'], $l['abandon'], $l['total']])->values()->all()],
            'Diplômés par année' => [['Année', 'Parcours achevés'], $s['diplomesParAnnee']->map(fn ($n, $a) => [$a, $n])->values()->all()],
            'Devenir' => [['Situation', 'Étudiants'], $s['devenir']->filter()->map(fn ($n, $libelle) => [$libelle, $n])->values()->all()],
            'Employeurs' => [['Employeur', 'Étudiants'], $s['employeurs']->map(fn ($n, $nom) => [$nom, $n])->values()->all()],
            'Stages' => [['Structure d\'accueil', 'Stages'], $s['structuresStage']->map(fn ($n, $nom) => [$nom, $n])->values()->all()],
        ];

        foreach ($onglets as $titre => [$entetes, $lignes]) {
            $feuille = $classeur->createSheet();
            $feuille->setTitle(Str::limit($titre, 31, ''));
            $feuille->fromArray($entetes, null, 'A1');
            if ($lignes !== []) {
                $feuille->fromArray($lignes, null, 'A2');
            }
            $feuille->getStyle('A1:'.$feuille->getHighestColumn().'1')->getFont()->setBold(true);
            foreach (range(1, count($entetes)) as $i) {
                $feuille->getColumnDimensionByColumn($i)->setAutoSize(true);
            }
        }
        $classeur->setActiveSheetIndex(0);
        $writer = new Xlsx($classeur);

        return response()->streamDownload(fn () => $writer->save('php://output'), 'statistiques-etudiants-'.now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** @return array<string, mixed> */
    protected function calculer(Request $request): array
    {
        $filtres = [
            'annee_entree' => $request->integer('annee_entree') ?: null,
            'sexe' => in_array($request->input('sexe'), ['M', 'F'], true) ? $request->input('sexe') : null,
            'filiere_id' => $request->integer('filiere_id') ?: null,
            'diplome' => array_key_exists((string) $request->input('diplome'), EtudiantParcours::DIPLOMES) ? $request->input('diplome') : null,
        ];

        // Parcours retenus : ceux des étudiants filtrés, restreints à la
        // filière / au diplôme choisis.
        $filtrerParcours = function ($q) use ($filtres) {
            $q->when($filtres['filiere_id'], fn ($q2) => $q2->where('filiere_id', $filtres['filiere_id']))
                ->when($filtres['diplome'], fn ($q2) => $q2->where('diplome', $filtres['diplome']));
        };

        $etudiants = Etudiant::query()
            ->when($filtres['annee_entree'], fn ($q) => $q->where('annee_entree', $filtres['annee_entree']))
            ->when($filtres['sexe'], fn ($q) => $q->where('sexe', $filtres['sexe']))
            ->when($filtres['filiere_id'] || $filtres['diplome'], fn ($q) => $q->whereHas('parcours', $filtrerParcours))
            ->get(['id', 'sexe', 'annee_entree', 'statut_entree', 'situation_actuelle', 'employeur_actuel']);

        $ids = $etudiants->pluck('id');
        $parcours = EtudiantParcours::query()
            ->whereIn('etudiant_id', $ids)
            ->where(fn ($q) => $filtrerParcours($q))
            ->with('filiere:id,code,libelle', 'pvSoutenance:id,date_soutenance')
            ->get(['id', 'etudiant_id', 'filiere_id', 'diplome', 'statut', 'annee_fin', 'date_soutenance', 'pv_soutenance_id']);
        $stages = EtudiantStage::query()->whereIn('etudiant_id', $ids)->get(['structure']);

        $total = $etudiants->count();
        $acheves = $parcours->where('statut', EtudiantParcours::STATUT_ACHEVE)->count();
        $abandons = $parcours->where('statut', EtudiantParcours::STATUT_ABANDON)->count();
        $enEmploi = $etudiants->whereIn('situation_actuelle', ['emploi', 'entrepreneur'])->count();
        $situationConnue = $etudiants->whereIn('situation_actuelle', ['emploi', 'entrepreneur', 'recherche'])->count();
        $diplomesEtudiants = $parcours->where('statut', EtudiantParcours::STATUT_ACHEVE)->pluck('etudiant_id')->unique()->count();

        $pourcent = fn (int $part, int $tout) => $tout > 0 ? round($part * 100 / $tout, 1) : null;

        $kpis = [
            ['libelle' => 'Étudiants', 'valeur' => $total, 'icone' => 'bi-people', 'couleur' => 'primary', 'detail' => $etudiants->where('sexe', 'F')->count().' femmes · '.$etudiants->where('sexe', 'M')->count().' hommes'],
            ['libelle' => 'Parcours suivis', 'valeur' => $parcours->count(), 'icone' => 'bi-signpost-split', 'couleur' => 'info', 'detail' => $parcours->where('statut', EtudiantParcours::STATUT_EN_COURS)->count().' en cours'],
            ['libelle' => 'Diplômes achevés', 'valeur' => $acheves, 'icone' => 'bi-mortarboard', 'couleur' => 'success', 'detail' => $diplomesEtudiants.' étudiant(s) diplômé(s)'],
            ['libelle' => 'Achevés parmi les parcours terminés (achevés + abandons)', 'valeur' => ($t = $pourcent($acheves, $acheves + $abandons)) !== null ? $t.' %' : '—', 'icone' => 'bi-graph-up-arrow', 'couleur' => 'success', 'detail' => $abandons.' abandon(s)'],
            ['libelle' => "Taux d'insertion (en emploi parmi les situations connues)", 'valeur' => ($t = $pourcent($enEmploi, $situationConnue)) !== null ? $t.' %' : '—', 'icone' => 'bi-briefcase', 'couleur' => 'warning', 'detail' => $enEmploi.' en emploi sur '.$situationConnue.' situation(s) connue(s)'],
            ['libelle' => 'Stages', 'valeur' => $stages->count(), 'icone' => 'bi-building', 'couleur' => 'secondary', 'detail' => $stages->pluck('structure')->map(fn ($s) => $this->cle($s))->unique()->count().' structure(s)'],
        ];

        // Présentation en 4 blocs lisibles (« qui », « parcours »,
        // « devenir », « stages ») : chaque bloc donne son total puis sa
        // répartition complète, « non renseigné » compris, pour que les
        // pourcentages se lisent sans ambiguïté.
        $repartition = fn (array $parts) => collect($parts)->map(fn ($p) => $p + ['pourcent' => $pourcent($p['nombre'], array_sum(array_column($parts, 'nombre'))) ?? 0])->values()->all();
        $blocs = [
            [
                'titre' => 'Étudiants', 'icone' => 'bi-people', 'couleur' => 'primary', 'total' => $total,
                'phrase' => 'dossiers étudiants',
                'parts' => $repartition([
                    ['libelle' => 'Femmes', 'nombre' => $etudiants->where('sexe', 'F')->count(), 'couleur' => '#e0789a'],
                    ['libelle' => 'Hommes', 'nombre' => $etudiants->where('sexe', 'M')->count(), 'couleur' => '#1c4e80'],
                    ['libelle' => 'Sexe non renseigné', 'nombre' => $etudiants->whereNotIn('sexe', ['M', 'F'])->count(), 'couleur' => '#cbd5e1'],
                ]),
            ],
            [
                'titre' => 'Parcours', 'icone' => 'bi-signpost-split', 'couleur' => 'info', 'total' => $parcours->count(),
                'phrase' => 'parcours suivis (BTS, DTS, Licence, Master, Doctorat) — '.$diplomesEtudiants.' étudiant(s) ont au moins un diplôme',
                'parts' => $repartition([
                    ['libelle' => 'Achevés', 'nombre' => $acheves, 'couleur' => '#198754'],
                    ['libelle' => 'En cours', 'nombre' => $parcours->where('statut', EtudiantParcours::STATUT_EN_COURS)->count(), 'couleur' => '#0dcaf0'],
                    ['libelle' => 'Abandons', 'nombre' => $abandons, 'couleur' => '#adb5bd'],
                ]),
            ],
            [
                'titre' => 'Devenir', 'icone' => 'bi-briefcase', 'couleur' => 'success', 'total' => $total,
                'phrase' => ($situationConnue > 0 ? round($enEmploi * 100 / $situationConnue).' % en emploi parmi les '.$situationConnue.' dont la situation est connue' : 'situation actuelle des étudiants'),
                'parts' => $repartition([
                    ['libelle' => 'En emploi / entrepreneur', 'nombre' => $enEmploi, 'couleur' => '#198754'],
                    ['libelle' => "En recherche d'emploi", 'nombre' => $etudiants->where('situation_actuelle', 'recherche')->count(), 'couleur' => '#ffc107'],
                    ['libelle' => "Poursuite d'études", 'nombre' => $etudiants->where('situation_actuelle', 'etudes')->count(), 'couleur' => '#0dcaf0'],
                    ['libelle' => 'Non renseignée', 'nombre' => $etudiants->whereNotIn('situation_actuelle', ['emploi', 'entrepreneur', 'recherche', 'etudes'])->count(), 'couleur' => '#cbd5e1'],
                ]),
            ],
            [
                'titre' => 'Stages', 'icone' => 'bi-building', 'couleur' => 'secondary', 'total' => $stages->count(),
                'phrase' => 'stages dans '.$stages->pluck('structure')->map(fn ($s) => $this->cle($s))->unique()->count().' structures différentes',
                'parts' => $repartition([
                    ['libelle' => 'Étudiants avec au moins un stage', 'nombre' => $nbAvecStage = EtudiantStage::query()->whereIn('etudiant_id', $ids)->distinct()->count('etudiant_id'), 'couleur' => '#6f42c1'],
                    ['libelle' => 'Sans stage renseigné', 'nombre' => $total - $nbAvecStage, 'couleur' => '#cbd5e1'],
                ]),
            ],
        ];

        $parAnnee = $etudiants->whereNotNull('annee_entree')->groupBy('annee_entree')->sortKeys()
            ->map(fn (Collection $g) => [
                'M' => $g->where('sexe', 'M')->count(),
                'F' => $g->where('sexe', 'F')->count(),
                '?' => $g->whereNotIn('sexe', ['M', 'F'])->count(),
                'total' => $g->count(),
            ]);

        $compterStatuts = fn (Collection $g, string $libelle) => [
            'libelle' => $libelle,
            'acheve' => $a = $g->where('statut', EtudiantParcours::STATUT_ACHEVE)->count(),
            'en_cours' => $g->where('statut', EtudiantParcours::STATUT_EN_COURS)->count(),
            'abandon' => $ab = $g->where('statut', EtudiantParcours::STATUT_ABANDON)->count(),
            'total' => $g->count(),
            'taux' => $pourcent($a, $a + $ab),
        ];

        $parFiliere = $parcours->groupBy(fn ($p) => $p->filiere?->code ?? 'Sans filière')
            ->map(fn ($g, $code) => $compterStatuts($g, $g->first()->filiere?->libelle ? $code.' — '.$g->first()->filiere->libelle : $code))
            ->sortByDesc('total');

        $parDiplome = collect(EtudiantParcours::DIPLOMES)
            ->map(fn ($libelle, $cle) => $compterStatuts($parcours->where('diplome', $cle), $libelle))
            ->filter(fn ($l) => $l['total'] > 0);

        // Diplômés par année : année de soutenance (PV relié, sinon saisie),
        // à défaut année de fin du parcours.
        $diplomesParAnnee = $parcours->where('statut', EtudiantParcours::STATUT_ACHEVE)
            ->map(fn ($p) => $p->dateSoutenanceEffective()?->year ?? $p->annee_fin)
            ->filter()
            ->countBy()
            ->sortKeys();

        $devenir = collect(Etudiant::SITUATIONS)
            ->mapWithKeys(fn ($libelle, $cle) => [$libelle => $etudiants->where('situation_actuelle', $cle)->count()])
            ->put('Non renseignée', $etudiants->whereNull('situation_actuelle')->count());

        $statutsEntree = collect(Etudiant::STATUTS_ENTREE)
            ->mapWithKeys(fn ($libelle, $cle) => [$libelle => $etudiants->where('statut_entree', $cle)->count()])
            ->put('Non renseigné', $etudiants->whereNull('statut_entree')->count());

        return [
            'filtres' => $filtres,
            'kpis' => $kpis,
            'blocs' => $blocs,
            'parAnnee' => $parAnnee,
            'parFiliere' => $parFiliere,
            'parDiplome' => $parDiplome,
            'diplomesParAnnee' => $diplomesParAnnee,
            'devenir' => $devenir,
            'statutsEntree' => $statutsEntree,
            'employeurs' => $this->classement($etudiants->whereIn('situation_actuelle', ['emploi', 'entrepreneur'])->pluck('employeur_actuel')),
            'structuresStage' => $this->classement($stages->pluck('structure')),
        ];
    }

    /**
     * Les noms les plus fréquents (saisies libres : casse, accents et espaces
     * ignorés pour regrouper « SONABEL » et « Sonabel »), du plus au moins cité.
     *
     * @return Collection<string, int>
     */
    protected function classement(Collection $noms, int $limite = 20): Collection
    {
        return $noms->filter(fn ($n) => trim((string) $n) !== '')
            ->groupBy(fn ($n) => $this->cle($n))
            ->map(fn (Collection $g) => ['nom' => $g->countBy()->sortDesc()->keys()->first(), 'total' => $g->count()])
            ->sortByDesc('total')
            ->take($limite)
            ->mapWithKeys(fn ($l) => [$l['nom'] => $l['total']]);
    }

    protected function cle(?string $texte): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii((string) $texte))));
    }
}
