@extends('layouts.gestion')

@section('title', ($etudiant ? 'Modifier — ' : 'Nouveau — ').'Dossier étudiant')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $etudiant ? 'Modifier le dossier étudiant' : 'Nouveau dossier étudiant' }}</h1>
    <a href="{{ $etudiant ? route('gestion.etudiants.show', $etudiant->id) : route('gestion.etudiants.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php
    $v = fn (string $champ, $defaut = null) => old($champ, $etudiant->{$champ} ?? $defaut);
    // Champs date (suivi des étudiants, 07/12/2026) : format attendu par <input type="date">.
    $d = fn (string $champ) => old($champ, $etudiant?->{$champ}?->format('Y-m-d'));
@endphp

<form method="POST"
      action="{{ $etudiant ? route('gestion.etudiants.update', $etudiant->id) : route('gestion.etudiants.store') }}"
      style="max-width: 780px;">
    @csrf
    @if ($etudiant) @method('PUT') @endif

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent"><i class="bi bi-person-vcard"></i> Identité</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Matricule <span class="text-danger">*</span></label>
                    <input type="text" name="matricule" class="form-control" maxlength="50" value="{{ $v('matricule') }}" required>
                    <div class="form-text">Unique pour tout le parcours de l'étudiant à INGRIDD.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Nom <span class="text-danger">*</span></label>
                    <input type="text" name="nom" class="form-control" maxlength="150" value="{{ $v('nom') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Prénoms <span class="text-danger">*</span></label>
                    <input type="text" name="prenoms" class="form-control" maxlength="150" value="{{ $v('prenoms') }}" required>
                </div>
                {{-- Suivi des étudiants (07/12/2026) — champs facultatifs. --}}
                <div class="col-md-4">
                    <label class="form-label">Sexe</label>
                    <select name="sexe" class="form-select">
                        <option value="">—</option>
                        @foreach (\App\Models\Etudiant::SEXES as $cle => $libelle)
                            <option value="{{ $cle }}" @selected($v('sexe') === $cle)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Date de naissance</label>
                    <input type="date" name="date_naissance" class="form-control" value="{{ $d('date_naissance') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Lieu de naissance</label>
                    <input type="text" name="lieu_naissance" class="form-control" maxlength="150" value="{{ $v('lieu_naissance') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Nationalité</label>
                    <input type="text" name="nationalite" class="form-control" maxlength="100" value="{{ $v('nationalite') }}" placeholder="ex. Burkinabè">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Téléphone</label>
                    <input type="text" name="telephone" class="form-control" maxlength="50" value="{{ $v('telephone') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Autre téléphone</label>
                    <input type="text" name="telephone_secondaire" class="form-control" maxlength="50" value="{{ $v('telephone_secondaire') }}">
                </div>
                <div class="col-md-8">
                    <label class="form-label">E-mail</label>
                    <input type="email" name="email" class="form-control" maxlength="150" value="{{ $v('email') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">N° de lecteur (bibliothèque)</label>
                    <input type="text" name="matricule_bibliotheque" class="form-control" maxlength="50" value="{{ $v('matricule_bibliotheque') }}">
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent"><i class="bi bi-compass"></i> Entrée à INGRIDD et devenir</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Année d'entrée</label>
                    <input type="number" name="annee_entree" class="form-control" min="1980" max="2100" value="{{ $v('annee_entree') }}" placeholder="ex. 2018">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Statut à l'entrée</label>
                    <select name="statut_entree" class="form-select">
                        <option value="">—</option>
                        @foreach (\App\Models\Etudiant::STATUTS_ENTREE as $cle => $libelle)
                            <option value="{{ $cle }}" @selected($v('statut_entree') === $cle)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4"></div>
                <div class="col-md-4">
                    <label class="form-label">Situation actuelle</label>
                    <select name="situation_actuelle" class="form-select">
                        <option value="">—</option>
                        @foreach (\App\Models\Etudiant::SITUATIONS as $cle => $libelle)
                            <option value="{{ $cle }}" @selected($v('situation_actuelle') === $cle)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Employeur / structure</label>
                    <input type="text" name="employeur_actuel" class="form-control" maxlength="150" value="{{ $v('employeur_actuel') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Situation connue au</label>
                    <input type="date" name="situation_mise_a_jour_le" class="form-control" value="{{ $d('situation_mise_a_jour_le') }}">
                    <div class="form-text">Mise à la date du jour si laissée telle quelle après un changement.</div>
                </div>
            </div>
        </div>
    </div>

    @unless ($etudiant)
        {{-- Uniquement à la création : la première inscription de l'étudiant
             (voir EtudiantController::store()) — les inscriptions des années
             suivantes s'ajoutent depuis la fiche du dossier (show.blade.php),
             jamais depuis ce formulaire. --}}
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-transparent"><i class="bi bi-calendar-check"></i> Inscription</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Année académique <span class="text-danger">*</span></label>
                        <select name="annee_academique_id" class="form-select" required>
                            <option value="">— Choisir —</option>
                            @foreach ($anneesAcademiques as $annee)
                                <option value="{{ $annee->id }}" @selected(old('annee_academique_id') == $annee->id)>{{ $annee->libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Niveau <span class="text-danger">*</span></label>
                        <select name="niveau_id" class="form-select" required>
                            <option value="">— Choisir —</option>
                            @foreach ($niveaux as $niveau)
                                <option value="{{ $niveau->id }}" @selected(old('niveau_id') == $niveau->id)>{{ $niveau->libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Filière <span class="text-danger">*</span></label>
                        <select name="filiere_id" class="form-select" required>
                            <option value="">— Choisir —</option>
                            @foreach ($filieres as $filiere)
                                <option value="{{ $filiere->id }}" @selected(old('filiere_id') == $filiere->id)>{{ $filiere->libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>
    @endunless

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $etudiant ? 'Enregistrer' : 'Créer le dossier' }}
    </button>
</form>
@endsection
