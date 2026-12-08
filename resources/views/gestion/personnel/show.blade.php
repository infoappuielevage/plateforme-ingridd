@extends('layouts.gestion')

@section('title', 'Personnel')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex align-items-center gap-3">
        @if ($personnel->photo)
            <img src="{{ Illuminate\Support\Facades\Storage::disk('public')->url($personnel->photo) }}" alt="" class="rounded-circle" style="width:56px;height:56px;object-fit:cover;">
        @else
            <div class="rounded-circle bg-secondary-subtle d-flex align-items-center justify-content-center" style="width:56px;height:56px;">
                <i class="bi bi-person-fill fs-4 text-muted"></i>
            </div>
        @endif
        <div>
            <h1 class="h3 mb-0">{{ $personnel->nomComplet() }}</h1>
            <p class="text-muted small mb-0">{{ $personnel->fonction ?? 'Fonction non précisée' }}</p>
        </div>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('personnel', 'edit'))
            <a href="{{ route('gestion.personnel.edit', $personnel->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        <a href="{{ route('gestion.personnel.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('personnel', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('personnel', 'delete');
@endphp

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-transparent"><i class="bi bi-person-lines-fill"></i> Informations personnelles</div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-5">Email</dt><dd class="col-7">{{ $personnel->email }}</dd>
                    <dt class="col-5">Téléphone</dt><dd class="col-7">{{ $personnel->telephone ?? '—' }}</dd>
                    <dt class="col-5">Date de naissance</dt><dd class="col-7">{{ $personnel->date_naissance?->format('d/m/Y') ?? '—' }}</dd>
                    <dt class="col-5">Lieu de naissance</dt><dd class="col-7">{{ $personnel->lieu_naissance ?? '—' }}</dd>
                    <dt class="col-5">Adresse</dt><dd class="col-7">{{ $personnel->adresse ?? '—' }}</dd>
                    <dt class="col-5">Date d'embauche</dt><dd class="col-7">{{ $personnel->date_embauche?->format('d/m/Y') ?? '—' }}</dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-transparent"><i class="bi bi-key"></i> Compte de connexion</div>
            <div class="card-body">
                @if ($personnel->utilisateur)
                    <dl class="row mb-3 small">
                        <dt class="col-5">Rôle</dt>
                        <dd class="col-7">{{ \App\Models\User::libellesRoles()[$personnel->utilisateur->role] ?? $personnel->utilisateur->role }}</dd>
                        <dt class="col-5">Statut</dt>
                        <dd class="col-7">
                            @if ($personnel->utilisateur->estBloque())
                                <span class="badge text-bg-danger">Bloqué</span>
                            @else
                                <span class="badge text-bg-success">Actif</span>
                            @endif
                        </dd>
                        <dt class="col-5">Dernière connexion</dt>
                        <dd class="col-7">{{ $personnel->utilisateur->derniere_connexion_at?->format('d/m/Y H:i') ?? 'Jamais' }}</dd>
                    </dl>
                    @if ($peutModifier)
                        <form method="POST" action="{{ route('gestion.personnel.renvoyer-invitation', $personnel->id) }}"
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

{{-- Validation du dossier (demande explicite du client, "permettre à
     l'administrateur de valider le dossier d'un agent... si le dossier est
     complet") — voir PersonnelController::valider()/invalider(). --}}
<div class="card shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
        @if ($personnel->estValide())
            <div class="text-success small">
                <i class="bi bi-patch-check-fill"></i>
                Dossier validé le {{ $personnel->valide_le->format('d/m/Y à H:i') }}
                @if ($personnel->validateur)
                    par {{ $personnel->validateur->name }}
                @endif
            </div>
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.personnel.invalider', $personnel->id) }}"
                      onsubmit="return confirm('Annuler la validation de ce dossier ?');">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Annuler la validation</button>
                </form>
            @endif
        @elseif ($personnel->estComplet())
            <div class="text-muted small"><i class="bi bi-check-circle"></i> Dossier complet — en attente de validation.</div>
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.personnel.valider', $personnel->id) }}">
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
                        <td style="width: 30%;">
                            {{ $fichier->libelle() }}
                            @if ($fichier->estPieceLibre())
                                <span class="badge text-bg-light border fw-normal" title="Document ajouté librement (hors pièces prévues)">Ajouté</span>
                            @endif
                        </td>
                        <td>
                            @include('gestion.personnel._fichier', ['fichier' => $fichier, 'personnel' => $personnel, 'peutModifier' => $peutModifier, 'peutSupprimer' => $peutSupprimer])
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="2" class="text-muted small py-3">Aucun type de pièce configuré — voir Référentiels &gt; Types de pièces (personnel).</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($peutModifier)
        <div class="card-footer bg-transparent">
            {{-- Pièce libre (07/12/2026, demande du client) : tout document sans case prévue. --}}
            <form method="POST" action="{{ route('gestion.personnel.pieces.store', $personnel->id) }}" enctype="multipart/form-data" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-5">
                    <label class="form-label small" for="libellePiecePersonnel">Ajouter un document — libellé</label>
                    <input type="text" name="libelle" id="libellePiecePersonnel" class="form-control form-control-sm" maxlength="150" required
                           value="{{ old('libelle') }}" placeholder="Ex. Contrat de travail, attestation de stage...">
                </div>
                <div class="col-md-5">
                    <label class="form-label small" for="fichierPiecePersonnel">Fichier</label>
                    <input type="file" name="fichier" id="fichierPiecePersonnel" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-primary w-100">
                        <i class="bi bi-upload"></i> Ajouter
                    </button>
                </div>
            </form>
            <div class="form-text mb-0">Pour un document qui n'a pas de case prévue ci-dessus. Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</div>
        </div>
    @endif
</div>
@endsection
