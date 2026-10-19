@extends('layouts.portail')

@section('title', 'Mon profil')

@section('content')
{{-- Bandeau de titre teinté — demande explicite du client ("la couleur de
     la partie titre... en bleu"), MÊME classe ".page-header-hero" déjà
     utilisée en haut de chaque écran de resources/views/gestion/*, voir
     public/css/style.css. --}}
<div class="page-header-hero mb-3">
    <h1 class="h4 mb-0">Mon profil</h1>
</div>

{{-- Le statut de validation/complétude du dossier est désormais affiché sur
     "Tableau de bord" (voir portail/tableau-de-bord.blade.php) plutôt
     qu'ici, qui ne garde que les champs modifiables. --}}

@if ($errors->any())
    <div class="alert alert-danger">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

@php $v = fn (string $champ) => old($champ, $enseignant->{$champ}); @endphp

{{--
    Même traitement visuel que les autres écrans de cet espace (demande
    explicite du client, poursuite de "le tableau d bord enseignant manque
    de vie" : "celui-ci aussi. et met le fond de la partie des titre en
    couleur") : l'ancien formulaire — une SEULE grande carte sans en-tête —
    devient 4 cartes thématiques avec un bandeau de titre teinté chacune
    (.header-primary/.header-info/.header-accent/.header-success, même
    convention que partout ailleurs, voir public/css/style.css), À
    L'INTÉRIEUR d'un seul et même <form> (un seul bouton "Enregistrer", une
    seule soumission) — SEUL le découpage visuel change, aucun champ/nom de
    champ/route déplacé ou renommé.
--}}
<div class="stagger" style="max-width: 860px;">
    <form method="POST" action="{{ route('portail.profil.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="card shadow-sm mb-3">
            <div class="card-header header-primary d-flex align-items-center gap-2">
                <i class="bi bi-person-vcard"></i> Identité
            </div>
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    @if ($enseignant->photo)
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($enseignant->photo) }}" alt="" class="rounded-circle" style="width:72px;height:72px;object-fit:cover;">
                    @else
                        <div class="rounded-circle bg-secondary-subtle d-flex align-items-center justify-content-center" style="width:72px;height:72px;">
                            <i class="bi bi-person-fill fs-2 text-muted"></i>
                        </div>
                    @endif
                    <div class="flex-grow-1">
                        <label class="form-label small mb-1">Photo</label>
                        <input type="file" name="photo" class="form-control form-control-sm" accept="image/png,image/jpeg,image/webp">
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Nom <span class="text-danger">*</span></label>
                        <input type="text" name="nom" class="form-control" maxlength="150" value="{{ $v('nom') }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Prénoms <span class="text-danger">*</span></label>
                        <input type="text" name="prenoms" class="form-control" maxlength="150" value="{{ $v('prenoms') }}" required>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header header-info d-flex align-items-center gap-2">
                <i class="bi bi-telephone"></i> Contact
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control" maxlength="150" value="{{ $v('email') }}" required>
                        <div class="form-text">Votre identifiant de connexion.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Téléphone</label>
                        <input type="text" name="telephone" class="form-control" maxlength="50" value="{{ $v('telephone') }}">
                    </div>
                    <div class="col-md-6">
                        <x-repeteur-texte nom="emails_secondaires" libelle="Adresses mail secondaires" type="email"
                            :valeurs="$enseignant->emailsSecondairesListe()" placeholder="autre.adresse@exemple.com"
                            aide="En plus de votre email de connexion ci-dessus." />
                    </div>
                    <div class="col-md-6">
                        <x-repeteur-texte nom="contacts_secondaires" libelle="Contacts secondaires"
                            :valeurs="$enseignant->contactsSecondairesListe()" placeholder="Ex. 70 00 00 00" :maxlength="50"
                            aide="En plus de votre téléphone ci-dessus." />
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header header-accent d-flex align-items-center gap-2">
                <i class="bi bi-geo-alt"></i> État civil
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Date de naissance</label>
                        <input type="date" name="date_naissance" class="form-control" value="{{ $v('date_naissance') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Lieu de naissance</label>
                        <input type="text" name="lieu_naissance" class="form-control" maxlength="150" value="{{ $v('lieu_naissance') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Adresse</label>
                        <input type="text" name="adresse" class="form-control" maxlength="255" value="{{ $v('adresse') }}">
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header header-success d-flex align-items-center gap-2">
                <i class="bi bi-mortarboard"></i> Informations professionnelles
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Grade</label>
                        <select name="grade_id" class="form-select">
                            <option value="">— Non renseigné —</option>
                            @foreach ($grades as $grade)
                                <option value="{{ $grade->id }}" {{ (int) old('grade_id', $enseignant->grade_id) === $grade->id ? 'selected' : '' }}>{{ $grade->libelle }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">Modifiable aussi par l'administration en cas de correction.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Spécialité / domaine d'enseignement</label>
                        <input type="text" name="specialite" class="form-control" maxlength="150" value="{{ $v('specialite') }}">
                    </div>
                    <div class="col-12">
                        <x-repeteur-texte nom="modules_enseignables" libelle="Modules que vous pouvez enseigner"
                            :valeurs="$enseignant->modulesEnseignablesListe()" placeholder="Ex. Algorithmique" />
                    </div>
                </div>
            </div>
        </div>

        {{--
            Changer son mot de passe — demande explicite du client,
            "intègre la gestion des mots de passe également pour leur
            permettre de pouvoir changer de mot de passe" : jusqu'ici le
            seul moyen était "Mot de passe oublié" depuis l'écran de
            connexion (voir App\Http\Controllers\Portail\PortailController::
            profilMettreAJour() pour la validation/sécurité). MÊME
            composant x-champ-mot-de-passe (bouton œil afficher/masquer) que
            partout ailleurs sur la plateforme, voir son docblock — champs
            laissés vides par défaut, DANS LE MÊME FORMULAIRE que le reste
            du profil (un seul bouton "Enregistrer").
        --}}
        <div class="card shadow-sm mb-3">
            <div class="card-header header-primary d-flex align-items-center gap-2">
                <i class="bi bi-shield-lock"></i> Mot de passe
            </div>
            <div class="card-body">
                <p class="text-muted small">Laissez ces champs vides pour ne pas changer votre mot de passe.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Mot de passe actuel</label>
                        <x-champ-mot-de-passe name="mot_de_passe_actuel" autocomplete="current-password" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Nouveau mot de passe</label>
                        <x-champ-mot-de-passe name="nouveau_mot_de_passe" autocomplete="new-password" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Confirmer</label>
                        <x-champ-mot-de-passe name="nouveau_mot_de_passe_confirmation" autocomplete="new-password" />
                    </div>
                </div>
            </div>
        </div>

        <div class="mb-3">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> Enregistrer
            </button>
        </div>
    </form>
</div>
@endsection
