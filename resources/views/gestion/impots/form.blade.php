@extends('layouts.gestion')

@section('title', ($impot ? 'Modifier — ' : 'Nouvelle — ').$definition['singulier'].' (impôts)')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $impot ? 'Modifier l\'' : 'Nouvelle ' }}{{ $definition['singulier'] }} — Dossier impôts</h1>
    <a href="{{ $impot ? route('gestion.impots.show', ['volet' => $volet, 'impot' => $impot->id]) : route('gestion.impots.index', ['volet' => $volet]) }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php
    $v = fn (string $champ, $defaut = null) => old($champ, $impot->{$champ} ?? $defaut);
    $vDate = fn (string $champ) => $v($champ) instanceof \Illuminate\Support\Carbon ? $v($champ)->format('Y-m-d') : $v($champ);
@endphp

<form method="POST"
      action="{{ $impot ? route('gestion.impots.update', ['volet' => $volet, 'impot' => $impot->id]) : route('gestion.impots.store', ['volet' => $volet]) }}"
      enctype="multipart/form-data"
      style="max-width: 780px;">
    @csrf
    @if ($impot) @method('PUT') @endif

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Année <span class="text-danger">*</span></label>
                    <input type="number" name="annee" class="form-control" min="2000" max="{{ now()->year + 1 }}"
                           value="{{ $v('annee', request('annee', now()->year)) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Date du document <span class="text-danger">*</span></label>
                    <input type="date" name="date_document" class="form-control" value="{{ $vDate('date_document') }}" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Observation</label>
                    <textarea name="observation" class="form-control" rows="3" maxlength="2000">{{ $v('observation') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    @unless ($impot)
        <div class="card shadow-sm mb-3">
            <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier <span class="text-danger">*</span></div>
            <div class="card-body">
                <input type="file" name="fichier" class="form-control" required>
                <div class="form-text">PDF, Excel, image… Taille maximale : {{ $tailleMaxMo }} Mo.</div>
            </div>
        </div>
    @endunless

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $impot ? 'Enregistrer' : 'Ajouter' }}
    </button>
</form>
@endsection
