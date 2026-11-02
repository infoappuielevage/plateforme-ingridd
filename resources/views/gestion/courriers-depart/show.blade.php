@extends('layouts.gestion')

@section('title', 'Courrier départ — '.$courrier->numero_ordre)

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Courrier départ — {{ $courrier->numero_ordre }}</h1>
        <p class="text-muted small mb-0">Année {{ $courrier->annee }}</p>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('courriers_depart', 'edit'))
            <a href="{{ route('gestion.courriers-depart.edit', $courrier->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        <a href="{{ route('gestion.courriers-depart.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('courriers_depart', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('courriers_depart', 'delete');
@endphp

{{-- Fichier joint — EXACT MIROIR de
     resources/views/gestion/courriers-arrivee/show.blade.php (voir son
     commentaire). --}}
<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier</div>
    <div class="card-body">
        @if ($courrier->estRempli())
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('documents.voir', $courrier->document_id) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
                    <i class="bi bi-file-earmark-text"></i>
                    {{ $courrier->document->nom_original }}
                </a>
                <span class="text-muted small">({{ $courrier->document->tailleFormatee() }})</span>
                <a href="{{ route('documents.telecharger', $courrier->document_id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
                    <i class="bi bi-download"></i>
                </a>
                @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $courrier->document_id])
                @include('gestion.partials._verrou_document', ['document' => $courrier->document])
                @unless ($courrier->document->estVerrouille())
                    @if ($peutModifier)
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichierCourrierDepart">
                            Remplacer
                        </button>
                    @endif
                    @if ($peutSupprimer)
                        <form method="POST" action="{{ route('gestion.courriers-depart.fichier.destroy', $courrier->id) }}"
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
            @if ($peutModifier && ! $courrier->document->estVerrouille())
                <div class="collapse mt-2" id="remplacerFichierCourrierDepart">
                    <form method="POST" action="{{ route('gestion.courriers-depart.fichier.store', $courrier->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                        @csrf
                        <input type="file" name="fichier" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
                    </form>
                </div>
            @endif
        @else
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.courriers-depart.fichier.store', $courrier->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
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
    <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-send-fill"></i> Détails</div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-4">Année</dt>
            <dd class="col-sm-8">{{ $courrier->annee }}</dd>

            <dt class="col-sm-4">N° d'ordre</dt>
            <dd class="col-sm-8">{{ $courrier->numero_ordre }}</dd>

            <dt class="col-sm-4">Date de départ</dt>
            <dd class="col-sm-8">{{ $courrier->date_depart->format('d/m/Y') }}</dd>

            <dt class="col-sm-4">Destinataire</dt>
            <dd class="col-sm-8">{{ $courrier->destinataire }}</dd>

            <dt class="col-sm-4">Objet</dt>
            <dd class="col-sm-8">{{ $courrier->objet }}</dd>

            <dt class="col-sm-4">Observation</dt>
            <dd class="col-sm-8">{{ $courrier->observation ?: '—' }}</dd>
        </dl>
    </div>
    @if ($courrier->creePar)
        <div class="card-footer bg-transparent text-muted small">
            Enregistré par {{ $courrier->creePar->name }} le {{ $courrier->created_at->format('d/m/Y à H:i') }}
        </div>
    @endif
</div>
@endsection
