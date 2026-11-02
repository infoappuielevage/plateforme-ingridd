@extends('layouts.gestion')

@section('title', 'Candidats BTS '.($candidat->anneeAcademique?->libelle ?? ''))

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Candidats BTS {{ $candidat->anneeAcademique?->libelle ?? '' }}</h1>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('candidats_bts', 'edit'))
            <a href="{{ route('gestion.candidats-bts.edit', $candidat->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        <a href="{{ route('gestion.candidats-bts.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('candidats_bts', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('candidats_bts', 'delete');
@endphp

<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier</div>
    <div class="card-body">
        @if ($candidat->estRempli())
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('documents.voir', $candidat->document_id) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
                    <i class="bi bi-file-earmark-text"></i>
                    {{ $candidat->document->nom_original }}
                </a>
                <span class="text-muted small">({{ $candidat->document->tailleFormatee() }})</span>
                <a href="{{ route('documents.telecharger', $candidat->document_id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
                    <i class="bi bi-download"></i>
                </a>
                @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $candidat->document_id])
                @include('gestion.partials._verrou_document', ['document' => $candidat->document])
                @unless ($candidat->document->estVerrouille())
                    @if ($peutModifier)
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichierCandidatBts">
                            Remplacer
                        </button>
                    @endif
                    @if ($peutSupprimer)
                        <form method="POST" action="{{ route('gestion.candidats-bts.fichier.destroy', $candidat->id) }}"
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
            @if ($peutModifier && ! $candidat->document->estVerrouille())
                <div class="collapse mt-2" id="remplacerFichierCandidatBts">
                    <form method="POST" action="{{ route('gestion.candidats-bts.fichier.store', $candidat->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                        @csrf
                        <input type="file" name="fichier" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
                    </form>
                </div>
            @endif
        @else
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.candidats-bts.fichier.store', $candidat->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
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
        <p class="mb-0">{{ $candidat->observation ?: '—' }}</p>
    </div>
</div>
@endsection
