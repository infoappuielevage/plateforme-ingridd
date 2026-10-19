@extends('layouts.gestion')

@section('title', 'Curricula')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Curricula</h1>
        <p class="text-muted small mb-0">
            Un programme par combinaison niveau/filière (ex. « Licence 1 — EGEO »){{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    @php
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('curricula', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('curricula', 'delete_definitif');
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.curricula.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.curricula.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Tous les programmes actuellement dans la corbeille (et leurs modules/syllabus) seront supprimés définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.curricula.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('syllabus', 'view'))
                <a href="{{ route('gestion.syllabus.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-book-half"></i> Syllabus
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('curricula', 'create'))
                <a href="{{ route('gestion.curricula.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Ajouter un programme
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

@php
    $peutModifier = \App\Support\ResourceAccess::can('curricula', 'edit');
@endphp

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <x-th-triable cle="niveau" libelle="Niveau" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.curricula.index" />
                    <x-th-triable cle="filiere" libelle="Filière" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.curricula.index" />
                    <th>Libellé</th>
                    <th>Curriculum</th>
                    <x-th-triable cle="ordre" libelle="Ordre" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.curricula.index" />
                    <x-th-triable cle="actif" libelle="Actif" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.curricula.index" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($programmes as $programme)
                    <tr>
                        <td>{{ $programme->niveau?->libelle }}</td>
                        <td>{{ $programme->filiere?->libelle }}</td>
                        <td class="text-muted small">{{ $programme->libelleAffiche() }}</td>
                        <td style="min-width: 260px;">
                            @if (! $corbeille)
                                @include('gestion.partials._case_document', [
                                    'document' => $programme->curriculum,
                                    'peutModifier' => $peutModifier,
                                    'peutSupprimer' => $peutMettreCorbeille,
                                    'routeStore' => route('gestion.curricula.curriculum.store', $programme->id),
                                    'routeDestroy' => route('gestion.curricula.curriculum.destroy', $programme->id),
                                    'idSuffix' => 'Curriculum'.$programme->id,
                                ])
                            @else
                                <span class="text-muted small">{{ $programme->curriculum ? $programme->curriculum->nom_original : 'Aucun document déposé.' }}</span>
                            @endif
                        </td>
                        <td class="text-muted small">{{ $programme->ordre }}</td>
                        <td>
                            @if ($programme->actif)
                                <span class="badge text-bg-success">Actif</span>
                            @else
                                <span class="badge text-bg-secondary">Inactif</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    @if (\App\Support\ResourceAccess::can('syllabus', 'view'))
                                        <a href="{{ route('gestion.syllabus.show', $programme->id) }}" class="btn btn-outline-secondary" title="Gérer les modules/syllabus">
                                            <i class="bi bi-book-half"></i>
                                        </a>
                                    @endif
                                    @if ($peutModifier)
                                        <a href="{{ route('gestion.curricula.edit', $programme->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.curricula.destroy', $programme->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce programme à la corbeille ? Son curriculum et tous ses modules/syllabus suivront.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.curricula.restore', $programme->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.curricula.force-destroy', $programme->id) }}" class="d-inline"
                                              onsubmit="return confirm('Supprimer définitivement ? Cette action est irréversible.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Supprimer définitivement">
                                                <i class="bi bi-x-circle"></i>
                                            </button>
                                        </form>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-signpost-split fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun programme pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($programmes->hasPages())
        <div class="card-footer bg-transparent">
            {{ $programmes->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection
