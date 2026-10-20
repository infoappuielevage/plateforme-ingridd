@extends('layouts.gestion')

@section('title', 'Fiches de renseignement')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Fiches de renseignement</h1>
        <p class="text-muted small mb-0">Dépôt des fiches, par type — certaines déclinées par filière.</p>
    </div>
    @if (\App\Support\ResourceAccess::can('types_fiches_renseignement', 'view'))
        <a href="{{ route('gestion.types-fiche-renseignement.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-gear"></i> Gérer les types
        </a>
    @endif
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
    $peutModifier = \App\Support\ResourceAccess::can('fiches_renseignement', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('fiches_renseignement', 'delete');
@endphp

@forelse ($groupes as $fichesDuType)
    @php $type = $fichesDuType->first()->typeFicheRenseignement; @endphp
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent">
            <strong>{{ $type->libelle }}</strong>
            @if ($type->lie_a_filiere)
                <span class="badge text-bg-info ms-1">Une par filière</span>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        @if ($type->lie_a_filiere)
                            <th style="width: 220px;">Filière</th>
                        @endif
                        <th>Fichier</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($fichesDuType as $fiche)
                        <tr>
                            @if ($type->lie_a_filiere)
                                <td class="fw-semibold">{{ $fiche->filiere?->libelle }}</td>
                            @endif
                            <td style="min-width: 260px;">
                                @include('gestion.partials._case_document', [
                                    'document' => $fiche->document,
                                    'peutModifier' => $peutModifier,
                                    'peutSupprimer' => $peutSupprimer,
                                    'routeStore' => route('gestion.fiches-renseignement.fichier.store', $fiche->id),
                                    'routeDestroy' => route('gestion.fiches-renseignement.fichier.destroy', $fiche->id),
                                    'idSuffix' => 'FicheRenseignement'.$fiche->id,
                                ])
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@empty
    <div class="card shadow-sm">
        <div class="empty-state text-center py-5">
            <i class="bi bi-file-earmark-text fs-1 text-muted"></i>
            <p class="text-muted mb-0">
                Aucune fiche de renseignement pour l'instant (voir
                <a href="{{ route('gestion.types-fiche-renseignement.index') }}">Types de fiches de renseignement</a>).
            </p>
        </div>
    </div>
@endforelse

<p class="text-muted small">Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</p>
@endsection
