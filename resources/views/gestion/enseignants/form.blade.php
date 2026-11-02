@extends('layouts.gestion')

@section('title', ($enseignant ? 'Modifier — ' : 'Nouvelle — ').'fiche enseignant')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $enseignant ? 'Modifier la fiche enseignant' : 'Nouvelle fiche enseignant' }}</h1>
    <a href="{{ $enseignant ? route('gestion.enseignants.show', $enseignant->id) : route('gestion.enseignants.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php $v = fn (string $champ, $defaut = null) => old($champ, $enseignant->{$champ} ?? $defaut); @endphp

<form method="POST"
      action="{{ $enseignant ? route('gestion.enseignants.update', $enseignant->id) : route('gestion.enseignants.store') }}"
      enctype="multipart/form-data" style="max-width: 860px;">
    @csrf
    @if ($enseignant) @method('PUT') @endif

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent"><i class="bi bi-person-vcard"></i> Identité</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Nom <span class="text-danger">*</span></label>
                    <input type="text" name="nom" class="form-control" maxlength="150" value="{{ $v('nom') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Prénoms <span class="text-danger">*</span></label>
                    <input type="text" name="prenoms" class="form-control" maxlength="150" value="{{ $v('prenoms') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Spécialité / domaine d'enseignement</label>
                    <input type="text" name="specialite" class="form-control" maxlength="150" value="{{ $v('specialite') }}" placeholder="Ex. Mathématiques, Informatique...">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Statut <span class="text-danger">*</span></label>
                    <select name="statut" class="form-select" required>
                        @foreach (\App\Models\Enseignant::STATUTS as $code => $libelle)
                            <option value="{{ $code }}" {{ old('statut', $enseignant?->statut ?? \App\Models\Enseignant::STATUT_EN_POSTE) === $code ? 'selected' : '' }}>{{ $libelle }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Permet de distinguer les enseignants réellement en poste des candidats ayant postulé pour une vacation.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Grade</label>
                    <select name="grade_id" class="form-select">
                        <option value="">— Non renseigné —</option>
                        @foreach ($grades as $grade)
                            <option value="{{ $grade->id }}" {{ (int) old('grade_id', $enseignant?->grade_id) === $grade->id ? 'selected' : '' }}>{{ $grade->libelle }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Justifié par une pièce du dossier (ex. arrêté/attestation de grade). Liste gérée depuis Référentiels &gt; Grades.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Date de naissance</label>
                    <input type="date" name="date_naissance" class="form-control" value="{{ $v('date_naissance') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Lieu de naissance</label>
                    <input type="text" name="lieu_naissance" class="form-control" maxlength="150" value="{{ $v('lieu_naissance') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Date d'embauche</label>
                    <input type="date" name="date_embauche" class="form-control" value="{{ $v('date_embauche') }}">
                </div>
                <div class="col-md-8">
                    <label class="form-label">Adresse</label>
                    <input type="text" name="adresse" class="form-control" maxlength="255" value="{{ $v('adresse') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Photo</label>
                    <input type="file" name="photo" class="form-control" accept="image/png,image/jpeg,image/webp">
                    @if ($enseignant?->photo)
                        <div class="form-text">Laisser vide pour garder la photo actuelle.</div>
                    @endif
                </div>
                <div class="col-12">
                    <x-repeteur-texte nom="modules_enseignables" libelle="Modules qu'il/elle peut enseigner"
                        :valeurs="$enseignant?->modulesEnseignablesListe() ?? []" placeholder="Ex. Algèbre L1" />
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent"><i class="bi bi-envelope"></i> Coordonnées</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" maxlength="150" value="{{ $v('email') }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Téléphone</label>
                    <input type="text" name="telephone" class="form-control" maxlength="50" value="{{ $v('telephone') }}">
                </div>
                <div class="col-md-6">
                    <x-repeteur-texte nom="emails_secondaires" libelle="Adresses mail secondaires" type="email"
                        :valeurs="$enseignant?->emailsSecondairesListe() ?? []" placeholder="autre.adresse@exemple.com"
                        aide="En plus de l'email principal ci-dessus." />
                </div>
                <div class="col-md-6">
                    <x-repeteur-texte nom="contacts_secondaires" libelle="Contacts secondaires"
                        :valeurs="$enseignant?->contactsSecondairesListe() ?? []" placeholder="Ex. 70 00 00 00" :maxlength="50"
                        aide="En plus du téléphone ci-dessus." />
                </div>
            </div>
        </div>
    </div>

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $enseignant ? 'Enregistrer' : 'Créer la fiche' }}
    </button>
</form>
@endsection
