{{--
    "Mes documents" — même traitement visuel que resources/views/portail/
    tableau-de-bord.blade.php (demande explicite du client, poursuite de
    "le tableau d bord enseignant manque de vie", étendue à cet écran-ci,
    "celui-ci également") : le tableau brut (une ligne <tr> par pièce, avec
    juste un <input type="file"> nu) devient une grille de cartes colorées
    (header-success/header-accent selon que la pièce est déposée ou non),
    avec résumé en pastille + barre de progression en haut — même motif que
    la carte "État de mon dossier" du tableau de bord. AUCUNE action/route
    changée : mêmes formulaires de dépôt/remplacement/retrait qu'avant,
    uniquement la présentation.

    id="fichier-{{ $fichier->id }}" conservé sur la carte (auparavant sur la
    <tr>) : c'est la cible des liens "pièces manquantes" du tableau de bord,
    voir son docblock — ne pas renommer/retirer.
--}}
@extends('layouts.portail')

@section('title', 'Mes documents')

@section('content')
@php
    $piecesDeposees = $fichiers->filter(fn ($f) => $f->estRemplie())->count();
    $piecesTotal = $fichiers->count();
    $piecesRestantes = $piecesTotal - $piecesDeposees;
@endphp

{{-- Bandeau de titre teinté — demande explicite du client ("la couleur de
     la partie titre... en bleu"), MÊME classe ".page-header-hero" déjà
     utilisée en haut de chaque écran de resources/views/gestion/*, voir
     public/css/style.css. --}}
<div class="page-header-hero d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0">Mes documents</h1>
        <p class="text-muted small mb-0">Déposez, remplacez ou retirez les pièces de votre dossier.</p>
    </div>
    @if ($piecesTotal > 0)
        <span class="badge {{ $piecesRestantes === 0 ? 'text-bg-success' : 'text-bg-warning' }} fs-6">
            <i class="bi {{ $piecesRestantes === 0 ? 'bi-check2-all' : 'bi-exclamation-diamond-fill' }}"></i>
            {{ $piecesDeposees }} / {{ $piecesTotal }} déposée(s)
        </span>
    @endif
</div>

@if ($errors->any())
    <div class="alert alert-danger mt-3">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

@if ($piecesTotal > 0)
    <div class="progress my-3" style="height: 10px;" role="progressbar" aria-valuenow="{{ $piecesDeposees }}" aria-valuemin="0" aria-valuemax="{{ $piecesTotal }}">
        <div class="progress-bar {{ $piecesRestantes === 0 ? 'bg-success' : '' }}" style="width: {{ round($piecesDeposees / $piecesTotal * 100) }}%;"></div>
    </div>
@endif

<div class="row row-cols-1 row-cols-lg-2 g-3 mt-1 stagger">
    @forelse ($fichiers as $fichier)
        <div class="col">
            <div id="fichier-{{ $fichier->id }}" class="card shadow-sm h-100">
                <div class="card-header {{ $fichier->estRemplie() ? 'header-success' : 'header-accent' }} d-flex align-items-center gap-2">
                    <i class="bi {{ $fichier->estRemplie() ? 'bi-check-circle-fill' : 'bi-exclamation-diamond-fill' }}"></i>
                    {{ $fichier->libelle() }}
                </div>
                <div class="card-body">
                    @if ($fichier->estRemplie())
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <span class="rounded-circle bg-success-subtle text-success d-flex align-items-center justify-content-center flex-shrink-0" style="width:36px;height:36px;">
                                <i class="bi bi-file-earmark-text"></i>
                            </span>
                            <div class="flex-grow-1">
                                <div class="small fw-semibold text-break">{{ $fichier->document->nom_original }}</div>
                                <div class="text-muted small">{{ $fichier->document->tailleFormatee() }}</div>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="{{ route('portail.documents.telecharger', $fichier->id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
                                <i class="bi bi-download"></i> Télécharger
                            </a>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichier{{ $fichier->id }}">
                                <i class="bi bi-arrow-repeat"></i> Remplacer
                            </button>
                            <form method="POST" action="{{ route('portail.documents.destroy', $fichier->id) }}"
                                  onsubmit="return confirm('Retirer ce fichier ? Vous pourrez le redéposer ensuite.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Retirer">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </form>
                        </div>
                        <div class="collapse mt-2" id="remplacerFichier{{ $fichier->id }}">
                            <form method="POST" action="{{ route('portail.documents.store', $fichier->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                                @csrf
                                <input type="file" name="fichier" class="form-control form-control-sm" required>
                                <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
                            </form>
                        </div>
                    @else
                        <p class="text-muted small mb-2">Aucun fichier déposé pour cette pièce.</p>
                        <form method="POST" action="{{ route('portail.documents.store', $fichier->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
                            @csrf
                            <input type="file" name="fichier" class="form-control form-control-sm" required>
                            <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                                <i class="bi bi-upload"></i> Déposer
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="empty-state text-center py-5">
                <i class="bi bi-folder2"></i>
                <p class="text-muted mb-0">Aucune pièce attendue pour l'instant.</p>
            </div>
        </div>
    @endforelse
</div>

<div class="form-text mt-2">Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</div>
@endsection
