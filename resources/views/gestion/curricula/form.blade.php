@extends('layouts.gestion')

@section('title', ($programme ? 'Modifier — ' : 'Ajouter — ').'un programme')

@section('content')
<h1 class="h3">Curricula</h1>
<h2 class="h5">{{ $programme ? 'Modifier' : 'Ajouter' }} un programme</h2>

@if ($errors->any())
    <div class="alert alert-danger" style="max-width: 780px;">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

<div class="card shadow-sm" style="max-width: 780px;">
<div class="card-body">
<form method="POST"
      action="{{ $programme ? route('gestion.curricula.update', $programme->id) : route('gestion.curricula.store') }}">
    @csrf
    @if ($programme) @method('PUT') @endif

    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label">Niveau <span class="text-danger">*</span></label>
            <select name="niveau_id" class="form-select" {{ $programme ? 'disabled' : 'required' }}>
                <option value="">— Choisir —</option>
                @foreach ($niveaux as $niveau)
                    <option value="{{ $niveau->id }}" @selected((int) old('niveau_id', $programme->niveau_id ?? '') === $niveau->id)>{{ $niveau->libelle }}</option>
                @endforeach
            </select>
            @if ($programme)
                <div class="form-text">Le niveau ne peut plus être modifié après création.</div>
            @endif
        </div>

        <div class="col-md-6">
            <label class="form-label">Filière <span class="text-danger">*</span></label>
            <select name="filiere_id" class="form-select" {{ $programme ? 'disabled' : 'required' }}>
                <option value="">— Choisir —</option>
                @foreach ($filieres as $filiere)
                    <option value="{{ $filiere->id }}" @selected((int) old('filiere_id', $programme->filiere_id ?? '') === $filiere->id)>{{ $filiere->libelle }}</option>
                @endforeach
            </select>
            @if ($programme)
                <div class="form-text">La filière ne peut plus être modifiée après création.</div>
            @endif
        </div>

        <div class="col-md-8">
            <label class="form-label">Libellé personnalisé (optionnel)</label>
            <input type="text" name="libelle" class="form-control" maxlength="150"
                   value="{{ old('libelle', $programme->libelle ?? '') }}">
            <div class="form-text">Laissez vide pour afficher automatiquement « Niveau — Filière ».</div>
        </div>

        <div class="col-md-4">
            <label class="form-label">Ordre d'affichage <span class="text-danger">*</span></label>
            <input type="number" name="ordre" class="form-control" min="0"
                   value="{{ old('ordre', $programme->ordre ?? 0) }}" required>
        </div>

        <div class="col-12">
            <div class="form-check">
                <input type="hidden" name="actif" value="0">
                <input type="checkbox" name="actif" id="actif" class="form-check-input" value="1"
                       @checked(old('actif', $programme->actif ?? true))>
                <label class="form-check-label" for="actif">Actif</label>
            </div>
        </div>
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary">{{ $programme ? 'Enregistrer' : 'Ajouter' }}</button>
        <a href="{{ route('gestion.curricula.index') }}" class="btn btn-outline-secondary">Annuler</a>
    </div>
</form>
</div>
</div>
@endsection
