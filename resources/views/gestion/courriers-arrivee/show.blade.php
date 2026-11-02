@extends('layouts.gestion')

@section('title', 'Courrier arrivée — '.$courrier->numero_correspondance)

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Courrier arrivée — {{ $courrier->numero_correspondance }}</h1>
        <p class="text-muted small mb-0">Année {{ $courrier->annee }}</p>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('courriers_arrivee', 'edit'))
            <a href="{{ route('gestion.courriers-arrivee.edit', $courrier->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        <a href="{{ route('gestion.courriers-arrivee.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('courriers_arrivee', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('courriers_arrivee', 'delete');
@endphp

{{-- Fichier joint — demande explicite du client, qui est revenu sur le
     choix initial "sans document" : il n'avait aucun moyen de joindre le
     courrier reçu lui-même (scan/photo) à sa fiche de registre. EXACT
     MIROIR de resources/views/gestion/classement-mesri/show.blade.php. --}}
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
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichierCourrierArrivee">
                            Remplacer
                        </button>
                    @endif
                    @if ($peutSupprimer)
                        <form method="POST" action="{{ route('gestion.courriers-arrivee.fichier.destroy', $courrier->id) }}"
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
                <div class="collapse mt-2" id="remplacerFichierCourrierArrivee">
                    <form method="POST" action="{{ route('gestion.courriers-arrivee.fichier.store', $courrier->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                        @csrf
                        <input type="file" name="fichier" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
                    </form>
                </div>
            @endif
        @else
            @if ($peutModifier)
                <form method="POST" action="{{ route('gestion.courriers-arrivee.fichier.store', $courrier->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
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
    <div class="card-header header-info d-flex align-items-center gap-2"><i class="bi bi-envelope-paper-fill"></i> Détails</div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-4">Année</dt>
            <dd class="col-sm-8">{{ $courrier->annee }}</dd>

            <dt class="col-sm-4">Date d'arrivée</dt>
            <dd class="col-sm-8">{{ $courrier->date_arrivee->format('d/m/Y') }}</dd>

            <dt class="col-sm-4">Date de la correspondance</dt>
            <dd class="col-sm-8">{{ $courrier->date_correspondance->format('d/m/Y') }}</dd>

            <dt class="col-sm-4">N° de la correspondance</dt>
            <dd class="col-sm-8">{{ $courrier->numero_correspondance }}</dd>

            <dt class="col-sm-4">Expéditeur</dt>
            <dd class="col-sm-8">{{ $courrier->expediteur }}</dd>

            <dt class="col-sm-4">Service de destination</dt>
            <dd class="col-sm-8">{{ $courrier->service_destination }}</dd>

            <dt class="col-sm-4">Objet</dt>
            <dd class="col-sm-8">{{ $courrier->objet }}</dd>
        </dl>
    </div>
    @if ($courrier->creePar)
        <div class="card-footer bg-transparent text-muted small">
            Enregistré par {{ $courrier->creePar->name }} le {{ $courrier->created_at->format('d/m/Y à H:i') }}
        </div>
    @endif
</div>
@endsection
