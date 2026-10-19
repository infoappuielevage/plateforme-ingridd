@extends('layouts.gestion')

@section('title', 'Enseignants')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex align-items-center gap-3">
        @if ($enseignant->photo)
            <img src="{{ Illuminate\Support\Facades\Storage::disk('public')->url($enseignant->photo) }}" alt="" class="rounded-circle" style="width:56px;height:56px;object-fit:cover;">
        @else
            <div class="rounded-circle bg-secondary-subtle d-flex align-items-center justify-content-center" style="width:56px;height:56px;">
                <i class="bi bi-person-fill fs-4 text-muted"></i>
            </div>
        @endif
        <div>
            <h1 class="h3 mb-0">{{ $enseignant->nomComplet() }}</h1>
            <p class="text-muted small mb-0">
                {{ $enseignant->specialite ?? 'Spécialité non précisée' }}
                @if ($enseignant->gradeLibelle())
                    <span class="badge text-bg-secondary ms-1">{{ $enseignant->gradeLibelle() }}</span>
                @endif
            </p>
        </div>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('enseignants', 'edit'))
            <a href="{{ route('gestion.enseignants.edit', $enseignant->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        <a href="{{ route('gestion.enseignants.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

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

@php
    $peutModifier = \App\Support\ResourceAccess::can('enseignants', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('enseignants', 'delete');
@endphp

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-transparent"><i class="bi bi-person-lines-fill"></i> Informations personnelles</div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-5">Email</dt><dd class="col-7">{{ $enseignant->email }}</dd>
                    @if ($enseignant->emailsSecondairesListe())
                        <dt class="col-5">Autres adresses mail</dt>
                        <dd class="col-7">{{ implode(', ', $enseignant->emailsSecondairesListe()) }}</dd>
                    @endif
                    <dt class="col-5">Téléphone</dt><dd class="col-7">{{ $enseignant->telephone ?? '—' }}</dd>
                    @if ($enseignant->contactsSecondairesListe())
                        <dt class="col-5">Autres contacts</dt>
                        <dd class="col-7">{{ implode(', ', $enseignant->contactsSecondairesListe()) }}</dd>
                    @endif
                    <dt class="col-5">Date de naissance</dt><dd class="col-7">{{ $enseignant->date_naissance?->format('d/m/Y') ?? '—' }}</dd>
                    <dt class="col-5">Lieu de naissance</dt><dd class="col-7">{{ $enseignant->lieu_naissance ?? '—' }}</dd>
                    <dt class="col-5">Adresse</dt><dd class="col-7">{{ $enseignant->adresse ?? '—' }}</dd>
                    <dt class="col-5">Date d'embauche</dt><dd class="col-7">{{ $enseignant->date_embauche?->format('d/m/Y') ?? '—' }}</dd>
                </dl>
                @if ($enseignant->modules_enseignables)
                    <hr>
                    <div class="small">
                        <span class="text-muted d-block mb-1">Modules qu'il/elle peut enseigner</span>
                        @foreach ($enseignant->modulesEnseignablesListe() as $module)
                            <span class="badge text-bg-light border me-1 mb-1">{{ $module }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-transparent"><i class="bi bi-key"></i> Compte de connexion</div>
            <div class="card-body">
                @if ($enseignant->utilisateur)
                    <dl class="row mb-3 small">
                        <dt class="col-5">Accès</dt>
                        <dd class="col-7">Espace personnel uniquement</dd>
                        <dt class="col-5">Statut</dt>
                        <dd class="col-7">
                            @if ($enseignant->utilisateur->estBloque())
                                <span class="badge text-bg-danger">Bloqué</span>
                            @else
                                <span class="badge text-bg-success">Actif</span>
                            @endif
                        </dd>
                        <dt class="col-5">Dernière connexion</dt>
                        <dd class="col-7">{{ $enseignant->utilisateur->derniere_connexion_at?->format('d/m/Y H:i') ?? 'Jamais' }}</dd>
                    </dl>
                    @if ($peutModifier)
                        <form method="POST" action="{{ route('gestion.enseignants.renvoyer-invitation', $enseignant->id) }}"
                              onsubmit="return confirm('Envoyer un nouveau lien de définition de mot de passe ?');">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-envelope-paper"></i> Renvoyer le lien de définition de mot de passe
                            </button>
                        </form>
                    @endif
                @else
                    <p class="text-danger small mb-0">Aucun compte de connexion n'est rattaché à cette fiche.</p>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Validation du dossier — MIROIR de gestion/personnel/show.blade.php (voir
     EnseignantController::valider()/invalider()). --}}
<div class="card shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
        @if ($enseignant->estValide())
            <div class="text-success small">
                <i class="bi bi-patch-check-fill"></i>
                Dossier validé le {{ $enseignant->valide_le->format('d/m/Y à H:i') }}
                @if ($enseignant->validateur)
                    par {{ $enseignant->validateur->name }}
                @endif
            </div>
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.enseignants.invalider', $enseignant->id) }}"
                      onsubmit="return confirm('Annuler la validation de ce dossier ?');">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Annuler la validation</button>
                </form>
            @endif
        @elseif ($enseignant->estComplet())
            <div class="text-muted small"><i class="bi bi-check-circle"></i> Dossier complet — en attente de validation.</div>
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.enseignants.valider', $enseignant->id) }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-patch-check"></i> Valider le dossier</button>
                </form>
            @endif
        @else
            <div class="text-muted small"><i class="bi bi-exclamation-diamond"></i> Dossier incomplet — des pièces manquent encore.</div>
        @endif
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header bg-transparent"><i class="bi bi-folder2-open"></i> Pièces du dossier</div>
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
                        <td>
                            @include('gestion.enseignants._fichier', ['fichier' => $fichier, 'enseignant' => $enseignant, 'peutModifier' => $peutModifier, 'peutSupprimer' => $peutSupprimer])
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="2" class="text-muted small py-3">Aucun type de pièce configuré — voir Référentiels &gt; Types de pièces (enseignant).</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($peutModifier)
        <div class="card-footer bg-transparent">
            <div class="form-text mb-0">
                Taille maximale par fichier : {{ $tailleMaxMo }} Mo. L'enseignant peut aussi déposer lui-même ces pièces depuis son espace personnel.
            </div>
        </div>
    @endif
</div>
@endsection
