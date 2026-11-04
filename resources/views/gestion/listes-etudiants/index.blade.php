@extends('layouts.gestion')

@section('title', 'Liste des étudiants')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Liste des étudiants</h1>
        <p class="text-muted small mb-0">Dépôt des listes, par filière et niveau, pour l'année académique choisie.</p>
    </div>
</div>

<form method="GET" class="card shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap align-items-end gap-2">
        <div>
            <label class="form-label small text-muted mb-1">Année académique</label>
            <select name="annee_academique_id" class="form-select">
                @foreach ($anneesAcademiques as $annee)
                    <option value="{{ $annee->id }}" @selected($anneeFiltree?->id === $annee->id)>{{ $annee->libelle }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-outline-secondary">
            <i class="bi bi-funnel"></i> Filtrer
        </button>
    </div>
</form>

@php
    $peutModifier = \App\Support\ResourceAccess::can('listes_etudiants', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('listes_etudiants', 'delete');
@endphp

@forelse ($groupes as $listesDeLaFiliere)
    @php $filiere = $listesDeLaFiliere->first()->filiere; @endphp
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent">
            <strong>{{ $filiere->libelle }}</strong>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 220px;">Niveau</th>
                        <th>Fichier</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($listesDeLaFiliere as $liste)
                        <tr>
                            <td class="fw-semibold">{{ $liste->niveau?->libelle }}</td>
                            <td style="min-width: 260px;">
                                @include('gestion.partials._case_document', [
                                    'document' => $liste->document,
                                    'peutModifier' => $peutModifier,
                                    'peutSupprimer' => $peutSupprimer,
                                    'routeStore' => route('gestion.listes-etudiants.fichier.store', $liste->id),
                                    'routeDestroy' => route('gestion.listes-etudiants.fichier.destroy', $liste->id),
                                    'idSuffix' => 'ListeEtudiant'.$liste->id,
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
            <i class="bi bi-people fs-1 text-muted"></i>
            <p class="text-muted mb-0">
                Aucune liste pour cette année académique — vérifiez qu'au moins une filière et un niveau sont actifs (Administration &gt; Référentiels).
            </p>
        </div>
    </div>
@endforelse

<p class="text-muted small">Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</p>
@endsection
