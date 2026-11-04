@extends('layouts.gestion')

@section('title', 'Statistiques de soutenance')

{{--
    Demande explicite du client ("un onglet ou bouton pour qu'on puisse
    avoir les statistiques de soutenance : nombre de soutenance, nombre de
    soutenance par niveau, nombre de mention bien, la liste des structures
    de stage, nombre de fois où une structure a accueilli nos étudiants,
    statistique sur les jurys... nombre de fois où le même président du
    jury est intervenu, statistique des diplômés par nationalité, nombre
    de diplôme retiré par niveau") — voir le docblock de
    App\Http\Controllers\PvSoutenanceController::statistiques() pour le
    détail des calculs (de simples agrégations SQL sur les colonnes déjà
    existantes, aucune donnée supplémentaire à saisir).

    ACTUALISATION (demande explicite du client, "actualise les statitistique
    des soutenance et permet qu'on ait une idée du nombre de diplomer par
    niveau et tout ce qui pourrais servir a l'avenir n'hesite pas a intégré
    le statistique") : ajout du nombre de diplômés par niveau (celui "Par
    niveau" existant comptait admis + ajournés confondus), du taux de
    réussite global, des diplômés par filière, d'une évolution par année, et
    des attestations de succès retirées par niveau (déjà suivi pour le
    diplôme, jamais pour l'attestation jusqu'ici).
--}}
@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Statistiques de soutenance</h1>
        <p class="text-muted small mb-0">Porte sur l'ensemble des PV de soutenance (hors corbeille).</p>
    </div>
    <a href="{{ route('gestion.pv-soutenances.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-2">
        <div class="card shadow-sm text-center h-100">
            <div class="card-body">
                <div class="text-muted small">Nombre de soutenances</div>
                <div class="display-6">{{ $total }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="card shadow-sm text-center h-100">
            <div class="card-body">
                <div class="text-muted small">Diplômés</div>
                <div class="display-6 text-success">{{ $nombreDiplomes }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-2">
        <div class="card shadow-sm text-center h-100">
            <div class="card-body">
                <div class="text-muted small">Taux de réussite</div>
                <div class="display-6">{{ $tauxReussite !== null ? $tauxReussite.' %' : '—' }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header header-primary d-flex align-items-center gap-2">
                <i class="bi bi-bar-chart-steps"></i> Par niveau (admis + ajournés)
            </div>
            <div class="card-body">
                @if ($parNiveau->isEmpty())
                    <span class="text-muted small">Aucune donnée.</span>
                @else
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($parNiveau as $niveau => $nombre)
                            <span class="badge {{ \App\Models\PvSoutenance::NIVEAUX[$niveau] ?? false ? 'bg-niveau-'.$niveau : 'text-bg-secondary' }} fs-6">
                                {{ \App\Models\PvSoutenance::NIVEAUX[$niveau] ?? $niveau }} : {{ $nombre }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header header-success d-flex align-items-center gap-2">
                <i class="bi bi-mortarboard"></i> Diplômés par niveau
            </div>
            <div class="card-body">
                <p class="text-muted small mb-2">Décision "Admis" uniquement — contrairement à "Par niveau" ci-dessus, qui compte aussi les ajournés.</p>
                @if ($diplomesParNiveau->isEmpty())
                    <span class="text-muted small">Aucune donnée.</span>
                @else
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($diplomesParNiveau as $niveau => $nombre)
                            <span class="badge text-bg-success fs-6">
                                {{ \App\Models\PvSoutenance::NIVEAUX[$niveau] ?? $niveau }} : {{ $nombre }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header header-accent d-flex align-items-center gap-2">
                <i class="bi bi-diagram-3"></i> Diplômés par filière
            </div>
            <div class="card-body">
                <p class="text-muted small mb-0">Admis uniquement, filière renseignée.</p>
            </div>
            <div class="table-responsive" style="max-height: 300px; overflow-y: auto;">
                <table class="table align-middle mb-0">
                    <tbody>
                        @forelse ($diplomesParFiliere as $filiere => $nombre)
                            <tr>
                                <td>{{ $filiere }}</td>
                                <td class="text-end fw-semibold">{{ $nombre }}</td>
                            </tr>
                        @empty
                            <tr><td class="text-muted small">Aucune donnée.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2">
        <i class="bi bi-graph-up"></i> Évolution par année (date de soutenance)
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Année</th>
                    <th class="text-end">Soutenances</th>
                    <th class="text-end">Diplômés</th>
                    <th class="text-end">Taux de réussite</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($parAnnee as $annee => $donnees)
                    <tr>
                        <td>{{ $annee }}</td>
                        <td class="text-end">{{ $donnees['total'] }}</td>
                        <td class="text-end">{{ $donnees['diplomes'] }}</td>
                        <td class="text-end">{{ $donnees['total'] > 0 ? round($donnees['diplomes'] / $donnees['total'] * 100, 1).' %' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted small">Aucune donnée.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header header-info d-flex align-items-center gap-2">
                <i class="bi bi-award"></i> Par mention
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <tbody>
                        @forelse ($parMention as $mention => $nombre)
                            <tr @if ($mention === \App\Models\PvSoutenance::MENTION_BIEN) class="table-success" @endif>
                                <td>{{ \App\Models\PvSoutenance::MENTIONS[$mention] ?? $mention }}</td>
                                <td class="text-end fw-semibold">{{ $nombre }}</td>
                            </tr>
                        @empty
                            <tr><td class="text-muted small">Aucune donnée.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header header-accent d-flex align-items-center gap-2">
                <i class="bi bi-globe"></i> Diplômés par nationalité
            </div>
            <div class="card-body">
                <p class="text-muted small">Admis uniquement, nationalité renseignée.</p>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <tbody>
                        @forelse ($diplomesParNationalite as $nationalite => $nombre)
                            <tr>
                                <td>{{ $nationalite }}</td>
                                <td class="text-end fw-semibold">{{ $nombre }}</td>
                            </tr>
                        @empty
                            <tr><td class="text-muted small">Aucune donnée.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header header-success d-flex align-items-center gap-2">
                <i class="bi bi-building"></i> Structures de stage
            </div>
            <div class="card-body">
                <p class="text-muted small mb-0">Liste des structures d'accueil, et nombre de fois où chacune a accueilli un(e) étudiant(e).</p>
            </div>
            <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                <table class="table align-middle mb-0">
                    <tbody>
                        @forelse ($structuresStage as $structure => $nombre)
                            <tr>
                                <td>{{ $structure }}</td>
                                <td class="text-end fw-semibold">{{ $nombre }}</td>
                            </tr>
                        @empty
                            <tr><td class="text-muted small">Aucune structure de stage renseignée.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header header-primary d-flex align-items-center gap-2">
                <i class="bi bi-people"></i> Jurys — présidents
            </div>
            <div class="card-body">
                <p class="text-muted small mb-0">Nombre de fois où chaque président de jury est intervenu.</p>
            </div>
            <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                <table class="table align-middle mb-0">
                    <tbody>
                        @forelse ($jurysPresidents as $president => $nombre)
                            <tr>
                                <td>{{ $president }}</td>
                                <td class="text-end fw-semibold">{{ $nombre }}</td>
                            </tr>
                        @empty
                            <tr><td class="text-muted small">Aucune donnée.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header header-info d-flex align-items-center gap-2">
                <i class="bi bi-person-check"></i> Diplômes retirés par niveau
            </div>
            <div class="card-body">
                @if ($diplomesRetiresParNiveau->isEmpty())
                    <span class="text-muted small">Aucun diplôme retiré pour l'instant.</span>
                @else
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($diplomesRetiresParNiveau as $niveau => $nombre)
                            <span class="badge text-bg-success fs-6">
                                {{ \App\Models\PvSoutenance::NIVEAUX[$niveau] ?? $niveau }} : {{ $nombre }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header header-info d-flex align-items-center gap-2">
                <i class="bi bi-patch-check"></i> Attestations de succès retirées par niveau
            </div>
            <div class="card-body">
                @if ($attestationsRetireesParNiveau->isEmpty())
                    <span class="text-muted small">Aucune attestation retirée pour l'instant.</span>
                @else
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($attestationsRetireesParNiveau as $niveau => $nombre)
                            <span class="badge text-bg-success fs-6">
                                {{ \App\Models\PvSoutenance::NIVEAUX[$niveau] ?? $niveau }} : {{ $nombre }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
