@extends('layouts.gestion')

@section('title', ($releve ? 'Modifier — ' : 'Nouveau — ').'relevé bancaire')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $releve ? 'Modifier le relevé bancaire' : 'Nouveau relevé bancaire' }}</h1>
    <a href="{{ $releve ? route('gestion.releves-bancaires.show', $releve->id) : route('gestion.releves-bancaires.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php
    $v = fn (string $champ, $defaut = null) => old($champ, $releve->{$champ} ?? $defaut);
@endphp

<form method="POST"
      action="{{ $releve ? route('gestion.releves-bancaires.update', $releve->id) : route('gestion.releves-bancaires.store') }}"
      enctype="multipart/form-data"
      style="max-width: 780px;">
    @csrf
    @if ($releve) @method('PUT') @endif

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Année <span class="text-danger">*</span></label>
                    <input type="number" name="annee" class="form-control" min="2000" max="{{ now()->year + 1 }}"
                           value="{{ $v('annee', request('annee', now()->year)) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Période (mois)</label>
                    <select name="mois" class="form-select">
                        <option value="">— Non précisé —</option>
                        @foreach (\App\Models\ReleveBancaire::MOIS as $numero => $libelle)
                            <option value="{{ $numero }}" @selected((int) $v('mois') === $numero)>{{ $libelle }}</option>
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

    @unless ($releve)
        <div class="card shadow-sm mb-3">
            <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier du relevé <span class="text-danger">*</span></div>
            <div class="card-body">
                <input type="file" name="fichier" class="form-control" required>
                <div class="form-text">PDF, Excel, image… Taille maximale : {{ $tailleMaxMo }} Mo.</div>
            </div>
        </div>
    @endunless

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $releve ? 'Enregistrer' : 'Ajouter' }}
    </button>
</form>
@endsection
