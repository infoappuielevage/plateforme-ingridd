@extends('layouts.gestion')

@section('title', "Rapports de rentrée et de fin d'année")

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Rapports de rentrée et de fin d'année</h1>
        <p class="text-muted small mb-0">Un fichier à importer pour chaque rapport, chaque année académique.</p>
    </div>
</div>

@if ($errors->any())
    <div class="alert alert-danger">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

@if (session('succes'))
    <div class="alert alert-success">{{ session('succes') }}</div>
@endif

@php
    $peutModifier = \App\Support\ResourceAccess::can('rapports_ingridd', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('rapports_ingridd', 'delete');

    // Repli par défaut au-delà des NOMBRE_ANNEES_VISIBLES années les plus
    // récentes — même principe que resources/views/gestion/statistiques-ingridd/index.blade.php,
    // voir le docblock de resources/views/gestion/partials/_lignes-repliees-pied.blade.php.
    $anneesVisibles = $rapports->take(\App\Http\Controllers\RapportIngriddController::NOMBRE_ANNEES_VISIBLES);
    $anneesRepliees = $rapports->slice(\App\Http\Controllers\RapportIngriddController::NOMBRE_ANNEES_VISIBLES);
@endphp

<div class="card shadow-sm">
    @include('gestion.partials._recherche-annees')
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 180px;">Année académique</th>
                    <th>Rapport de rentrée</th>
                    <th>Rapport de fin d'année</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($anneesVisibles as $rapport)
                    <tr>
                        <td class="fw-semibold">{{ $rapport->anneeAcademique?->libelle }}</td>
                        <td>
                            @include('gestion.partials._case_document', [
                                'document' => $rapport->rapportRentree,
                                'peutModifier' => $peutModifier,
                                'peutSupprimer' => $peutSupprimer,
                                'routeStore' => route('gestion.rapports-ingridd.fichier-rentree.store', $rapport->id),
                                'routeDestroy' => route('gestion.rapports-ingridd.fichier-rentree.destroy', $rapport->id),
                                'idSuffix' => 'RapportRentree'.$rapport->id,
                            ])
                        </td>
                        <td>
                            @include('gestion.partials._case_document', [
                                'document' => $rapport->rapportFinAnnee,
                                'peutModifier' => $peutModifier,
                                'peutSupprimer' => $peutSupprimer,
                                'routeStore' => route('gestion.rapports-ingridd.fichier-fin-annee.store', $rapport->id),
                                'routeDestroy' => route('gestion.rapports-ingridd.fichier-fin-annee.destroy', $rapport->id),
                                'idSuffix' => 'RapportFinAnnee'.$rapport->id,
                            ])
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-file-earmark-bar-graph-fill fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    Aucune année académique pour l'instant (voir Référentiels &gt; Années académiques).
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
            @if ($anneesRepliees->isNotEmpty())
                <tbody class="lignes-repliees d-none" data-lignes-repliees>
                    @foreach ($anneesRepliees as $rapport)
                        <tr>
                            <td class="fw-semibold">{{ $rapport->anneeAcademique?->libelle }}</td>
                            <td>
                                @include('gestion.partials._case_document', [
                                    'document' => $rapport->rapportRentree,
                                    'peutModifier' => $peutModifier,
                                    'peutSupprimer' => $peutSupprimer,
                                    'routeStore' => route('gestion.rapports-ingridd.fichier-rentree.store', $rapport->id),
                                    'routeDestroy' => route('gestion.rapports-ingridd.fichier-rentree.destroy', $rapport->id),
                                    'idSuffix' => 'RapportRentree'.$rapport->id,
                                ])
                            </td>
                            <td>
                                @include('gestion.partials._case_document', [
                                    'document' => $rapport->rapportFinAnnee,
                                    'peutModifier' => $peutModifier,
                                    'peutSupprimer' => $peutSupprimer,
                                    'routeStore' => route('gestion.rapports-ingridd.fichier-fin-annee.store', $rapport->id),
                                    'routeDestroy' => route('gestion.rapports-ingridd.fichier-fin-annee.destroy', $rapport->id),
                                    'idSuffix' => 'RapportFinAnnee'.$rapport->id,
                                ])
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            @endif
            {{-- Affichée/masquée par le script délégué de _recherche-annees.blade.php quand le filtre ne trouve aucune année. --}}
            <tbody data-recherche-aucun-resultat class="d-none">
                <tr>
                    <td colspan="3" class="text-center text-muted small py-4">Aucune année ne correspond à la recherche.</td>
                </tr>
            </tbody>
        </table>
    </div>
    @include('gestion.partials._lignes-repliees-pied', ['nombreReplie' => $anneesRepliees->count()])
    <div class="card-footer bg-transparent small text-muted">Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</div>
</div>
@endsection
