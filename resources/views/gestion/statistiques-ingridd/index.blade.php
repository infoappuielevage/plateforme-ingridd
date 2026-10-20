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
    <div class="card-body">
        {{-- Grille de cartes (une par année académique) — même présentation
             que resources/views/gestion/dossier-ingridd/index.blade.php
             (demande explicite du client, "inspire-toi de la présentation
             du tableau de Dossier INGRIDD pour d'autres tableaux comme
             Statistiques INGRIDD") : icône d'avertissement + "header-primary"
             (bleu) tant qu'aucun fichier n'est déposé pour l'année, icône
             de validation + "header-success" (vert) une fois déposé.
             [data-ligne-recherche]/[data-recherche-cle] remplacent la
             1ère <td> du tableau précédent pour le script de recherche
             partagé (voir resources/views/layouts/gestion.blade.php). --}}
        <p class="text-muted small mb-3">Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</p>

        <div class="row row-cols-1 row-cols-lg-2 g-3">
            @forelse ($anneesVisibles as $statistique)
                <div class="col" data-ligne-recherche data-recherche-cle="{{ $statistique->anneeAcademique?->libelle }}">
                    <div class="card shadow-sm h-100">
                        <div class="card-header {{ $statistique->document ? 'header-success' : 'header-primary' }} d-flex align-items-center gap-2">
                            <i class="bi {{ $statistique->document ? 'bi-check-circle-fill' : 'bi-exclamation-diamond-fill' }}"></i>
                            {{ $statistique->anneeAcademique?->libelle }}
                        </div>
                        <div class="card-body">
                            @include('gestion.partials._case_document', [
                                'document' => $statistique->document,
                                'peutModifier' => $peutModifier,
                                'peutSupprimer' => $peutSupprimer,
                                'routeStore' => route('gestion.statistiques-ingridd.fichier.store', $statistique->id),
                                'routeDestroy' => route('gestion.statistiques-ingridd.fichier.destroy', $statistique->id),
                                'idSuffix' => 'StatistiqueIngridd'.$statistique->id,
                            ])
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12">
                    <div class="empty-state text-center py-5">
                        <i class="bi bi-graph-up-arrow fs-1 text-muted"></i>
                        <p class="text-muted mb-0">
                            Aucune année académique pour l'instant (voir Référentiels &gt; Années académiques).
                        </p>
                    </div>
                </div>
            @endforelse
        </div>

        @if ($anneesRepliees->isNotEmpty())
            <div class="row row-cols-1 row-cols-lg-2 g-3 mt-0 lignes-repliees d-none" data-lignes-repliees>
                @foreach ($anneesRepliees as $statistique)
                    <div class="col" data-ligne-recherche data-recherche-cle="{{ $statistique->anneeAcademique?->libelle }}">
                        <div class="card shadow-sm h-100">
                            <div class="card-header {{ $statistique->document ? 'header-success' : 'header-primary' }} d-flex align-items-center gap-2">
                                <i class="bi {{ $statistique->document ? 'bi-check-circle-fill' : 'bi-exclamation-diamond-fill' }}"></i>
                                {{ $statistique->anneeAcademique?->libelle }}
                            </div>
                            <div class="card-body">
                                @include('gestion.partials._case_document', [
                                    'document' => $statistique->document,
                                    'peutModifier' => $peutModifier,
                                    'peutSupprimer' => $peutSupprimer,
                                    'routeStore' => route('gestion.statistiques-ingridd.fichier.store', $statistique->id),
                                    'routeDestroy' => route('gestion.statistiques-ingridd.fichier.destroy', $statistique->id),
                                    'idSuffix' => 'StatistiqueIngridd'.$statistique->id,
                                ])
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Affichée/masquée par le script délégué de _recherche-annees.blade.php quand le filtre ne trouve aucune année. --}}
        <div class="row d-none" data-recherche-aucun-resultat>
            <div class="col-12 text-center text-muted small py-4">Aucune année ne correspond à la recherche.</div>
        </div>
    </div>
    @include('gestion.partials._lignes-repliees-pied', ['nombreReplie' => $anneesRepliees->count()])
</div>
@endsection
