@extends('layouts.gestion')

@section('title', ($utilisateur ? 'Modifier — ' : 'Ajouter — ').'un utilisateur')

@section('content')
<h1 class="h3">Utilisateurs</h1>
<h2 class="h5">{{ $utilisateur ? 'Modifier' : 'Ajouter' }}</h2>

<div class="card shadow-sm" style="max-width: 620px;">
<div class="card-body">
<form method="POST"
      action="{{ $utilisateur ? route('gestion.utilisateurs.update', $utilisateur->id) : route('gestion.utilisateurs.store') }}">
    @csrf
    @if ($utilisateur) @method('PUT') @endif

    <div class="row g-3">
        <div class="col-12">
            <label class="form-label">Nom complet <span class="text-danger">*</span></label>
            <input type="text" name="name" class="form-control" maxlength="150"
                   value="{{ old('name', $utilisateur->name ?? '') }}" required>
        </div>

        <div class="col-12">
            <label class="form-label">Email <span class="text-danger">*</span></label>
            <input type="email" name="email" class="form-control" maxlength="150"
                   value="{{ old('email', $utilisateur->email ?? '') }}" required>
        </div>

        <div class="col-12">
            <label class="form-label">Rôle <span class="text-danger">*</span></label>
            <select name="role" class="form-select" required>
                <option value="" disabled @selected(! old('role', $utilisateur->role ?? ''))>— Choisir —</option>
                @foreach ($roles as $slug => $nom)
                    <option value="{{ $slug }}" @selected(old('role', $utilisateur->role ?? '') === $slug)>{{ $nom }}</option>
                @endforeach
            </select>
        </div>

        @unless ($utilisateur)
            {{-- Invitation par e-mail (08/12/2026) : cochée par défaut —
                 l'utilisateur choisit lui-même son mot de passe via un lien
                 personnel valable 24 h ; aucun mot de passe ne circule. --}}
            <div class="col-12">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" name="envoyer_invitation" value="1" id="envoyerInvitation"
                           @checked(old('envoyer_invitation', $errors->any() ? null : '1'))
                           onchange="document.getElementById('zoneMotDePasse').classList.toggle('d-none', this.checked); document.querySelector('#zoneMotDePasse input[name=password]').required = ! this.checked;">
                    <label class="form-check-label" for="envoyerInvitation">
                        <strong>Envoyer un e-mail d'invitation</strong> — l'utilisateur choisit lui-même son mot de passe (recommandé)
                    </label>
                </div>
            </div>
        @endunless

        <div class="col-12 {{ ! $utilisateur && old('envoyer_invitation', $errors->any() ? null : '1') ? 'd-none' : '' }}" id="zoneMotDePasse">
            <label class="form-label">Mot de passe @unless ($utilisateur) <span class="text-danger">*</span> @endunless</label>
            <x-champ-mot-de-passe name="password" minlength="10" autocomplete="new-password"
                   :required="! $utilisateur && ! old('envoyer_invitation', $errors->any() ? null : '1')" />
            @if ($utilisateur)
                <div class="form-text">Laisser vide pour ne pas modifier le mot de passe existant. Pour qu'il le choisisse lui-même, utilisez « Réinitialiser le mot de passe » dans la liste.</div>
            @else
                <div class="form-text">10 caractères minimum, avec au moins une majuscule, une minuscule et un chiffre.</div>
            @endif
        </div>
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary">{{ $utilisateur ? 'Enregistrer' : 'Ajouter' }}</button>
        <a href="{{ route('gestion.utilisateurs.index') }}" class="btn btn-outline-secondary">Annuler</a>
    </div>
</form>
</div>
</div>
@endsection
