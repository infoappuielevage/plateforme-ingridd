@extends('layouts.gestion')

@section('title', ($courrier ? 'Modifier — ' : 'Nouveau — ').'courrier arrivée')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $courrier ? 'Modifier le courrier' : 'Nouveau courrier — Arrivée' }}</h1>
    <a href="{{ $courrier ? route('gestion.courriers-arrivee.show', $courrier->id) : route('gestion.courriers-arrivee.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

{{-- Carte "Fichier" optionnelle UNIQUEMENT à la création (demande explicite
     du client, "lors de la creation du courrier on puisse ajouter le fichier
     directement") — contrairement à classement-mesri/form.blade.php et
     consorts, où le dépôt reste réservé à la fiche (gestion.courriers-
     arrivee.show). En modification, le fichier continue de se gérer
     exclusivement depuis la fiche (remplacer/retirer) : voir le docblock de
     App\Http\Controllers\CourrierArriveeController::store() pour la
     validation (fichier facultatif, vérifié AVANT la création du courrier
     pour ne jamais laisser une fiche orpheline si le fichier est refusé). --}}
@php
    $v = function (string $champ, $defaut = null) use ($courrier) {
        $valeur = old($champ, $courrier->{$champ} ?? $defaut);

        // Bug corrigé ici (constaté par le client, "les anciennes dates ne
        // s'affichent pas en modification") : un old() de resoumission est
        // toujours une chaîne, mais la valeur par défaut tirée du modèle peut
        // être une instance Carbon (champs castés en 'date', voir
        // App\Models\CourrierArrivee::casts()). Sans ce format('Y-m-d'),
        // <input type="date"> recevait "2026-01-15 00:00:00" (__toString()
        // par défaut de Carbon) au lieu de "2026-01-15" : le navigateur
        // refuse silencieusement cette valeur et affiche le champ vide, alors
        // que la donnée existe bien en base.
        return $valeur instanceof \Illuminate\Support\Carbon ? $valeur->format('Y-m-d') : $valeur;
    };
@endphp

<form method="POST"
      action="{{ $courrier ? route('gestion.courriers-arrivee.update', $courrier->id) : route('gestion.courriers-arrivee.store') }}"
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
                    <div class="form-text">Jusqu'à {{ now()->year }} inclus — plusieurs courriers par année.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Date d'arrivée <span class="text-danger">*</span></label>
                    <input type="date" name="date_arrivee" class="form-control" max="{{ now()->format('Y-m-d') }}" value="{{ $v('date_arrivee') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Date de la correspondance <span class="text-danger">*</span></label>
                    <input type="date" name="date_correspondance" class="form-control" max="{{ now()->format('Y-m-d') }}" value="{{ $v('date_correspondance') }}" required>
                    <div class="form-text">Ne peut pas être postérieure à la date d'arrivée.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">N° de la correspondance <span class="text-danger">*</span></label>
                    <input type="text" name="numero_correspondance" class="form-control" maxlength="100" value="{{ $v('numero_correspondance') }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Expéditeur <span class="text-danger">*</span></label>
                    <input type="text" name="expediteur" class="form-control" maxlength="200" value="{{ $v('expediteur') }}" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Service de destination <span class="text-danger">*</span></label>
                    <input type="text" name="service_destination" class="form-control" maxlength="150" value="{{ $v('service_destination') }}" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Objet <span class="text-danger">*</span></label>
                    <textarea name="objet" class="form-control" rows="3" maxlength="2000" required>{{ $v('objet') }}</textarea>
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
