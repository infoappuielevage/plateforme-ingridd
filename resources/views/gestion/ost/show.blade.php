@extends('layouts.gestion')

@section('title', 'OST '.$ligne->annee)

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">OST {{ $ligne->annee }}</h1>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('ost', 'edit'))
            <a href="{{ route('gestion.ost.edit', $ligne->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        <a href="{{ route('gestion.ost.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('ost', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('ost', 'delete');
@endphp

{{-- Volet 1/2 — demande explicite du client ("composé de la Visite médicale
     et la visite des locaux") : deux cases de dépôt indépendantes, chacune un
     vrai App\Models\Document — voir OstController::creerDocumentDepose(). --}}
<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Visite médicale</div>
    <div class="card-body">
        @if ($ligne->estRempliVisiteMedicale())
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('documents.voir', $ligne->document_id_visite_medicale) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
                    <i class="bi bi-file-earmark-text"></i>
                    {{ $ligne->documentVisiteMedicale->nom_original }}
                </a>
                <span class="text-muted small">({{ $ligne->documentVisiteMedicale->tailleFormatee() }})</span>
                <a href="{{ route('documents.telecharger', $ligne->document_id_visite_medicale) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
                    <i class="bi bi-download"></i>
                </a>
                @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $ligne->document_id_visite_medicale])
                @include('gestion.partials._verrou_document', ['document' => $ligne->documentVisiteMedicale])
                @unless ($ligne->documentVisiteMedicale->estVerrouille())
                    @if ($peutModifier)
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichierOstVisiteMedicale">
                            Remplacer
                        </button>
                    @endif
                    @if ($peutSupprimer)
                        <form method="POST" action="{{ route('gestion.ost.fichier-visite-medicale.destroy', $ligne->id) }}"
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
            @if ($peutModifier && ! $ligne->documentVisiteMedicale->estVerrouille())
                <div class="collapse mt-2" id="remplacerFichierOstVisiteMedicale">
                    <form method="POST" action="{{ route('gestion.ost.fichier-visite-medicale.store', $ligne->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                        @csrf
                        <input type="file" name="fichier" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
                    </form>
                </div>
            @endif
        @else
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.ost.fichier-visite-medicale.store', $ligne->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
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
    <div class="card-header header-primary d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Visite des locaux</div>
    <div class="card-body">
        @if ($ligne->estRempliVisiteLocaux())
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('documents.voir', $ligne->document_id_visite_locaux) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
                    <i class="bi bi-file-earmark-text"></i>
                    {{ $ligne->documentVisiteLocaux->nom_original }}
                </a>
                <span class="text-muted small">({{ $ligne->documentVisiteLocaux->tailleFormatee() }})</span>
                <a href="{{ route('documents.telecharger', $ligne->document_id_visite_locaux) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
                    <i class="bi bi-download"></i>
                </a>
                @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $ligne->document_id_visite_locaux])
                @include('gestion.partials._verrou_document', ['document' => $ligne->documentVisiteLocaux])
                @unless ($ligne->documentVisiteLocaux->estVerrouille())
                    @if ($peutModifier)
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichierOstVisiteLocaux">
                            Remplacer
                        </button>
                    @endif
                    @if ($peutSupprimer)
                        <form method="POST" action="{{ route('gestion.ost.fichier-visite-locaux.destroy', $ligne->id) }}"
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
            @if ($peutModifier && ! $ligne->documentVisiteLocaux->estVerrouille())
                <div class="collapse mt-2" id="remplacerFichierOstVisiteLocaux">
                    <form method="POST" action="{{ route('gestion.ost.fichier-visite-locaux.store', $ligne->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                        @csrf
                        <input type="file" name="fichier" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
                    </form>
                </div>
            @endif
        @else
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.ost.fichier-visite-locaux.store', $ligne->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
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
        <p class="mb-0">{{ $ligne->observation ?: '—' }}</p>
    </div>
</div>
@endsection
