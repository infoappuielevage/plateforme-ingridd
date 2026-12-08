@extends('layouts.gestion')

@section('title', 'Tableau de bord')

@section('content')
{{--
    Tableau de bord allégé le 07/12/2026 (demande du client : « arranger les
    autres pages comme la page de sauvegarde »). Rien n'est supprimé de ce que
    le client avait demandé (« Mon compte », droits d'accès, calendrier,
    raccourcis, vue d'ensemble, graphiques), mais seul l'essentiel s'affiche
    d'office :
      1. en-tête : salutation, rôle, dernière connexion ; boutons Calendrier,
         Mes droits, Mon profil (le calendrier et le tableau des droits
         s'ouvrent à la demande) ;
      2. alertes et actions, en pastilles compactes ;
      3. chiffres clés (vue d'ensemble de la plateforme + documents) ;
      4. documents récents à gauche ; état de la plateforme (stockage,
         corbeille, sauvegarde) et accès rapides à droite ;
      5. statistiques des documents (graphiques), repliées par défaut.
    La carte « Types actifs » (un réglage, pas un indicateur) a été retirée.
--}}
@php
    $libellesSysteme = ['Espace de stockage', 'En corbeille'];
    $cartesSysteme = collect($cartes)->filter(fn ($c) => in_array($c['label'], $libellesSysteme, true))->values();
    $cartesChiffres = collect($cartes)->reject(fn ($c) => in_array($c['label'], $libellesSysteme, true))->values();
    $prenom = \Illuminate\Support\Str::of($monCompte['nom'])->explode(' ')->first();
@endphp

<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div class="d-flex align-items-center gap-3">
        <span class="rounded-circle bg-white text-primary d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width:44px;height:44px;font-size:1.05rem;">
            {{ \Illuminate\Support\Str::of($monCompte['nom'])->substr(0, 1) }}
        </span>
        <div>
            <h1 class="h3 mb-0">Bonjour, {{ $prenom }}</h1>
            <div class="small text-white" style="opacity: .85;">
                <span class="fw-semibold">{{ $monCompte['nom'] }}</span>
                · <span class="badge bg-light text-dark">{{ $monCompte['roleLibelle'] }}</span>
                · {{ ucfirst(now()->translatedFormat('l j F Y')) }}
                · Dernière connexion : {{ $monCompte['derniereConnexionAt']?->format('d/m/Y H:i') ?? 'Jamais' }}
            </div>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#tdbCalendrier" aria-expanded="false">
            <i class="bi bi-calendar3"></i> Calendrier
        </button>
        @unless ($tableauDeBordSimplifie)
            <button type="button" class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#tdbDroits" aria-expanded="false">
                <i class="bi bi-shield-lock"></i> Mes droits
            </button>
        @endunless
        <a href="{{ route('gestion.profil.edit') }}" class="btn btn-sm btn-light">
            <i class="bi bi-person-gear"></i> Mon profil
        </a>
    </div>
</div>

<div class="collapse mb-3" id="tdbCalendrier">
    <div class="card shadow-sm" style="max-width: 420px;">
        <div class="card-body">
            <h2 class="h6 mb-2"><i class="bi bi-calendar3"></i> {{ $calendrier['libelleMois'] }}</h2>
            <table class="table table-sm text-center mb-0 ingridd-calendrier">
                <thead>
                    <tr>
                        <th>Lun</th><th>Mar</th><th>Mer</th><th>Jeu</th><th>Ven</th>
                        <th class="ingridd-calendrier-weekend">Sam</th>
                        <th class="ingridd-calendrier-weekend">Dim</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($calendrier['semaines'] as $semaine)
                        <tr>
                            @foreach ($semaine as $index => $jour)
                                <td class="{{ $jour && $jour['estAujourdhui'] ? 'ingridd-calendrier-aujourdhui' : (in_array($index, [5, 6], true) ? 'ingridd-calendrier-weekend' : '') }}">
                                    @if ($jour)
                                        <span class="ingridd-calendrier-jour-numero">{{ $jour['numero'] }}</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

@unless ($tableauDeBordSimplifie)
    <div class="collapse mb-3" id="tdbDroits">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h6 d-flex align-items-center gap-2">
                    <i class="bi bi-shield-lock"></i> Mes droits d'accès
                    @if ($monCompte['estAdmin'])
                        <span class="badge text-bg-success">Accès complet</span>
                    @else
                        @php
                            $nombreRessourcesAutorisees = collect(\App\Support\ResourceAccess::RESSOURCES)->keys()
                                ->filter(fn ($cle) => collect(data_get($monCompte['permissions'], $cle, []))->contains(true))
                                ->count();
                        @endphp
                        <span class="badge text-bg-info">{{ $nombreRessourcesAutorisees }} / {{ count(\App\Support\ResourceAccess::RESSOURCES) }} ressources</span>
                    @endif
                </h2>
                @if ($monCompte['estAdmin'])
                    <p class="text-muted small mb-0">
                        <i class="bi bi-shield-check text-success"></i>
                        Accès complet à toutes les fonctionnalités de la plateforme.
                    </p>
                @else
                    <div class="table-responsive" style="max-height: 360px;">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Ressource</th>
                                    @foreach (\App\Support\ResourceAccess::ACTIONS as $libelleAction)
                                        <th class="text-center">{{ $libelleAction }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach (\App\Support\ResourceAccess::RESSOURCES as $cle => $libelle)
                                    @continue(! collect(data_get($monCompte['permissions'], $cle, []))->contains(true))
                                    <tr>
                                        <td>
                                            <i class="bi {{ \App\Support\ResourceAccess::ICONES[$cle] ?? 'bi-ui-checks' }} text-muted me-1"></i>
                                            {{ $libelle }}
                                        </td>
                                        @foreach (\App\Support\ResourceAccess::ACTIONS as $action => $libelleAction)
                                            <td class="text-center">
                                                @if ($cle === 'audit_logs' && $action !== 'view')
                                                    <span class="text-muted">—</span>
                                                @elseif (data_get($monCompte['permissions'], "{$cle}.{$action}", false))
                                                    <i class="bi bi-check-circle-fill text-success"></i>
                                                @else
                                                    <i class="bi bi-dash text-muted"></i>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="form-text">Seuls les écrans auxquels vous avez au moins un droit sont listés.</div>
                @endif
            </div>
        </div>
    </div>
@endunless

@if (count($alertesActions) > 0)
    <div class="d-flex flex-wrap gap-2 mb-3" aria-label="Alertes et actions à faire">
        @foreach ($alertesActions as $alerte)
            @php $balise = $alerte['lien'] ? 'a' : 'span'; @endphp
            <{{ $balise }} @if ($alerte['lien']) href="{{ $alerte['lien'] }}" @endif
                class="d-inline-flex align-items-center gap-2 px-3 py-2 rounded-pill border border-warning-subtle bg-warning-subtle text-warning-emphasis text-decoration-none small fw-semibold"
                title="{{ $alerte['description'] }}">
                <i class="bi {{ $alerte['icone'] }}"></i> {{ $alerte['label'] }}
            </{{ $balise }}>
        @endforeach
    </div>
@endif

@if ($tableauDeBordSimplifie)
    <p class="text-muted small"><i class="bi bi-info-circle"></i> Ce compte sert uniquement à gérer votre dossier personnel.</p>
@endif

@php $chiffres = collect($apercuPlateforme)->map(fn ($c) => $c + ['lien' => null, 'alerte' => false])->concat($cartesChiffres); @endphp
@if ($chiffres->isNotEmpty())
    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-3 mb-4 stagger">
        @foreach ($chiffres as $carte)
            <div class="col">
                @if (! empty($carte['lien']))
                    <a href="{{ $carte['lien'] }}" class="text-decoration-none d-block h-100">
                @endif
                    <div class="card stat-card h-100">
                        <div class="card-body py-3">
                            <div class="d-flex align-items-center justify-content-between">
                                <span class="small text-muted">{{ $carte['label'] }}</span>
                                <i class="bi {{ $carte['icone'] }} text-muted"></i>
                            </div>
                            <div class="fs-3 fw-bold {{ ($carte['alerte'] ?? false) ? 'text-danger' : 'text-primary' }} count-up">{{ $carte['valeur'] }}</div>
                            @if (! empty($carte['description']))
                                <div class="small text-muted">{{ $carte['description'] }}</div>
                            @endif
                        </div>
                    </div>
                @if (! empty($carte['lien']))
                    </a>
                @endif
            </div>
        @endforeach
    </div>
@endif

@if ($suiviEtudiants)
    {{-- Suivi des étudiants (07/12/2026) : l'essentiel de l'écran Statistiques des étudiants. --}}
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h6 mb-0"><i class="bi bi-mortarboard-fill"></i> Suivi des étudiants</h2>
                <a href="{{ route('gestion.statistiques-etudiants.index') }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-bar-chart-line"></i> Voir toutes les statistiques
                </a>
            </div>
            <div class="row g-3">
                @foreach ($suiviEtudiants as $chiffre)
                    <div class="col-6 col-lg-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="rounded-3 d-flex align-items-center justify-content-center bg-{{ $chiffre['couleur'] }}-subtle text-{{ $chiffre['couleur'] }}-emphasis flex-shrink-0" style="width: 44px; height: 44px; font-size: 1.25rem;">
                                <i class="bi {{ $chiffre['icone'] }}"></i>
                            </div>
                            <div>
                                <div class="fs-4 fw-bold lh-1">{{ $chiffre['valeur'] }} <span class="fs-6 fw-semibold">{{ $chiffre['libelle'] }}</span></div>
                                <div class="small text-muted">{{ $chiffre['detail'] }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endif

<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h6 mb-0"><i class="bi bi-clock-history"></i> Documents récemment ajoutés</h2>
                    @if (\App\Support\ResourceAccess::can('documents', 'view'))
                        <a href="{{ route('gestion.documents.index') }}" class="small">Tous les documents</a>
                    @endif
                </div>
                @if ($documentsRecents->isEmpty())
                    <div class="empty-state py-4"><i class="bi bi-inbox"></i>Aucun document pour le moment.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Fichier</th>
                                    <th>Type</th>
                                    <th class="d-none d-md-table-cell">Ajouté par</th>
                                    <th class="text-end">Le</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($documentsRecents as $document)
                                    <tr>
                                        <td class="text-truncate" style="max-width: 260px;" title="{{ $document->nom_original }}">{{ $document->nom_original }}</td>
                                        <td class="small">{{ $document->typeDocument?->libelle }}@if ($document->sousTypeDocument)<span class="text-muted"> · {{ $document->sousTypeDocument->libelle }}</span>@endif</td>
                                        <td class="small d-none d-md-table-cell">{{ $document->uploadePar?->name }}</td>
                                        <td class="small text-end text-nowrap text-muted">{{ $document->created_at->format('d/m/Y H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-4 d-flex flex-column gap-3">
        @if ($cartesSysteme->isNotEmpty() || $derniereSauvegarde)
            <div class="card shadow-sm">
                <div class="card-body">
                    <h2 class="h6 mb-2"><i class="bi bi-hdd-stack"></i> État de la plateforme</h2>
                    <ul class="list-unstyled small mb-0">
                        @foreach ($cartesSysteme as $carte)
                            <li class="d-flex justify-content-between gap-2 py-2 border-bottom">
                                <span>
                                    @if (! empty($carte['lien']))<a href="{{ $carte['lien'] }}">{{ $carte['label'] }}</a>@else{{ $carte['label'] }}@endif
                                    @if (! empty($carte['description']))<div class="text-muted">{{ $carte['description'] }}</div>@endif
                                </span>
                                <strong class="{{ ($carte['alerte'] ?? false) ? 'text-danger' : '' }} text-nowrap">{{ $carte['valeur'] }}</strong>
                            </li>
                        @endforeach
                        @if ($derniereSauvegarde)
                            <li class="d-flex justify-content-between gap-2 py-2">
                                <span>
                                    <a href="{{ route('gestion.sauvegardes.index') }}">Dernière sauvegarde</a>
                                    <div class="text-muted">{{ $derniereSauvegarde['description'] }}</div>
                                </span>
                                <strong class="{{ $derniereSauvegarde['alerte'] ? 'text-danger' : '' }} text-nowrap">{{ $derniereSauvegarde['valeur'] }}</strong>
                            </li>
                        @endif
                    </ul>
                </div>
            </div>
        @endif

        @if (count($raccourcisRapides) > 0)
            <div class="card shadow-sm">
                <div class="card-body">
                    <h2 class="h6 mb-2"><i class="bi bi-lightning-charge"></i> Accès rapides</h2>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($raccourcisRapides as $raccourci)
                            <a href="{{ $raccourci['lien'] }}" class="btn btn-sm btn-light border">
                                <i class="bi {{ $raccourci['icone'] }}"></i> {{ $raccourci['label'] }}
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>

@if (\App\Support\ResourceAccess::can('documents', 'view') && count($graphiques) > 0)
    <div class="card shadow-sm mb-4">
        <div class="card-body py-2">
            <button type="button" class="btn btn-link text-decoration-none p-0 d-flex align-items-center gap-2 w-100 text-start"
                    data-bs-toggle="collapse" data-bs-target="#tdbGraphiques" aria-expanded="false" id="tdbBoutonGraphiques">
                <i class="bi bi-bar-chart-line"></i>
                <span class="fw-semibold">Statistiques des documents</span>
                <span class="small text-muted">({{ count($graphiques) }} graphiques)</span>
                <i class="bi bi-chevron-down ms-auto"></i>
            </button>
        </div>
        <div class="collapse" id="tdbGraphiques">
            <div class="card-body pt-0">
                <div class="row g-3">
                    @foreach ($graphiques as $cle => $graphique)
                        <div class="col-12 col-lg-6">
                            <h3 class="h6 small fw-semibold mb-2">{{ $graphique['titre'] }}</h3>
                            @if (count($graphique['donnees']) > 0 && array_sum($graphique['donnees']) > 0)
                                <div style="height: 240px;">
                                    <canvas id="graphique-{{ $cle }}"></canvas>
                                </div>
                            @else
                                <div class="empty-state text-center py-4">
                                    <i class="bi bi-bar-chart text-muted"></i>
                                    <p class="text-muted small mb-0">Pas encore de données.</p>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
@endif
@endsection

@if (\App\Support\ResourceAccess::can('documents', 'view') && count($graphiques) > 0)
    @section('scripts')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
        <script>
            (function () {
                const graphiques = @json($graphiques);
                const estSombre = () => document.documentElement.getAttribute('data-bs-theme') === 'dark';
                const couleurTexte = () => estSombre() ? '#e5e7eb' : '#374151';
                const couleurGrille = () => estSombre() ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.06)';

                let dessines = false;
                const bloc = document.getElementById('tdbGraphiques');
                const dessiner = function () {
                    if (dessines) return;
                    dessines = true;
                Object.entries(graphiques).forEach(function ([cle, graphique]) {
                    if (! graphique.donnees.length || graphique.donnees.reduce((a, b) => a + b, 0) === 0) {
                        return;
                    }

                    const canevas = document.getElementById('graphique-' + cle);
                    if (! canevas) return;

                    new Chart(canevas, {
                        type: graphique.type,
                        data: {
                            labels: graphique.labels,
                            datasets: [{
                                label: graphique.titre,
                                data: graphique.donnees,
                                backgroundColor: graphique.couleurs,
                                borderColor: graphique.type === 'line' ? graphique.couleurs : undefined,
                                fill: graphique.type === 'line',
                                tension: graphique.type === 'line' ? 0.3 : undefined,
                            }],
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    display: graphique.type !== 'line' && graphique.type !== 'bar',
                                    labels: { color: couleurTexte() },
                                },
                            },
                            scales: (graphique.type === 'line' || graphique.type === 'bar') ? {
                                x: { ticks: { color: couleurTexte() }, grid: { color: couleurGrille() } },
                                y: { ticks: { color: couleurTexte() }, grid: { color: couleurGrille() }, beginAtZero: true },
                            } : undefined,
                        },
                    });
                });
                };

                // Section repliée par défaut ; son état (ouverte/fermée) est
                // retenu d'une visite à l'autre.
                if (bloc) {
                    bloc.addEventListener('shown.bs.collapse', function () {
                        dessiner();
                        try { localStorage.setItem('tdbGraphiquesOuverts', '1'); } catch (e) {}
                    });
                    bloc.addEventListener('hidden.bs.collapse', function () {
                        try { localStorage.removeItem('tdbGraphiquesOuverts'); } catch (e) {}
                    });
                    let ouvert = false;
                    try { ouvert = localStorage.getItem('tdbGraphiquesOuverts') === '1'; } catch (e) {}
                    if (ouvert) { bloc.classList.add('show'); dessiner(); }
                }
            })();
        </script>
    @endsection
@endif
