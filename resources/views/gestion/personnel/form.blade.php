@extends('layouts.gestion')

@section('title', ($personnel ? 'Modifier — ' : 'Nouvelle — ').'fiche personnel')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $personnel ? 'Modifier la fiche personnel' : 'Nouvelle fiche personnel' }}</h1>
    <a href="{{ $personnel ? route('gestion.personnel.show', $personnel->id) : route('gestion.personnel.index') }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour
    </a>
</div>

@php
    $v = fn (string $champ, $defaut = null) => old($champ, $personnel->{$champ} ?? $defaut);
    // Demandes explicites du client : "Aucun compte" est désormais le choix
    // par défaut (plus aucun compte créé sans décision explicite), et seul
    // un administrateur peut assigner/modifier le rôle d'un compte — voir
    // PersonnelController::validerModeCompte()/validerCompte() pour les
    // mêmes gardes côté serveur (défense en profondeur contre une requête
    // forgée qui contournerait ce simple masquage côté vue).
    $estAdmin = Auth::user()?->role === \App\Models\User::ROLE_ADMIN;
@endphp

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
            {{--
                Email/Téléphone appartiennent à la FICHE elle-même (colonne
                `personnels.email`, toujours requise — voir
                PersonnelController::validerIdentite()), indépendamment de
                l'existence ou non d'un compte de connexion : affichés ici,
                en dehors de tout bloc togglé par le mode de compte
                ci-dessous. BUG CORRIGÉ ICI : l'ancienne version masquait ET
                désactivait ce même champ Email dès que "Compte existant"
                était choisi (il appartenait au bloc "nouveau compte" togglé
                en JS) — le champ requis n'était alors plus du tout envoyé
                et la validation serveur échouait toujours dans ce cas.
            --}}
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" maxlength="150" value="{{ $v('email') }}" required>
                    <div class="form-text">
                        @if ($personnel?->utilisateur)
                            Email de contact de la fiche — également l'identifiant de connexion du compte lié.
                        @else
                            Email de contact de la fiche.
                        @endif
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Téléphone</label>
                    <input type="text" name="telephone" class="form-control" maxlength="50" value="{{ $v('telephone') }}">
                </div>
            </div>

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

                    "Aucun compte" par défaut, "Nouveau compte" (qui impose
                    de choisir un rôle) réservé à l'administrateur — demandes
                    explicites du client.
                --}}
                <div class="mb-3">
                    <label class="form-label d-block">Compte de connexion pour cette personne</label>
                    <div class="form-check">
                        <input type="radio" name="mode_compte" id="modeCompteAucun" class="form-check-input"
                               value="aucun" @checked(old('mode_compte', 'aucun') === 'aucun')>
                        <label class="form-check-label" for="modeCompteAucun">Aucun compte pour l'instant</label>
                    </div>
                    <div class="form-check">
                        <input type="radio" name="mode_compte" id="modeCompteExistant" class="form-check-input"
                               value="existant" @checked(old('mode_compte') === 'existant')>
                        <label class="form-check-label" for="modeCompteExistant">Un compte qui existe déjà (secrétariat, chargée de cours...)</label>
                    </div>
                    @if ($estAdmin)
                        <div class="form-check">
                            <input type="radio" name="mode_compte" id="modeCompteNouveau" class="form-check-input"
                                   value="nouveau" @checked(old('mode_compte') === 'nouveau')>
                            <label class="form-check-label" for="modeCompteNouveau">Un nouveau compte, créé avec cette fiche</label>
                        </div>
                    @endif
                </div>

                @if ($estAdmin)
                    <div id="personnel-bloc-compte-nouveau" class="row g-3 d-none">
                        <div class="col-md-6">
                            <label class="form-label">Rôle <span class="text-danger">*</span></label>
                            <select name="role" class="form-select">
                                <option value="">— Choisir —</option>
                                @foreach ($roles as $slug => $nom)
                                    <option value="{{ $slug }}" @selected(old('role') === $slug)>{{ $nom }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Le rôle détermine les permissions du compte sur la plateforme (voir Administration &gt; Rôles &amp; permissions). Un lien de définition de mot de passe sera envoyé à l'email ci-dessus.</div>
                        </div>
                    </div>
                @endif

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

            @if ($personnel)
                @if ($personnel->utilisateur)
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Rôle</label>
                            @if ($estAdmin)
                                <select name="role" class="form-select">
                                    @foreach ($roles as $slug => $nom)
                                        <option value="{{ $slug }}" @selected(old('role', $personnel->utilisateur->role) === $slug)>{{ $nom }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Le rôle détermine les permissions du compte sur la plateforme (voir Administration &gt; Rôles &amp; permissions).</div>
                            @else
                                <input type="text" class="form-control" value="{{ $roles[$personnel->utilisateur->role] ?? $personnel->utilisateur->role }}" disabled>
                                <div class="form-text">Seul un administrateur peut modifier le rôle de ce compte.</div>
                            @endif
                        </div>
                    </div>
                @elseif ($estAdmin)
                    {{--
                        Fiche sans compte (cas désormais courant, "Aucun
                        compte" étant le choix par défaut à la création) —
                        un administrateur peut en créer un maintenant, depuis
                        cet écran d'édition.
                    --}}
                    <div class="form-check mb-2">
                        <input type="checkbox" name="creer_compte" value="1" id="personnelCreerCompte" class="form-check-input" @checked(old('creer_compte'))>
                        <label class="form-check-label" for="personnelCreerCompte">Créer un compte de connexion maintenant pour cette personne</label>
                    </div>
                    <div id="personnel-bloc-creer-compte" class="row g-3 d-none">
                        <div class="col-md-6">
                            <label class="form-label">Rôle <span class="text-danger">*</span></label>
                            <select name="role" class="form-select">
                                <option value="">— Choisir —</option>
                                @foreach ($roles as $slug => $nom)
                                    <option value="{{ $slug }}" @selected(old('role') === $slug)>{{ $nom }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Un lien de définition de mot de passe sera envoyé à {{ $personnel->email }}.</div>
                        </div>
                    </div>
                @else
                    <p class="text-muted small mb-0"><i class="bi bi-info-circle"></i> Aucun compte de connexion. Seul un administrateur peut en créer un depuis cette fiche.</p>
                @endif
            @endif
        </div>
    </div>

    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg"></i> {{ $personnel ? 'Enregistrer' : 'Créer la fiche' }}
    </button>
</form>
@endsection

@section('scripts')
    @unless ($personnel)
        <script>
            (function () {
                const boutons = document.querySelectorAll('input[name="mode_compte"]');
                if (! boutons.length) return;

                const blocNouveau = document.getElementById('personnel-bloc-compte-nouveau');
                const blocExistant = document.getElementById('personnel-bloc-compte-existant');

                function actualiser() {
                    const coche = document.querySelector('input[name="mode_compte"]:checked');
                    const mode = coche ? coche.value : 'aucun';

                    if (blocNouveau) {
                        const estNouveau = mode === 'nouveau';
                        blocNouveau.classList.toggle('d-none', ! estNouveau);
                        blocNouveau.querySelectorAll('select[name="role"]').forEach(function (champ) {
                            champ.required = estNouveau;
                            champ.disabled = ! estNouveau;
                        });
                    }

                    const estExistant = mode === 'existant';
                    blocExistant.classList.toggle('d-none', ! estExistant);
                    const selectExistant = blocExistant.querySelector('select[name="compte_existant_id"]');
                    if (selectExistant) {
                        selectExistant.required = estExistant;
                        selectExistant.disabled = ! estExistant;
                    }
                }

                boutons.forEach(function (bouton) { bouton.addEventListener('change', actualiser); });
                actualiser();
            })();
        </script>
    @endunless

    @if ($personnel && $estAdmin && ! $personnel->utilisateur)
        <script>
            (function () {
                const caseCreer = document.getElementById('personnelCreerCompte');
                if (! caseCreer) return;

                const bloc = document.getElementById('personnel-bloc-creer-compte');

                function actualiser() {
                    bloc.classList.toggle('d-none', ! caseCreer.checked);
                    const champRole = bloc.querySelector('select[name="role"]');
                    if (champRole) {
                        champRole.required = caseCreer.checked;
                        champRole.disabled = ! caseCreer.checked;
                    }
                }

                caseCreer.addEventListener('change', actualiser);
                actualiser();
            })();
        </script>
    @endif
@endsection
