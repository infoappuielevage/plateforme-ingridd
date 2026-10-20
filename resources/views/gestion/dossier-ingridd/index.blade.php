@extends('layouts.gestion')

@section('title', 'Dossier INGRIDD')

@section('content')
@php
    $peutModifier = \App\Support\ResourceAccess::can('dossier_ingridd', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('dossier_ingridd', 'delete');
    $peutMettreCorbeille = $peutSupprimer;
    $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('dossier_ingridd', 'delete_definitif');
@endphp

<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Dossier INGRIDD</h1>
        <p class="text-muted small mb-0">
            Les pièces administratives de l'institution{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.dossier-ingridd.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.dossier-ingridd.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Toutes les pièces actuellement dans la corbeille seront supprimées définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.dossier-ingridd.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('dossier_ingridd', 'create'))
                <a href="{{ route('gestion.dossier-ingridd.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Ajouter une pièce
                </a>
            @endif
        @endif
    </div>
</div>

@if ($errors->any())
    <div class="alert alert-danger">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

@if (session('succes'))
    <div class="alert alert-success">{{ session('succes') }}</div>
@endif

{{-- Grille de cartes (une par pièce) — demande explicite du client ("pour le
     dossier de INGRIDD, j'aimerais que les éléments soient disposés comme ce
     qui est fait" sur l'écran "Mes documents", voir resources/views/portail/documents.blade.php) :
     même principe (icône d'avertissement tant qu'aucun fichier n'est
     déposé, "header-success" + coche une fois déposé), avec "header-primary"
     (bleu) plutôt que "header-accent" (orange) de l'écran "Mes documents" —
     retour explicite du client ("changer la couleur orange en bleu, n'est
     ce pas mieux ?"). Complété par @include('gestion.partials._case_document', ...)
     pour conserver le remplacement/retrait/téléchargement/historique déjà
     disponibles ailleurs dans "Document INGRIDD", ainsi que les actions
     d'administration propres à ce référentiel (Ordre/Actif, Modifier,
     Corbeille) en pied de carte. --}}
@unless ($corbeille)
    <p class="text-muted small mb-3">Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</p>
@endunless

<div class="row row-cols-1 row-cols-lg-2 g-3">
    @forelse ($pieces as $piece)
        <div class="col">
            <div class="card shadow-sm h-100">
                @unless ($corbeille)
                    <div class="card-header {{ $piece->document ? 'header-success' : 'header-primary' }} d-flex align-items-center justify-content-between gap-2">
                        <span class="d-flex align-items-center gap-2">
                            <i class="bi {{ $piece->document ? 'bi-check-circle-fill' : 'bi-exclamation-diamond-fill' }}"></i>
                            {{ $piece->libelle }}
                        </span>
                        @unless ($piece->actif)
                            <span class="badge text-bg-secondary">Inactif</span>
                        @endunless
                    </div>
                    <div class="card-body">
                        @include('gestion.partials._case_document', [
                            'document' => $piece->document,
                            'peutModifier' => $peutModifier,
                            'peutSupprimer' => $peutSupprimer,
                            'routeStore' => route('gestion.dossier-ingridd.fichier.store', $piece->id),
                            'routeDestroy' => route('gestion.dossier-ingridd.fichier.destroy', $piece->id),
                            'idSuffix' => 'DossierIngridd'.$piece->id,
                        ])
                    </div>
                    <div class="card-footer bg-transparent d-flex justify-content-between align-items-center">
                        <span class="text-muted small">Ordre : {{ $piece->ordre }}</span>
                        <div class="btn-group btn-group-sm">
                            @if ($peutModifier)
                                <a href="{{ route('gestion.dossier-ingridd.edit', $piece->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                    <i class="bi bi-pencil"></i>
                                </a>
                            @endif
                            @if ($peutMettreCorbeille)
                                <form method="POST" action="{{ route('gestion.dossier-ingridd.destroy', $piece->id) }}" class="d-inline"
                                      onsubmit="return confirm('Mettre cette pièce à la corbeille ?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="card-header header-primary d-flex align-items-center gap-2">
                        <i class="bi bi-archive"></i> {{ $piece->libelle }}
                    </div>
                    <div class="card-body">
                        <span class="text-muted small">{{ $piece->document ? $piece->document->nom_original : 'Aucun document.' }}</span>
                    </div>
                    <div class="card-footer bg-transparent d-flex justify-content-end">
                        <div class="btn-group btn-group-sm">
                            @if ($peutMettreCorbeille)
                                <form method="POST" action="{{ route('gestion.dossier-ingridd.restore', $piece->id) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                    </button>
                                </form>
                            @endif
                            @if ($peutSupprimerDefinitivement)
                                <form method="POST" action="{{ route('gestion.dossier-ingridd.force-destroy', $piece->id) }}" class="d-inline"
                                      onsubmit="return confirm('Supprimer définitivement ? Cette action est irréversible.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger" title="Supprimer définitivement">
                                        <i class="bi bi-x-circle"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endunless
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="empty-state text-center py-5">
                <i class="bi bi-archive fs-1 text-muted"></i>
                <p class="text-muted mb-0">
                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucune pièce pour l\'instant.' }}
                </p>
            </div>
        </div>
    @endforelse
</div>

@if ($pieces->hasPages())
    <div class="mt-3">
        {{ $pieces->links('pagination::bootstrap-5') }}
    </div>
@endif
@endsection
