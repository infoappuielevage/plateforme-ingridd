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

<div class="card shadow-sm" style="max-width: 780px;">
    <div class="card-header header-primary d-flex align-items-center gap-2"><i class="bi bi-journal-richtext"></i> Canevas des mémoires</div>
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
