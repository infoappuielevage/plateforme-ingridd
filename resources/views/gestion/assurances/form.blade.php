@extends('layouts.gestion')

@section('title', ($assurance ? 'Modifier — ' : 'Nouvelle — ').'assurance')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $assurance ? 'Modifier l\'assurance' : 'Nouvelle assurance' }}</h1>
    <a href="{{ $assurance ? route('gestion.assurances.show', $assurance->id) : route('gestion.assurances.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php $v = fn (string $champ, $defaut = null) => old($champ, $assurance->{$champ} ?? $defaut); @endphp

<form method="POST"
      action="{{ $assurance ? route('gestion.assurances.update', $assurance->id) : route('gestion.assurances.store') }}"
      style="max-width: 680px;">
    @csrf
    @if ($assurance) @method('PUT') @endif

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Année <span class="text-danger">*</span></label>
                    <input type="number" name="annee" class="form-control" min="2000" max="{{ now()->year }}" value="{{ $v('annee') }}" required>
                    <div class="form-text">Année civile (ex. 2023), pas une année académique — jusqu'à {{ now()->year }} inclus.</div>
                </div>
                <div class="col-12">
                    <label class="form-label">Observation</label>
                    <textarea name="observation" class="form-control" rows="3" maxlength="2000">{{ $v('observation') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $assurance ? 'Enregistrer' : 'Créer' }}
    </button>
</form>

@unless ($assurance)
    <div class="form-text mt-2" style="max-width: 680px;">
        Le fichier se dépose dans un second temps, depuis la page de l'assurance.
    </div>
@endunless
@endsection
