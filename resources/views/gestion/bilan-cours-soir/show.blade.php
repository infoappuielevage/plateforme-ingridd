@extends('layouts.gestion')

@section('title', $bilan->libelle ?: 'Bilan des cours du soir')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">{{ $bilan->libelle ?: 'Bilan des cours du soir' }}</h1>
        <p class="text-muted small mb-0">
            {{ $bilan->anneeAcademique?->libelle ?? '—' }}
            @if ($bilan->date_bilan) · {{ $bilan->date_bilan->format('d/m/Y') }} @endif
        </p>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('bilans_cours_soir', 'edit'))
            <a href="{{ route('gestion.bilan-cours-soir.edit', $bilan->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        <a href="{{ route('gestion.bilan-cours-soir.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('bilans_cours_soir', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('bilans_cours_soir', 'delete');
@endphp

<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier</div>
    <div class="card-body">
        @if ($bilan->estRempli())
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('documents.voir', $bilan->document_id) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
                    <i class="bi bi-file-earmark-text"></i>
                    {{ $bilan->document->nom_original }}
                </a>
                <span class="text-muted small">({{ $bilan->document->tailleFormatee() }})</span>
                <a href="{{ route('documents.telecharger', $bilan->document_id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
                    <i class="bi bi-download"></i>
                </a>
                @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $bilan->document_id])
                @include('gestion.partials._verrou_document', ['document' => $bilan->document])
                @unless ($bilan->document->estVerrouille())
                    @if ($peutModifier)
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichierBilanCoursSoir">
                            Remplacer
                        </button>
                    @endif
                    @if ($peutSupprimer)
                        <form method="POST" action="{{ route('gestion.bilan-cours-soir.fichier.destroy', $bilan->id) }}"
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
            @if ($peutModifier && ! $bilan->document->estVerrouille())
                <div class="collapse mt-2" id="remplacerFichierBilanCoursSoir">
                    <form method="POST" action="{{ route('gestion.bilan-cours-soir.fichier.store', $bilan->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                        @csrf
                        <input type="file" name="fichier" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
                    </form>
                </div>
            @endif
        @else
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.bilan-cours-soir.fichier.store', $bilan->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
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
        <p class="mb-0">{{ $bilan->observation ?: '—' }}</p>
    </div>
</div>
@endsection
