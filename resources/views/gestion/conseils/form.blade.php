@extends('layouts.gestion')

@section('title', ($conseil ? 'Modifier — ' : 'Nouveau — ').$definition['pluriel'])

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $conseil ? 'Modifier le '.$definition['singulier'] : 'Nouveau '.$definition['singulier'] }}</h1>
    <a href="{{ $conseil ? route('gestion.conseils.show', ['typeConseil' => $typeConseil, 'conseil' => $conseil->id]) : route('gestion.conseils.index', ['typeConseil' => $typeConseil]) }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@if ($errors->any())
    <div class="alert alert-danger">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

@php $v = fn (string $champ, $defaut = null) => old($champ, $conseil->{$champ} ?? $defaut); @endphp

<form method="POST"
      action="{{ $conseil ? route('gestion.conseils.update', ['typeConseil' => $typeConseil, 'conseil' => $conseil->id]) : route('gestion.conseils.store', ['typeConseil' => $typeConseil]) }}"
      style="max-width: 780px;">
    @csrf
    @if ($conseil) @method('PUT') @endif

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
                <div class="col-md-6">
                    <label class="form-label">Date du {{ $definition['singulier'] }} <span class="text-danger">*</span></label>
                    <input type="date" name="date_conseil" class="form-control"
                           value="{{ $v('date_conseil') instanceof \Illuminate\Support\Carbon ? $v('date_conseil')->format('Y-m-d') : $v('date_conseil') }}" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="3" maxlength="2000">{{ $v('description') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $conseil ? 'Enregistrer' : 'Créer le '.$definition['singulier'] }}
    </button>
</form>
@endsection
