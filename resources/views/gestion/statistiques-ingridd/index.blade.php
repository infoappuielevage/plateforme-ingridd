@extends('layouts.gestion')

@section('title', 'Statistiques INGRIDD')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Statistiques INGRIDD</h1>
        <p class="text-muted small mb-0">Un fichier à importer par année académique.</p>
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
    $peutModifier = \App\Support\ResourceAccess::can('statistiques_ingridd', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('statistiques_ingridd', 'delete');

    // Repli par défaut au-delà des NOMBRE_ANNEES_VISIBLES années les plus
    // récentes (déjà triées ainsi par le contrôleur) — demande explicite du
    // client ("si les années académiques s'accumulent ça sera difficile de
    // se repérer"), voir resources/views/gestion/partials/_lignes-repliees-pied.blade.php.
    $anneesVisibles = $statistiques->take(\App\Http\Controllers\StatistiqueIngriddController::NOMBRE_ANNEES_VISIBLES);
    $anneesRepliees = $statistiques->slice(\App\Http\Controllers\StatistiqueIngriddController::NOMBRE_ANNEES_VISIBLES);
@endphp

<div class="card shadow-sm">
    @include('gestion.partials._recherche-annees')
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 220px;">Année académique</th>
                    <th>Fichier</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($anneesVisibles as $statistique)
                    <tr>
                        <td class="fw-semibold">{{ $statistique->anneeAcademique?->libelle }}</td>
                        <td>
                            @include('gestion.partials._case_document', [
                                'document' => $statistique->document,
                                'peutModifier' => $peutModifier,
                                'peutSupprimer' => $peutSupprimer,
                                'routeStore' => route('gestion.statistiques-ingridd.fichier.store', $statistique->id),
                                'routeDestroy' => route('gestion.statistiques-ingridd.fichier.destroy', $statistique->id),
                                'idSuffix' => 'StatistiqueIngridd'.$statistique->id,
                            ])
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="2">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-graph-up-arrow fs-1 text-muted"></i>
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
                    @foreach ($anneesRepliees as $statistique)
                        <tr>
                            <td class="fw-semibold">{{ $statistique->anneeAcademique?->libelle }}</td>
                            <td>
                                @include('gestion.partials._case_document', [
                                    'document' => $statistique->document,
                                    'peutModifier' => $peutModifier,
                                    'peutSupprimer' => $peutSupprimer,
                                    'routeStore' => route('gestion.statistiques-ingridd.fichier.store', $statistique->id),
                                    'routeDestroy' => route('gestion.statistiques-ingridd.fichier.destroy', $statistique->id),
                                    'idSuffix' => 'StatistiqueIngridd'.$statistique->id,
                                ])
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            @endif
            {{-- Affichée/masquée par le script délégué de _recherche-annees.blade.php quand le filtre ne trouve aucune année. --}}
            <tbody data-recherche-aucun-resultat class="d-none">
                <tr>
                    <td colspan="2" class="text-center text-muted small py-4">Aucune année ne correspond à la recherche.</td>
                </tr>
            </tbody>
        </table>
    </div>
    @include('gestion.partials._lignes-repliees-pied', ['nombreReplie' => $anneesRepliees->count()])
    <div class="card-footer bg-transparent small text-muted">Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</div>
</div>
@endsection
