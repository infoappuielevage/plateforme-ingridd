@extends('layouts.gestion')

@section('title', ($candidat ? 'Modifier — ' : 'Nouveau — ').'candidats BTS')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $candidat ? 'Modifier la liste' : 'Nouvelle liste de candidats BTS' }}</h1>
    <a href="{{ $candidat ? route('gestion.candidats-bts.show', $candidat->id) : route('gestion.candidats-bts.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php $v = fn (string $champ, $defaut = null) => old($champ, $candidat->{$champ} ?? $defaut); @endphp

<form method="POST"
      action="{{ $candidat ? route('gestion.candidats-bts.update', $candidat->id) : route('gestion.candidats-bts.store') }}"
      enctype="multipart/form-data"
      style="max-width: 680px;">
    @csrf
    @if ($candidat) @method('PUT') @endif

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Année académique <span class="text-danger">*</span></label>
                    <select name="annee_academique_id" class="form-select" required>
                        <option value="">— Choisir —</option>
                        @foreach ($anneesAcademiques as $annee)
                            <option value="{{ $annee->id }}" @selected($v('annee_academique_id') == $annee->id)>{{ $annee->libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Observation</label>
                    <textarea name="observation" class="form-control" rows="3" maxlength="2000">{{ $v('observation') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    @unless ($candidat)
        <div class="card shadow-sm mb-3">
            <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier (facultatif)</div>
            <div class="card-body">
                <input type="file" name="fichier" class="form-control">
                <div class="form-text">
                    Facultatif — vous pouvez créer la liste sans fichier et le déposer plus tard depuis sa fiche.
                    Taille maximale : {{ $tailleMaxMo }} Mo.
                </div>
            </div>
        </div>
    @endunless

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $candidat ? 'Enregistrer' : 'Créer' }}
    </button>
</form>
@endsection
