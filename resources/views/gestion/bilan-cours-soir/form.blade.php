@extends('layouts.gestion')

@section('title', ($bilan ? 'Modifier — ' : 'Nouveau — ').'bilan des cours du soir')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $bilan ? 'Modifier le bilan' : 'Nouveau bilan des cours du soir' }}</h1>
    <a href="{{ $bilan ? route('gestion.bilan-cours-soir.show', $bilan->id) : route('gestion.bilan-cours-soir.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php
    $v = fn (string $champ, $defaut = null) => old($champ, $bilan->{$champ} ?? $defaut);
    $vDate = fn (string $champ) => $v($champ) instanceof \Illuminate\Support\Carbon ? $v($champ)->format('Y-m-d') : $v($champ);
@endphp

<form method="POST"
      action="{{ $bilan ? route('gestion.bilan-cours-soir.update', $bilan->id) : route('gestion.bilan-cours-soir.store') }}"
      enctype="multipart/form-data"
      style="max-width: 780px;">
    @csrf
    @if ($bilan) @method('PUT') @endif

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label">Libellé <span class="text-danger">*</span></label>
                    <input type="text" name="libelle" class="form-control" maxlength="150" value="{{ $v('libelle') }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Année académique <span class="text-danger">*</span></label>
                    <select name="annee_academique_id" class="form-select" required>
                        <option value="">— Choisir —</option>
                        @foreach ($anneesAcademiques as $annee)
                            <option value="{{ $annee->id }}" @selected($v('annee_academique_id') == $annee->id)>{{ $annee->libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Date <span class="text-danger">*</span></label>
                    <input type="date" name="date_bilan" class="form-control" value="{{ $vDate('date_bilan') }}" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Observation</label>
                    <textarea name="observation" class="form-control" rows="3" maxlength="2000">{{ $v('observation') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    @unless ($bilan)
        <div class="card shadow-sm mb-3">
            <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier (facultatif)</div>
            <div class="card-body">
                <input type="file" name="fichier" class="form-control">
                <div class="form-text">
                    Facultatif — vous pouvez créer le bilan sans fichier et le déposer plus tard depuis sa fiche.
                    Taille maximale : {{ $tailleMaxMo }} Mo.
                </div>
            </div>
        </div>
    @endunless

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $bilan ? 'Enregistrer' : 'Créer' }}
    </button>
</form>
@endsection
