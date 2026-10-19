@extends('layouts.gestion')

@section('title', ($personnel ? 'Modifier — ' : 'Nouvelle — ').'fiche personnel')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $personnel ? 'Modifier la fiche personnel' : 'Nouvelle fiche personnel' }}</h1>
    <a href="{{ $personnel ? route('gestion.personnel.show', $personnel->id) : route('gestion.personnel.index') }}" class="btn btn-outline-secondary">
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

@php $v = fn (string $champ, $defaut = null) => old($champ, $personnel->{$champ} ?? $defaut); @endphp

<form method="POST"
      action="{{ $personnel ? route('gestion.personnel.update', $personnel->id) : route('gestion.personnel.store') }}"
      enctype="multipart/form-data" style="max-width: 860px;">
    @csrf
    @if ($personnel) @method('PUT') @endif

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
                    <label class="form-label">Fonction</label>
                    <input type="text" name="fonction" class="form-control" maxlength="150" value="{{ $v('fonction') }}" placeholder="Ex. Secrétaire, Comptable...">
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
                    @if ($personnel?->photo)
                        <div class="form-text">Laisser vide pour garder la photo actuelle.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent"><i class="bi bi-key"></i> Compte de connexion</div>
        <div class="card-body">
            @unless ($personnel)
                {{--
                    "Il y a des personnel qui ont d'autres rôles dans le
                    système (secrétaire, chargée de cours...), il faudrait
                    permettre à un utilisateur d'avoir un autre rôle pour les
                    personnel" — demande explicite du client : évite de créer
                    un SECOND compte pour quelqu'un qui en a déjà un pour un
                    autre usage de la plateforme. Même mécanique de bascule
                    (radios + blocs togglés en JS) que gestion/messagerie/
                    nouveau.blade.php. Uniquement à la création : une fiche
                    déjà créée garde le même compte lié (voir le docblock de
                    PersonnelController::validerModeCompte()).
                --}}
                <div class="mb-3">
                    <label class="form-label d-block">Ce compte doit-il être...</label>
                    <div class="form-check">
                        <input type="radio" name="mode_compte" id="modeCompteNouveau" class="form-check-input"
                               value="nouveau" data-cible="#personnel-bloc-compte-nouveau" @checked(old('mode_compte', 'nouveau') === 'nouveau')>
                        <label class="form-check-label" for="modeCompteNouveau">Un nouveau compte, créé avec cette fiche</label>
                    </div>
                    <div class="form-check">
                        <input type="radio" name="mode_compte" id="modeCompteExistant" class="form-check-input"
                               value="existant" data-cible="#personnel-bloc-compte-existant" @checked(old('mode_compte') === 'existant')>
                        <label class="form-check-label" for="modeCompteExistant">Un compte qui existe déjà (secrétariat, chargée de cours...)</label>
                    </div>
                </div>
            @endunless

            <div id="personnel-bloc-compte-nouveau" class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" maxlength="150" value="{{ $v('email') }}" required>
                    <div class="form-text">
                        @if ($personnel)
                            Identifiant de connexion du compte lié.
                        @else
                            Un compte de connexion sera créé automatiquement avec cet email — un lien de définition de mot de passe lui sera envoyé.
                        @endif
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Téléphone</label>
                    <input type="text" name="telephone" class="form-control" maxlength="50" value="{{ $v('telephone') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Rôle <span class="text-danger">*</span></label>
                    <select name="role" class="form-select" required>
                        <option value="">— Choisir —</option>
                        @foreach ($roles as $slug => $nom)
                            <option value="{{ $slug }}" @selected(old('role', $personnel?->utilisateur?->role) === $slug)>{{ $nom }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Le rôle détermine les permissions du compte sur la plateforme (voir Administration &gt; Rôles &amp; permissions).</div>
                </div>
            </div>

            @unless ($personnel)
                <div id="personnel-bloc-compte-existant" class="row g-3 d-none">
                    <div class="col-md-8">
                        <label class="form-label">Compte à lier <span class="text-danger">*</span></label>
                        <select name="compte_existant_id" class="form-select">
                            <option value="" disabled @selected(! old('compte_existant_id'))>— Choisir —</option>
                            @foreach ($comptesDisponibles as $compte)
                                <option value="{{ $compte->id }}" @selected((int) old('compte_existant_id') === $compte->id)>{{ $compte->name }} ({{ $compte->email }})</option>
                            @endforeach
                        </select>
                        <div class="form-text">Son rôle actuel (voir Administration &gt; Utilisateurs) n'est pas modifié — ses droits sont conservés tels quels. Aucune invitation n'est envoyée, la personne a déjà un mot de passe.</div>
                        @if ($comptesDisponibles->isEmpty())
                            <div class="form-text text-warning">Aucun compte disponible : tous les comptes existants sont déjà liés à une fiche, ou réservés au module Enseignant.</div>
                        @endif
                    </div>
                </div>
            @endunless
        </div>
    </div>

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $personnel ? 'Enregistrer' : 'Créer la fiche' }}
    </button>
</form>
@endsection

@unless ($personnel)
    @section('scripts')
        <script>
            (function () {
                const boutons = document.querySelectorAll('input[name="mode_compte"]');
                if (! boutons.length) return;

                const blocNouveau = document.getElementById('personnel-bloc-compte-nouveau');
                const blocExistant = document.getElementById('personnel-bloc-compte-existant');

                function actualiser() {
                    const coche = document.querySelector('input[name="mode_compte"]:checked');
                    const existant = coche && coche.value === 'existant';

                    blocNouveau.classList.toggle('d-none', existant);
                    blocNouveau.querySelectorAll('input[required], select[required]').forEach(function (champ) {
                        champ.disabled = existant;
                    });

                    blocExistant.classList.toggle('d-none', ! existant);
                    const selectExistant = blocExistant.querySelector('select[name="compte_existant_id"]');
                    if (selectExistant) {
                        selectExistant.required = existant;
                        selectExistant.disabled = ! existant;
                    }
                }

                boutons.forEach(function (bouton) { bouton.addEventListener('change', actualiser); });
                actualiser();
            })();
        </script>
    @endsection
@endunless
