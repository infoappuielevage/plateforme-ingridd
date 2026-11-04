@extends('layouts.gestion')

@section('title', 'Congés — '.$typeConge->libelle)

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Gestion des congés</h1>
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

@include('gestion.conges._onglets', ['categories' => $categories, 'typeConge' => $typeConge])

@php
    $peutModifier = \App\Support\ResourceAccess::can('conges', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('conges', 'delete');
@endphp

<div class="card shadow-sm">
    <div class="card-header header-primary d-flex align-items-center gap-2">
        <i class="bi bi-calendar2-x"></i> {{ $typeConge->libelle }}
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <x-th-triable cle="annee_academique" libelle="Année académique" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.conges.index" :parametres="['typeConge' => $typeConge->code]" />
                    <th>Autorisation</th>
                    <th>Reprise</th>
                    <th>Verrouillage</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($conges as $conge)
                    <tr>
                        <td class="fw-semibold">{{ $conge->anneeAcademique?->libelle }}</td>
                        <td>
                            @include('gestion.conges._case', [
                                'document' => $conge->autorisationDocument,
                                'conge' => $conge,
                                'typeConge' => $typeConge,
                                'champ' => 'autorisation',
                                'peutModifier' => $peutModifier,
                                'peutSupprimer' => $peutSupprimer,
                                'tailleMaxMo' => $tailleMaxMo,
                            ])
                        </td>
                        <td>
                            @include('gestion.conges._case', [
                                'document' => $conge->repriseDocument,
                                'conge' => $conge,
                                'typeConge' => $typeConge,
                                'champ' => 'reprise',
                                'peutModifier' => $peutModifier,
                                'peutSupprimer' => $peutSupprimer,
                                'tailleMaxMo' => $tailleMaxMo,
                            ])
                        </td>
                        <td>
                            <div class="d-flex flex-column gap-1">
                                <div>
                                    <span class="text-muted small me-1">Autorisation :</span>
                                    @include('gestion.partials._verrou_document', ['document' => $conge->autorisationDocument])
                                </div>
                                <div>
                                    <span class="text-muted small me-1">Reprise :</span>
                                    @include('gestion.partials._verrou_document', ['document' => $conge->repriseDocument])
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-calendar-range fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    Aucune année académique pour l'instant (Administration &gt; Référentiels &gt; Années académiques).
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
