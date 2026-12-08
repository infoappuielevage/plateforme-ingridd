@extends('layouts.gestion')

@section('title', 'Statistiques des étudiants')

{{--
    Statistiques des étudiants (07/12/2026) — voir
    App\Http\Controllers\StatistiqueEtudiantController (calculs, filtres).
    Graphiques Chart.js (même bibliothèque que le tableau de bord), chaque
    graphique accompagné de son tableau de chiffres.
--}}

@push('styles')
<style>
    .stats-etudiants .tuile-kpi { border: 0; border-radius: .8rem; height: 100%; }
    .stats-etudiants .tuile-kpi .icone { width: 42px; height: 42px; border-radius: .65rem; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; flex-shrink: 0; }
    .stats-etudiants .tuile-kpi .valeur { font-size: 1.55rem; font-weight: 700; line-height: 1.1; }
    .stats-etudiants .zone-graphique { position: relative; height: 280px; }
    .stats-etudiants .zone-graphique.petite { height: 240px; }
    .stats-etudiants .card-header { font-weight: 600; }
    .stats-etudiants .barre-progression { height: 8px; }
</style>
@endpush

@section('content')
@php
    $filtreActif = collect($filtres)->filter()->isNotEmpty();
    $diplomeLibelle = fn ($cle) => \App\Models\EtudiantParcours::DIPLOMES[$cle] ?? $cle;
@endphp
<div class="stats-etudiants">
    <div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-0">Statistiques des étudiants</h1>
            <p class="text-muted small mb-0">
                Effectifs, parcours, diplômés, devenir et stages — calculés à partir des dossiers étudiants{{ $filtreActif ? ' (filtrés)' : '' }}.
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('gestion.statistiques-etudiants.export', request()->query()) }}" class="btn btn-outline-secondary">
                <i class="bi bi-file-earmark-excel"></i> Exporter (Excel)
            </a>
            <a href="{{ route('gestion.etudiants.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-person-vcard"></i> Dossiers
            </a>
        </div>
    </div>

    {{-- Filtres : appliqués à tous les chiffres de la page. --}}
    <div class="card shadow-sm p-3 mb-3">
        <form method="GET" class="row g-2 align-items-end" id="formFiltresStats">
            <div class="col-6 col-md-3">
                <label class="form-label small">Année d'entrée</label>
                <select name="annee_entree" class="form-select filtre-auto">
                    <option value="">Toutes</option>
                    @foreach ($anneesEntree as $annee)
                        <option value="{{ $annee }}" @selected((int) $filtres['annee_entree'] === (int) $annee)>{{ $annee }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small">Sexe</label>
                <select name="sexe" class="form-select filtre-auto">
                    <option value="">Tous</option>
                    <option value="F" @selected($filtres['sexe'] === 'F')>Femmes</option>
                    <option value="M" @selected($filtres['sexe'] === 'M')>Hommes</option>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small">Filière (parcours)</label>
                <select name="filiere_id" class="form-select filtre-auto">
                    <option value="">Toutes</option>
                    @foreach ($filieres as $filiere)
                        <option value="{{ $filiere->id }}" @selected($filtres['filiere_id'] === $filiere->id)>{{ $filiere->code }} — {{ $filiere->libelle }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small">Diplôme</label>
                <select name="diplome" class="form-select filtre-auto">
                    <option value="">Tous</option>
                    @foreach (\App\Models\EtudiantParcours::DIPLOMES as $cle => $libelle)
                        <option value="{{ $cle }}" @selected($filtres['diplome'] === $cle)>{{ $libelle }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                @if ($filtreActif)
                    <a href="{{ route('gestion.statistiques-etudiants.index') }}" class="btn btn-outline-secondary w-100">
                        <i class="bi bi-arrow-clockwise"></i> Tout afficher
                    </a>
                @endif
            </div>
        </form>
    </div>

    {{-- Vue d'ensemble : 4 blocs, chacun avec son total et sa répartition complète. --}}
    <div class="row g-3 mb-3">
        @foreach ($blocs as $bloc)
            <div class="col-md-6 col-xl-3">
                <div class="card shadow-sm tuile-kpi">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <div class="icone bg-{{ $bloc['couleur'] }}-subtle text-{{ $bloc['couleur'] }}-emphasis"><i class="bi {{ $bloc['icone'] }}"></i></div>
                            <div class="fw-semibold">{{ $bloc['titre'] }}</div>
                        </div>
                        <div class="valeur text-nowrap">{{ number_format($bloc['total'], 0, ',', ' ') }}</div>
                        <div class="small text-muted mb-2">{{ $bloc['phrase'] }}</div>
                        <div class="progress mb-2" style="height: 10px;" role="img" aria-label="Répartition">
                            @foreach ($bloc['parts'] as $part)
                                @if ($part['nombre'] > 0)
                                    <div class="progress-bar" style="width: {{ $part['pourcent'] }}%; background-color: {{ $part['couleur'] }};" title="{{ $part['libelle'] }} : {{ $part['nombre'] }} ({{ $part['pourcent'] }} %)"></div>
                                @endif
                            @endforeach
                        </div>
                        <ul class="list-unstyled small mb-0">
                            @foreach ($bloc['parts'] as $part)
                                <li class="d-flex justify-content-between gap-2">
                                    <span><span class="d-inline-block rounded-circle me-1" style="width: .6rem; height: .6rem; background-color: {{ $part['couleur'] }};"></span>{{ $part['libelle'] }}</span>
                                    <span class="text-nowrap"><strong>{{ number_format($part['nombre'], 0, ',', ' ') }}</strong> <span class="text-muted">({{ $part['pourcent'] }} %)</span></span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        {{-- Effectifs par année d'entrée --}}
        <div class="col-xl-8">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-transparent"><i class="bi bi-calendar3"></i> Étudiants par année d'entrée</div>
                <div class="card-body">
                    @if ($parAnnee->isEmpty())
                        <p class="text-muted small mb-0">Aucune année d'entrée renseignée.</p>
                    @else
                        <div class="zone-graphique"><canvas id="grapheAnnees"></canvas></div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Statut à l'entrée --}}
        <div class="col-xl-4">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-transparent"><i class="bi bi-box-arrow-in-right"></i> Statut à l'entrée</div>
                <div class="card-body">
                    @if ($statutsEntree->sum() === 0)
                        <p class="text-muted small mb-0">Aucune donnée.</p>
                    @else
                        <div class="zone-graphique petite"><canvas id="grapheStatutsEntree"></canvas></div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Parcours par filière --}}
        <div class="col-xl-7">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-transparent">
                    <i class="bi bi-diagram-3"></i> Parcours par filière
                    <div class="small text-muted fw-normal">Réussite = parcours achevés sur parcours terminés (achevés + abandons).</div>
                </div>
                <div class="table-responsive" style="max-height: none;">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Filière</th>
                                <th class="text-end">Achevés</th>
                                <th class="text-end">En cours</th>
                                <th class="text-end">Abandons</th>
                                <th class="text-end">Total</th>
                                <th style="width: 28%;" title="Achevés divisés par (achevés + abandons) : les parcours en cours ne comptent pas">Réussite <i class="bi bi-info-circle"></i></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($parFiliere as $ligne)
                                <tr>
                                    <td class="fw-semibold">{{ $ligne['libelle'] }}</td>
                                    <td class="text-end text-success">{{ $ligne['acheve'] }}</td>
                                    <td class="text-end text-info-emphasis">{{ $ligne['en_cours'] }}</td>
                                    <td class="text-end text-secondary">{{ $ligne['abandon'] }}</td>
                                    <td class="text-end fw-bold">{{ $ligne['total'] }}</td>
                                    <td>
                                        @if ($ligne['taux'] !== null)
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="progress flex-grow-1 barre-progression"><div class="progress-bar bg-success" style="width: {{ $ligne['taux'] }}%"></div></div>
                                                <span class="small">{{ $ligne['taux'] }} %</span>
                                            </div>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-muted small">Aucun parcours.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Parcours par diplôme --}}
        <div class="col-xl-5">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-transparent"><i class="bi bi-mortarboard"></i> Parcours par diplôme</div>
                <div class="card-body">
                    @if ($parDiplome->isEmpty())
                        <p class="text-muted small mb-0">Aucun parcours.</p>
                    @else
                        <div class="zone-graphique"><canvas id="grapheDiplomes"></canvas></div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Diplômés par année --}}
        <div class="col-xl-7">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-transparent"><i class="bi bi-graph-up"></i> Diplômes achevés par année de soutenance <span class="small text-muted fw-normal">(à défaut, année de fin du parcours)</span></div>
                <div class="card-body">
                    @if ($diplomesParAnnee->isEmpty())
                        <p class="text-muted small mb-0">Aucune date de soutenance renseignée.</p>
                    @else
                        <div class="zone-graphique"><canvas id="grapheDiplomesAnnee"></canvas></div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Devenir --}}
        <div class="col-xl-5">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-transparent"><i class="bi bi-briefcase"></i> Devenir des étudiants</div>
                <div class="card-body">
                    @if ($devenir->sum() === 0)
                        <p class="text-muted small mb-0">Aucune situation renseignée.</p>
                    @else
                        <div class="zone-graphique petite"><canvas id="grapheDevenir"></canvas></div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Employeurs et stages --}}
        @foreach ([
            ['bi-building-check', 'Principaux employeurs', $employeurs, 'Employeur', 'Étudiants', 'Aucun employeur renseigné.'],
            ['bi-building', "Structures d'accueil en stage", $structuresStage, 'Structure', 'Stages', 'Aucun stage renseigné.'],
        ] as [$icone, $titre, $classement, $colonne, $unite, $vide])
            <div class="col-xl-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-transparent"><i class="bi {{ $icone }}"></i> {{ $titre }} <span class="text-muted small fw-normal">(20 premiers)</span></div>
                    <div class="table-responsive" style="max-height: 420px;">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr><th style="width: 2.5rem;">#</th><th>{{ $colonne }}</th><th class="text-end">{{ $unite }}</th></tr>
                            </thead>
                            <tbody>
                                @php $maximum = max(1, (int) $classement->max()); @endphp
                                @forelse ($classement as $nom => $nombre)
                                    <tr>
                                        <td class="text-muted">{{ $loop->iteration }}</td>
                                        <td>
                                            {{ $nom }}
                                            <div class="progress barre-progression mt-1"><div class="progress-bar" style="width: {{ round($nombre * 100 / $maximum) }}%"></div></div>
                                        </td>
                                        <td class="text-end fw-semibold">{{ $nombre }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-muted small">{{ $vide }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>

@php
    $donneesGraphiques = [
        'annees' => [
            'labels' => $parAnnee->keys()->map(fn ($a) => (string) $a)->values(),
            'F' => $parAnnee->pluck('F')->values(),
            'M' => $parAnnee->pluck('M')->values(),
            'X' => $parAnnee->pluck('?')->values(),
        ],
        'diplomes' => [
            'labels' => $parDiplome->pluck('libelle')->values(),
            'acheve' => $parDiplome->pluck('acheve')->values(),
            'en_cours' => $parDiplome->pluck('en_cours')->values(),
            'abandon' => $parDiplome->pluck('abandon')->values(),
        ],
        'diplomesAnnee' => ['labels' => $diplomesParAnnee->keys()->map(fn ($a) => (string) $a)->values(), 'valeurs' => $diplomesParAnnee->values()],
        'devenir' => ['labels' => $devenir->keys()->values(), 'valeurs' => $devenir->values()],
        'statutsEntree' => ['labels' => $statutsEntree->keys()->values(), 'valeurs' => $statutsEntree->values()],
    ];
@endphp
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
    document.querySelectorAll('#formFiltresStats .filtre-auto').forEach(function (s) {
        s.addEventListener('change', function () { document.getElementById('formFiltresStats').submit(); });
    });

    (function () {
        if (! window.Chart) return;
        const d = @json($donneesGraphiques);
        const sombre = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        const texte = sombre ? '#cbd5e1' : '#334155';
        const grille = sombre ? 'rgba(255,255,255,.08)' : 'rgba(18,58,94,.08)';
        Chart.defaults.color = texte;
        Chart.defaults.font.family = "'Plus Jakarta Sans', sans-serif";
        const axes = function (empile) {
            return {
                x: { stacked: empile, grid: { color: grille } },
                y: { stacked: empile, beginAtZero: true, grid: { color: grille }, ticks: { precision: 0 } },
            };
        };
        const dessiner = function (id, config) {
            const c = document.getElementById(id);
            if (c) new Chart(c, Object.assign({ options: {} }, config));
        };

        dessiner('grapheAnnees', {
            type: 'bar',
            data: {
                labels: d.annees.labels,
                datasets: [
                    { label: 'Femmes', data: d.annees.F, backgroundColor: '#e0789a' },
                    { label: 'Hommes', data: d.annees.M, backgroundColor: '#1c4e80' },
                    { label: 'Non renseigné', data: d.annees.X, backgroundColor: '#cbd5e1' },
                ],
            },
            options: { responsive: true, maintainAspectRatio: false, scales: axes(true), plugins: { legend: { position: 'bottom' } } },
        });

        dessiner('grapheDiplomes', {
            type: 'bar',
            data: {
                labels: d.diplomes.labels,
                datasets: [
                    { label: 'Achevés', data: d.diplomes.acheve, backgroundColor: '#198754' },
                    { label: 'En cours', data: d.diplomes.en_cours, backgroundColor: '#0dcaf0' },
                    { label: 'Abandons', data: d.diplomes.abandon, backgroundColor: '#adb5bd' },
                ],
            },
            options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, scales: axes(true), plugins: { legend: { position: 'bottom' } } },
        });

        dessiner('grapheDiplomesAnnee', {
            type: 'line',
            data: {
                labels: d.diplomesAnnee.labels,
                datasets: [{ label: 'Diplômes achevés', data: d.diplomesAnnee.valeurs, borderColor: '#f0a04b', backgroundColor: 'rgba(240,160,75,.18)', fill: true, tension: .3, pointRadius: 4 }],
            },
            options: { responsive: true, maintainAspectRatio: false, scales: axes(false), plugins: { legend: { display: false } } },
        });

        const camembert = function (id, donnees, couleurs) {
            dessiner(id, {
                type: 'doughnut',
                data: { labels: donnees.labels, datasets: [{ data: donnees.valeurs, backgroundColor: couleurs, borderWidth: 2, borderColor: sombre ? '#1e293b' : '#fff' }] },
                options: { responsive: true, maintainAspectRatio: false, cutout: '58%', plugins: { legend: { position: 'right' } } },
            });
        };
        camembert('grapheDevenir', d.devenir, ['#198754', '#ffc107', '#0dcaf0', '#6f42c1', '#adb5bd', '#dee2e6']);
        camembert('grapheStatutsEntree', d.statutsEntree, ['#1c4e80', '#f0a04b', '#6f42c1', '#dee2e6']);
    })();
</script>
@endsection
