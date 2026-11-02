@extends('layouts.gestion')

@section('title', "Note d'information — ".$note->numero_ordre)

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Note d'information — {{ $note->numero_ordre }}</h1>
        <p class="text-muted small mb-0">Année {{ $note->annee }}</p>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('notes_information', 'edit'))
            <a href="{{ route('gestion.notes-information.edit', $note->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        <a href="{{ route('gestion.notes-information.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('notes_information', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('notes_information', 'delete');
@endphp

{{-- Fichier joint — EXACT MIROIR de
     resources/views/gestion/courriers-arrivee/show.blade.php (voir son
     commentaire). --}}
<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2"><i class="bi bi-file-earmark-text"></i> Fichier</div>
    <div class="card-body">
        @if ($note->estRempli())
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('documents.voir', $note->document_id) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
                    <i class="bi bi-file-earmark-text"></i>
                    {{ $note->document->nom_original }}
                </a>
                <span class="text-muted small">({{ $note->document->tailleFormatee() }})</span>
                <a href="{{ route('documents.telecharger', $note->document_id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
                    <i class="bi bi-download"></i>
                </a>
                @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $note->document_id])
                @include('gestion.partials._verrou_document', ['document' => $note->document])
                @unless ($note->document->estVerrouille())
                    @if ($peutModifier)
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichierNoteInformation">
                            Remplacer
                        </button>
                    @endif
                    @if ($peutSupprimer)
                        <form method="POST" action="{{ route('gestion.notes-information.fichier.destroy', $note->id) }}"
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
            @if ($peutModifier && ! $note->document->estVerrouille())
                <div class="collapse mt-2" id="remplacerFichierNoteInformation">
                    <form method="POST" action="{{ route('gestion.notes-information.fichier.store', $note->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                        @csrf
                        <input type="file" name="fichier" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
                    </form>
                </div>
            @endif
        @else
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.notes-information.fichier.store', $note->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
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
    <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-info-circle-fill"></i> Détails</div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-4">Année</dt>
            <dd class="col-sm-8">{{ $note->annee }}</dd>

            <dt class="col-sm-4">N° d'ordre</dt>
            <dd class="col-sm-8">{{ $note->numero_ordre }}</dd>

            <dt class="col-sm-4">Date</dt>
            <dd class="col-sm-8">{{ $note->date_note->format('d/m/Y') }}</dd>

            <dt class="col-sm-4">Destinataire(s) / service(s)</dt>
            <dd class="col-sm-8">{{ $note->destinataire_service }}</dd>

            <dt class="col-sm-4">Objet</dt>
            <dd class="col-sm-8">{{ $note->objet }}</dd>

            <dt class="col-sm-4">Observation</dt>
            <dd class="col-sm-8">{{ $note->observation ?: '—' }}</dd>
        </dl>
    </div>
    @if ($note->creePar)
        <div class="card-footer bg-transparent text-muted small">
            Enregistré par {{ $note->creePar->name }} le {{ $note->created_at->format('d/m/Y à H:i') }}
        </div>
    @endif
</div>
@endsection
