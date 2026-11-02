@extends('layouts.gestion')

@section('title', ($courrier ? 'Modifier — ' : 'Nouveau — ').'courrier départ')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $courrier ? 'Modifier le courrier' : 'Nouveau courrier — Départ' }}</h1>
    <a href="{{ $courrier ? route('gestion.courriers-depart.show', $courrier->id) : route('gestion.courriers-depart.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

{{-- Carte "Fichier" optionnelle UNIQUEMENT à la création — EXACT MIROIR de
     courriers-arrivee/form.blade.php (demande explicite du client, étendue
     à ce volet "Départ"). En modification, le fichier continue de se gérer
     exclusivement depuis la fiche. --}}
@php
    $v = function (string $champ, $defaut = null) use ($courrier) {
        $valeur = old($champ, $courrier->{$champ} ?? $defaut);

        // Même correctif que courriers-arrivee/form.blade.php (bug constaté
        // par le client, "les anciennes dates ne s'affichent pas en
        // modification") : la valeur par défaut tirée du modèle peut être une
        // instance Carbon (champ 'date_depart', casté en 'date') — sans ce
        // format('Y-m-d'), <input type="date"> refuse silencieusement la
        // valeur et affiche le champ vide.
        return $valeur instanceof \Illuminate\Support\Carbon ? $valeur->format('Y-m-d') : $valeur;
    };
@endphp

<form method="POST"
      action="{{ $courrier ? route('gestion.courriers-depart.update', $courrier->id) : route('gestion.courriers-depart.store') }}"
      enctype="multipart/form-data"
      style="max-width: 760px;">
    @csrf
    @if ($courrier) @method('PUT') @endif

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Année <span class="text-danger">*</span></label>
                    <input type="number" name="annee" class="form-control" min="2000" max="{{ now()->year }}" value="{{ $v('annee', now()->year) }}" required>
                    <div class="form-text">Jusqu'à {{ now()->year }} inclus.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">N° d'ordre <span class="text-danger">*</span></label>
                    <input type="text" name="numero_ordre" class="form-control" maxlength="50" value="{{ $v('numero_ordre') }}" required>
                    <div class="form-text">Unique pour l'année sélectionnée.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Date de départ <span class="text-danger">*</span></label>
                    <input type="date" name="date_depart" class="form-control" max="{{ now()->format('Y-m-d') }}" value="{{ $v('date_depart') }}" required>
                </div>

                <div class="col-md-12">
                    <label class="form-label">Destinataire <span class="text-danger">*</span></label>
                    <input type="text" name="destinataire" class="form-control" maxlength="200" value="{{ $v('destinataire') }}" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Objet <span class="text-danger">*</span></label>
                    <textarea name="objet" class="form-control" rows="3" maxlength="2000" required>{{ $v('objet') }}</textarea>
                </div>
                <div class="col-12">
                    <label class="form-label">Observation</label>
                    <textarea name="observation" class="form-control" rows="2" maxlength="2000">{{ $v('observation') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    @unless ($courrier)
        <div class="card shadow-sm mb-3">
            <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier (facultatif)</div>
            <div class="card-body">
                <input type="file" name="fichier" class="form-control">
                <div class="form-text">
                    Facultatif — vous pouvez créer le courrier sans fichier et le déposer plus tard depuis sa fiche.
                    Taille maximale : {{ $tailleMaxMo }} Mo.
                </div>
            </div>
        </div>
    @endunless

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $courrier ? 'Enregistrer' : 'Créer' }}
    </button>
</form>
@endsection
