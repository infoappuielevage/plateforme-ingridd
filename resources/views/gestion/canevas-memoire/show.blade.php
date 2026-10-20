@extends('layouts.gestion')

@section('title', 'Canevas des mémoires')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Canevas des mémoires</h1>
        <p class="text-muted small mb-0">Un seul fichier pour toute la plateforme (non rattaché à une année académique).</p>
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
    $peutModifier = \App\Support\ResourceAccess::can('canevas_memoires', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('canevas_memoires', 'delete');
@endphp

{{-- En-tête de carte « au statut » — même présentation que
     resources/views/gestion/dossier-ingridd/index.blade.php (demande
     explicite du client, "inspire-toi de la présentation du tableau de
     Dossier INGRIDD pour d'autres tableaux comme... le canevas des
     mémoires") : icône d'avertissement + "header-primary" (bleu) tant
     qu'aucun fichier n'est déposé, icône de validation + "header-success"
     (vert) une fois déposé. Une seule carte ici (un seul fichier pour
     toute la plateforme), donc pas de grille. --}}
<div class="card shadow-sm" style="max-width: 780px;">
    <div class="card-header {{ $canevas->document ? 'header-success' : 'header-primary' }} d-flex align-items-center gap-2">
        <i class="bi {{ $canevas->document ? 'bi-check-circle-fill' : 'bi-exclamation-diamond-fill' }}"></i> Canevas des mémoires
    </div>
    <div class="card-body">
        @include('gestion.partials._case_document', [
            'document' => $canevas->document,
            'peutModifier' => $peutModifier,
            'peutSupprimer' => $peutSupprimer,
            'routeStore' => route('gestion.canevas-memoire.fichier.store'),
            'routeDestroy' => route('gestion.canevas-memoire.fichier.destroy'),
            'idSuffix' => 'CanevasMemoire',
        ])
    </div>
    <div class="card-footer bg-transparent small text-muted">Taille maximale : {{ $tailleMaxMo }} Mo.</div>
</div>
@endsection
