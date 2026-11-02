@extends('layouts.gestion')

@section('title', $sortie->libelle ?: "Sortie d'étude")

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">{{ $sortie->libelle ?: "Sortie d'étude" }}</h1>
        <p class="text-muted small mb-0">
            {{ $sortie->anneeAcademique?->libelle ?? '—' }}
            @if ($sortie->date_sortie) · {{ $sortie->date_sortie->format('d/m/Y') }} @endif
            @if ($sortie->lieu_sortie) · {{ $sortie->lieu_sortie }} @endif
        </p>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('sorties_etude', 'edit'))
            <a href="{{ route('gestion.sortie-etude.edit', $sortie->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        <a href="{{ route('gestion.sortie-etude.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('sorties_etude', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('sorties_etude', 'delete');
@endphp

<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier</div>
    <div class="card-body">
        @if ($sortie->estRempli())
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('documents.voir', $sortie->document_id) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
                    <i class="bi bi-file-earmark-text"></i>
                    {{ $sortie->document->nom_original }}
                </a>
                <span class="text-muted small">({{ $sortie->document->tailleFormatee() }})</span>
                <a href="{{ route('documents.telecharger', $sortie->document_id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
                    <i class="bi bi-download"></i>
                </a>
                @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $sortie->document_id])
                @include('gestion.partials._verrou_document', ['document' => $sortie->document])
                @unless ($sortie->document->estVerrouille())
                    @if ($peutModifier)
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichierSortieEtude">
                            Remplacer
                        </button>
                    @endif
                    @if ($peutSupprimer)
                        <form method="POST" action="{{ route('gestion.sortie-etude.fichier.destroy', $sortie->id) }}"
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
            @if ($peutModifier && ! $sortie->document->estVerrouille())
                <div class="collapse mt-2" id="remplacerFichierSortieEtude">
                    <form method="POST" action="{{ route('gestion.sortie-etude.fichier.store', $sortie->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                        @csrf
                        <input type="file" name="fichier" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
                    </form>
                </div>
            @endif
        @else
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.sortie-etude.fichier.store', $sortie->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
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
        <p class="mb-0">{{ $sortie->observation ?: '—' }}</p>
    </div>
</div>
@endsection
