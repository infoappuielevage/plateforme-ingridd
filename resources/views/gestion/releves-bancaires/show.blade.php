@extends('layouts.gestion')

@section('title', 'Relevé bancaire — '.$releve->periodeLibelle())

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Relevé bancaire — {{ $releve->periodeLibelle() }}</h1>
        <p class="text-muted small mb-0">
            Ajouté le {{ $releve->created_at?->format('d/m/Y') }}@if ($releve->creePar) par {{ $releve->creePar->name }}@endif
        </p>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('releves_bancaires', 'edit'))
            <a href="{{ route('gestion.releves-bancaires.edit', $releve->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        <a href="{{ route('gestion.releves-bancaires.index', ['annee' => $releve->annee]) }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('releves_bancaires', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('releves_bancaires', 'delete');
@endphp

<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier</div>
    <div class="card-body">
        @if ($releve->estRempli())
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('documents.voir', $releve->document_id) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
                    <i class="bi bi-file-earmark-text"></i>
                    {{ $releve->document->nom_original }}
                </a>
                <span class="text-muted small">({{ $releve->document->tailleFormatee() }})</span>
                <a href="{{ route('documents.telecharger', $releve->document_id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
                    <i class="bi bi-download"></i>
                </a>
                @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $releve->document_id])
                @include('gestion.partials._verrou_document', ['document' => $releve->document])
                @unless ($releve->document->estVerrouille())
                    @if ($peutModifier)
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichierReleve">
                            Remplacer
                        </button>
                    @endif
                    @if ($peutSupprimer)
                        <form method="POST" action="{{ route('gestion.releves-bancaires.fichier.destroy', $releve->id) }}"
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
            @if ($peutModifier && ! $releve->document->estVerrouille())
                <div class="collapse mt-2" id="remplacerFichierReleve">
                    <form method="POST" action="{{ route('gestion.releves-bancaires.fichier.store', $releve->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                        @csrf
                        <input type="file" name="fichier" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
                    </form>
                </div>
            @endif
        @else
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.releves-bancaires.fichier.store', $releve->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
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
        <p class="mb-0">{{ $releve->observation ?: '—' }}</p>
    </div>
</div>
@endsection
