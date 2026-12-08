@extends('layouts.gestion')

@section('title', $attestation->nom_titulaire ?: 'Attestation')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">{{ $attestation->nom_titulaire ?: 'Attestation' }}</h1>
        @if ($attestation->etudiant_id && \App\Support\ResourceAccess::can('etudiants', 'view'))
            <p class="small mb-0"><a href="{{ route('gestion.etudiants.show', $attestation->etudiant_id) }}"><i class="bi bi-person-badge"></i> Voir le dossier de l'étudiant</a></p>
        @endif
        <p class="text-muted small mb-0">
            {{ $attestation->sousTypeDocument?->libelle ?? 'Sous-type non renseigné' }}
            @if ($attestation->sousTypeEstSucces())
                <span class="badge text-bg-light text-muted border ms-1" title="Lecture seule — géré depuis le PV de soutenance">Succès</span>
            @endif
            @if ($attestation->numero) · N° {{ $attestation->numero }} @endif
            @if ($attestation->date_delivrance) · {{ $attestation->date_delivrance->format('d/m/Y') }} @endif
        </p>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('attestations', 'edit'))
            <a href="{{ route('gestion.attestations.edit', $attestation->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        <a href="{{ route('gestion.attestations.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('attestations', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('attestations', 'delete');
@endphp

<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2"><i class="bi bi-person-vcard"></i> Informations</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <div class="text-muted small">Filière</div>
                <div>{{ $attestation->filiere?->libelle ?? '—' }}</div>
            </div>
            <div class="col-md-6">
                <div class="text-muted small">Niveau</div>
                <div>{{ $attestation->niveau?->libelle ?? '—' }}</div>
            </div>
            <div class="col-md-6">
                <div class="text-muted small">Année académique</div>
                <div>{{ $attestation->anneeAcademique?->libelle ?? '—' }}</div>
            </div>
            <div class="col-md-6">
                <div class="text-muted small">Mention</div>
                <div>{{ $attestation->mention ?: '—' }}</div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-box-arrow-right"></i> Retrait</div>
    <div class="card-body d-flex flex-wrap align-items-center gap-2">
        @if ($attestation->statut_retrait)
            <span class="badge {{ $attestation->estRetire() ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $attestation->statutRetraitLibelle() }}</span>
        @else
            <span class="text-muted small">Statut non renseigné</span>
        @endif
        @if ($attestation->estRetire())
            <span class="text-muted small">
                @if ($attestation->date_retrait) le {{ $attestation->date_retrait->format('d/m/Y') }} @endif
                @if ($attestation->retraitEnregistrePar) · enregistré par {{ $attestation->retraitEnregistrePar->name }} @endif
            </span>
        @endif
        @if ($peutModifier)
            <form method="POST" action="{{ route('gestion.attestations.basculer-retrait', $attestation->id) }}" class="ms-auto">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-secondary">
                    {{ $attestation->estRetire() ? 'Annuler le retrait' : 'Marquer comme retiré' }}
                </button>
            </form>
        @endif
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier</div>
    <div class="card-body">
        @if ($attestation->estRempli())
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('documents.voir', $attestation->document_id) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
                    <i class="bi bi-file-earmark-text"></i>
                    {{ $attestation->document->nom_original }}
                </a>
                <span class="text-muted small">({{ $attestation->document->tailleFormatee() }})</span>
                <a href="{{ route('documents.telecharger', $attestation->document_id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
                    <i class="bi bi-download"></i>
                </a>
                @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $attestation->document_id])
                @include('gestion.partials._verrou_document', ['document' => $attestation->document])
                @unless ($attestation->document->estVerrouille())
                    @if ($peutModifier)
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichierAttestation">
                            Remplacer
                        </button>
                    @endif
                    @if ($peutSupprimer)
                        <form method="POST" action="{{ route('gestion.attestations.fichier.destroy', $attestation->id) }}"
                              onsubmit="return confirm('Retirer le fichier ?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Retirer">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </form>
                    @endif
                @endunless
            </div>
            @if ($peutModifier && ! $attestation->document->estVerrouille())
                <div class="collapse mt-2" id="remplacerFichierAttestation">
                    <form method="POST" action="{{ route('gestion.attestations.fichier.store', $attestation->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                        @csrf
                        <input type="file" name="fichier" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
                    </form>
                </div>
            @endif
        @else
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.attestations.fichier.store', $attestation->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                    @csrf
                    <input type="file" name="fichier" class="form-control form-control-sm" required>
                    <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                        <i class="bi bi-upload"></i> Déposer
                    </button>
                </form>
                <div class="form-text">Taille maximale : {{ $tailleMaxMo }} Mo.</div>
            @else
                <span class="text-muted small">Aucun fichier déposé.</span>
            @endif
        @endif
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-card-text"></i> Observation</div>
    <div class="card-body">
        <p class="mb-0">{{ $attestation->observation ?: '—' }}</p>
    </div>
</div>
@endsection
