@extends('layouts.gestion')

@section('title', ($sortie ? 'Modifier — ' : 'Nouveau — ')."sortie d'étude")

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $sortie ? 'Modifier la sortie' : "Nouvelle sortie d'étude" }}</h1>
    <a href="{{ $sortie ? route('gestion.sortie-etude.show', $sortie->id) : route('gestion.sortie-etude.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php
    $v = fn (string $champ, $defaut = null) => old($champ, $sortie->{$champ} ?? $defaut);
    $vDate = fn (string $champ) => $v($champ) instanceof \Illuminate\Support\Carbon ? $v($champ)->format('Y-m-d') : $v($champ);
@endphp

<form method="POST"
      action="{{ $sortie ? route('gestion.sortie-etude.update', $sortie->id) : route('gestion.sortie-etude.store') }}"
      enctype="multipart/form-data"
      style="max-width: 780px;">
    @csrf
    @if ($sortie) @method('PUT') @endif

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
                    <label class="form-label">Date de la sortie <span class="text-danger">*</span></label>
                    <input type="date" name="date_sortie" class="form-control" value="{{ $vDate('date_sortie') }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Lieu de la sortie <span class="text-danger">*</span></label>
                    <input type="text" name="lieu_sortie" class="form-control" maxlength="150" value="{{ $v('lieu_sortie') }}" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Observation</label>
                    <textarea name="observation" class="form-control" rows="3" maxlength="2000">{{ $v('observation') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    @unless ($sortie)
        <div class="card shadow-sm mb-3">
            <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier (facultatif)</div>
            <div class="card-body">
                <input type="file" name="fichier" class="form-control">
                <div class="form-text">
                    Facultatif — vous pouvez créer la sortie sans fichier et le déposer plus tard depuis sa fiche.
                    Taille maximale : {{ $tailleMaxMo }} Mo.
                </div>
            </div>
        </div>
    @endunless

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $sortie ? 'Enregistrer' : 'Créer' }}
    </button>
</form>
@endsection
