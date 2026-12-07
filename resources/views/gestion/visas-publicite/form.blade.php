@extends('layouts.gestion')

@section('title', ($visa ? 'Modifier — ' : 'Nouveau — ').'visa de publicité')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $visa ? 'Modifier le visa de publicité' : 'Nouveau visa de publicité' }}</h1>
    <a href="{{ $visa ? route('gestion.visas-publicite.show', $visa->id) : route('gestion.visas-publicite.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php $v = fn (string $champ, $defaut = null) => old($champ, $visa->{$champ} ?? $defaut); @endphp

<form method="POST"
      action="{{ $visa ? route('gestion.visas-publicite.update', $visa->id) : route('gestion.visas-publicite.store') }}"
      style="max-width: 680px;">
    @csrf
    @if ($visa) @method('PUT') @endif

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Année <span class="text-danger">*</span></label>
                    {{--
                        type="text" + inputmode/pattern plutôt que type="number"
                        — demande explicite du client : les flèches natives
                        d'incrément/décrément d'un champ number prêtaient à
                        confusion sur une année (et il est impossible, en HTML
                        natif, de retirer seulement la flèche "−" en gardant
                        la "+"). La validation réelle (bornes 2000..année
                        courante, format entier) reste entièrement côté
                        serveur dans VisaPubliciteController, inchangée.
                    --}}
                    <input type="text" inputmode="numeric" pattern="[0-9]*" name="annee" class="form-control" maxlength="4" value="{{ $v('annee') }}" required>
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
        <i class="bi bi-check-lg"></i> {{ $visa ? 'Enregistrer' : 'Créer' }}
    </button>
</form>

@unless ($visa)
    <div class="form-text mt-2" style="max-width: 680px;">
        Le fichier se dépose dans un second temps, depuis la page du visa.
    </div>
@endunless
@endsection
