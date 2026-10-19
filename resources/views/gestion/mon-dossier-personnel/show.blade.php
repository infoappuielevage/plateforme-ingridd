@extends('layouts.gestion')

@section('title', 'Mon dossier')

@section('content')
<div class="d-flex flex-wrap align-items-center gap-3 mb-3">
    @if ($personnel->photo)
        <img src="{{ Illuminate\Support\Facades\Storage::disk('public')->url($personnel->photo) }}" alt="" class="rounded-circle" style="width:56px;height:56px;object-fit:cover;">
    @else
        <div class="rounded-circle bg-secondary-subtle d-flex align-items-center justify-content-center" style="width:56px;height:56px;">
            <i class="bi bi-person-fill fs-4 text-muted"></i>
        </div>
    @endif
    <div>
        <h1 class="h3 mb-0">Mon dossier</h1>
        <p class="text-muted small mb-0">{{ $personnel->nomComplet() }}@if ($personnel->fonction) — {{ $personnel->fonction }} @endif</p>
    </div>
</div>

{{-- Statut de validation — EN LECTURE SEULE ici : seul un administrateur
     peut valider un dossier (voir PersonnelController::valider()), jamais
     son propriétaire. --}}
@if ($personnel->estValide())
    <div class="alert alert-success d-flex align-items-center gap-2">
        <i class="bi bi-patch-check-fill fs-5"></i>
        <div>Votre dossier a été vérifié et validé le {{ $personnel->valide_le->format('d/m/Y à H:i') }}.</div>
    </div>
@elseif (! $personnel->estComplet())
    <div class="alert alert-warning d-flex align-items-center gap-2">
        <i class="bi bi-exclamation-diamond-fill fs-5"></i>
        <div>Votre dossier est incomplet — complétez les pièces manquantes ci-dessous.</div>
    </div>
@endif

@if (session('succes'))
    <div class="alert alert-success">{{ session('succes') }}</div>
@endif

@if ($errors->any())
    <div class="alert alert-danger">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

{{--
    "Actualiser les informations de leur compte" — demande explicite du
    client, MÊME PÉRIMÈTRE que portail/profil.blade.php (identité/contact
    uniquement) : `fonction`/`date_embauche`/le rôle restent réservés à
    l'administration (Ressources humaines > Personnel), pas modifiables ici
    — affichés en LECTURE SEULE ci-dessous, avec une note le précisant.

    Présentation reprise de gestion/personnel/show.blade.php (demande
    explicite du client, "organise les données... comme dans
    l'administrateur") : une fiche en lecture (<dl>) par défaut, PLUTÔT
    qu'un formulaire ouvert en permanence — avec un bouton "Modifier" qui
    bascule vers le formulaire d'édition (déjà présent avant ce changement,
    inchangé). Bascule en JS pur (voir @section('scripts') plus bas), MÊME
    PRINCIPE que le radio-toggle de gestion/personnel/form.blade.php — pas
    d'aller-retour serveur juste pour afficher le formulaire. Rouvre
    directement en mode édition s'il y a des erreurs de validation (sinon
    la personne ne verrait pas où corriger).
--}}
<div class="card shadow-sm mb-3" style="max-width: 760px;">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span><i class="bi bi-person-lines-fill"></i> Mes informations</span>
        <button type="button" id="mon-dossier-bouton-modifier" class="btn btn-sm btn-outline-secondary {{ $errors->any() ? 'd-none' : '' }}">
            <i class="bi bi-pencil"></i> Modifier
        </button>
    </div>
    <div class="card-body">
        <div id="mon-dossier-lecture" class="{{ $errors->any() ? 'd-none' : '' }}">
            <dl class="row mb-0 small">
                <dt class="col-5 col-md-4">Nom</dt><dd class="col-7 col-md-8">{{ $personnel->nom }}</dd>
                <dt class="col-5 col-md-4">Prénoms</dt><dd class="col-7 col-md-8">{{ $personnel->prenoms }}</dd>
                <dt class="col-5 col-md-4">Email</dt><dd class="col-7 col-md-8">{{ $personnel->email }}</dd>
                <dt class="col-5 col-md-4">Téléphone</dt><dd class="col-7 col-md-8">{{ $personnel->telephone ?? '—' }}</dd>
                <dt class="col-5 col-md-4">Date de naissance</dt><dd class="col-7 col-md-8">{{ $personnel->date_naissance?->format('d/m/Y') ?? '—' }}</dd>
                <dt class="col-5 col-md-4">Lieu de naissance</dt><dd class="col-7 col-md-8">{{ $personnel->lieu_naissance ?? '—' }}</dd>
                <dt class="col-5 col-md-4">Adresse</dt><dd class="col-7 col-md-8">{{ $personnel->adresse ?? '—' }}</dd>
            </dl>
            <hr>
            <dl class="row mb-0 small text-muted">
                <dt class="col-5 col-md-4">Fonction</dt><dd class="col-7 col-md-8">{{ $personnel->fonction ?? '—' }}</dd>
                <dt class="col-5 col-md-4">Date d'embauche</dt><dd class="col-7 col-md-8">{{ $personnel->date_embauche?->format('d/m/Y') ?? '—' }}</dd>
            </dl>
            <p class="form-text mb-0">Fonction et date d'embauche sont gérées par l'administration (Ressources humaines).</p>
        </div>

        <form id="mon-dossier-edition" method="POST" action="{{ route('gestion.mon-dossier-personnel.update') }}" enctype="multipart/form-data" class="{{ $errors->any() ? '' : 'd-none' }}">
            @csrf
            @method('PUT')

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Nom <span class="text-danger">*</span></label>
                    <input type="text" name="nom" class="form-control" maxlength="150" value="{{ old('nom', $personnel->nom) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Prénoms <span class="text-danger">*</span></label>
                    <input type="text" name="prenoms" class="form-control" maxlength="150" value="{{ old('prenoms', $personnel->prenoms) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" maxlength="150" value="{{ old('email', $personnel->email) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Téléphone</label>
                    <input type="text" name="telephone" class="form-control" maxlength="50" value="{{ old('telephone', $personnel->telephone) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Date de naissance</label>
                    <input type="date" name="date_naissance" class="form-control" value="{{ old('date_naissance', $personnel->date_naissance?->format('Y-m-d')) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Lieu de naissance</label>
                    <input type="text" name="lieu_naissance" class="form-control" maxlength="150" value="{{ old('lieu_naissance', $personnel->lieu_naissance) }}">
                </div>
                <div class="col-12">
                    <label class="form-label">Adresse</label>
                    <input type="text" name="adresse" class="form-control" maxlength="255" value="{{ old('adresse', $personnel->adresse) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Photo</label>
                    <input type="file" name="photo" class="form-control" accept="image/png,image/jpeg,image/webp">
                    @if ($personnel->photo)
                        <div class="form-text">Laisser vide pour garder la photo actuelle.</div>
                    @endif
                </div>
            </div>

            <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg"></i> Enregistrer
                </button>
                <button type="button" id="mon-dossier-bouton-annuler" class="btn btn-outline-secondary">
                    Annuler
                </button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm mb-3" style="max-width: 760px;">
    <div class="card-header bg-transparent"><i class="bi bi-folder2-open"></i> Mes pièces</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 30%;">Pièce</th>
                    <th>Fichier</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($fichiers as $fichier)
                    <tr>
                        <td style="width: 30%;">{{ $fichier->libelle() }}</td>
                        <td>@include('gestion.mon-dossier-personnel._fichier', ['fichier' => $fichier])</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="2" class="text-muted small py-3">Aucune pièce attendue pour l'instant.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-transparent">
        <div class="form-text mb-0">Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</div>
    </div>
</div>
@endsection

@section('scripts')
    <script>
        (function () {
            const boutonModifier = document.getElementById('mon-dossier-bouton-modifier');
            const boutonAnnuler = document.getElementById('mon-dossier-bouton-annuler');
            const blocLecture = document.getElementById('mon-dossier-lecture');
            const blocEdition = document.getElementById('mon-dossier-edition');
            if (! boutonModifier || ! blocLecture || ! blocEdition) return;

            boutonModifier.addEventListener('click', function () {
                blocLecture.classList.add('d-none');
                boutonModifier.classList.add('d-none');
                blocEdition.classList.remove('d-none');
            });

            boutonAnnuler?.addEventListener('click', function () {
                blocEdition.classList.add('d-none');
                blocLecture.classList.remove('d-none');
                boutonModifier.classList.remove('d-none');
            });
        })();
    </script>
@endsection
