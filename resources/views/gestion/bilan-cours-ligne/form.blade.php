@extends('layouts.gestion')

@section('title', ($bilan ? 'Modifier — ' : 'Nouveau — ').'bilan des cours en ligne')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $bilan ? 'Modifier le bilan' : 'Nouveau bilan des cours en ligne' }}</h1>
    <a href="{{ $bilan ? route('gestion.bilan-cours-ligne.show', $bilan->id) : route('gestion.bilan-cours-ligne.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php $v = fn (string $champ, $defaut = null) => old($champ, $bilan->{$champ} ?? $defaut); @endphp

<form method="POST"
      action="{{ $bilan ? route('gestion.bilan-cours-ligne.update', $bilan->id) : route('gestion.bilan-cours-ligne.store') }}"
      style="max-width: 680px;">
    @csrf
    @if ($bilan) @method('PUT') @endif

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
        <i class="bi bi-check-lg"></i> {{ $bilan ? 'Enregistrer' : 'Créer' }}
    </button>
</form>

@unless ($bilan)
    <div class="form-text mt-2" style="max-width: 680px;">
        Le fichier se dépose dans un second temps, depuis la page du bilan.
    </div>
@endunless
@endsection
