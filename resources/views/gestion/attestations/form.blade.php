@extends('layouts.gestion')

@section('title', ($attestation->exists ? 'Modifier — ' : 'Nouveau — ').'attestation')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $attestation->exists ? "Modifier l'attestation" : 'Nouvelle attestation' }}</h1>
    <a href="{{ $attestation->exists ? route('gestion.attestations.show', $attestation->id) : route('gestion.attestations.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php
    $v = fn (string $champ, $defaut = null) => old($champ, $attestation->{$champ} ?? $defaut);
    $vDate = fn (string $champ) => $v($champ) instanceof \Illuminate\Support\Carbon ? $v($champ)->format('Y-m-d') : $v($champ);
@endphp

<form method="POST"
      action="{{ $attestation->exists ? route('gestion.attestations.update', $attestation->id) : route('gestion.attestations.store') }}"
      enctype="multipart/form-data"
      style="max-width: 780px;">
    @csrf
    @if ($attestation->exists) @method('PUT') @endif

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Nom du titulaire <span class="text-danger">*</span></label>
                    <input type="text" name="nom_titulaire" class="form-control" maxlength="255" value="{{ $v('nom_titulaire') }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Sous-type</label>
                    <select name="sous_type_document_id" class="form-select">
                        <option value="">— Aucun —</option>
                        @foreach ($sousTypes as $sousType)
                            <option value="{{ $sousType->id }}" @selected($v('sous_type_document_id') == $sousType->id)>{{ $sousType->libelle }}</option>
                        @endforeach
                    </select>
                    @if ($attestation->exists && $attestation->sousTypeEstSucces())
                        <div class="form-text text-muted">
                            <i class="bi bi-info-circle"></i> "Succès" n'est plus proposable pour une nouvelle attestation (géré depuis le PV de soutenance) — la valeur actuelle reste affichée tant qu'elle n'est pas changée.
                        </div>
                    @endif
                </div>
                <div class="col-md-6">
                    <label class="form-label">Numéro</label>
                    <input type="text" name="numero" class="form-control" maxlength="100" value="{{ $v('numero') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Date de délivrance</label>
                    <input type="date" name="date_delivrance" class="form-control" value="{{ $vDate('date_delivrance') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Mention</label>
                    <input type="text" name="mention" class="form-control" maxlength="100" value="{{ $v('mention') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Filière</label>
                    <select name="filiere_id" class="form-select">
                        <option value="">— Aucune —</option>
                        @foreach ($filieres as $f)
                            <option value="{{ $f->id }}" @selected($v('filiere_id') == $f->id)>{{ $f->libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Niveau</label>
                    <select name="niveau_id" class="form-select">
                        <option value="">— Aucun —</option>
                        @foreach ($niveaux as $n)
                            <option value="{{ $n->id }}" @selected($v('niveau_id') == $n->id)>{{ $n->libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Année académique</label>
                    <select name="annee_academique_id" class="form-select">
                        <option value="">— Aucune —</option>
                        @foreach ($anneesAcademiques as $annee)
                            <option value="{{ $annee->id }}" @selected($v('annee_academique_id') == $annee->id)>{{ $annee->libelle }}</option>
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

    <div class="card shadow-sm mb-3">
        <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-box-arrow-right"></i> Retrait</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Statut de retrait</label>
                    <select name="statut_retrait" class="form-select">
                        <option value="">— Non renseigné —</option>
                        <option value="{{ \App\Models\Attestation::STATUT_RETRAIT_NON_RETIRE }}" @selected($v('statut_retrait') === \App\Models\Attestation::STATUT_RETRAIT_NON_RETIRE)>Non retiré</option>
                        <option value="{{ \App\Models\Attestation::STATUT_RETRAIT_RETIRE }}" @selected($v('statut_retrait') === \App\Models\Attestation::STATUT_RETRAIT_RETIRE)>Retiré</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Date de retrait</label>
                    <input type="date" name="date_retrait" class="form-control" value="{{ $vDate('date_retrait') }}">
                    <div class="form-text">Laissez vide pour utiliser la date du jour si le statut passe à "Retiré".</div>
                </div>
            </div>
        </div>
    </div>

    @unless ($attestation->exists)
        <div class="card shadow-sm mb-3">
            <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier (facultatif)</div>
            <div class="card-body">
                <input type="file" name="fichier" class="form-control">
                <div class="form-text">
                    Facultatif — vous pouvez créer l'attestation sans fichier et le déposer plus tard depuis sa fiche.
                    Taille maximale : {{ $tailleMaxMo }} Mo.
                </div>
            </div>
        </div>
    @endunless

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $attestation->exists ? 'Enregistrer' : 'Créer' }}
    </button>
</form>
@endsection
