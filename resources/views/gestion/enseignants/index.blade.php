@extends('layouts.gestion')

@section('title', 'Enseignants')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Enseignants</h1>
        <p class="text-muted small mb-0">
            La liste des enseignants INGRIDD{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    @php
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('enseignants', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('enseignants', 'delete_definitif');
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.enseignants.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.enseignants.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Toutes les fiches enseignant actuellement dans la corbeille seront supprimées définitivement, y compris leur compte de connexion. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.enseignants.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('enseignants', 'create'))
                <a href="{{ route('gestion.enseignants.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouvelle fiche
                </a>
            @endif
        @endif
    </div>
</div>

@if (session('succes'))
    <div class="alert alert-success">{{ session('succes') }}</div>
@endif

@if ($errors->any())
    <div class="alert alert-danger">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

<div class="card shadow-sm p-3 mb-3">
    <form method="GET" action="{{ route('gestion.enseignants.index') }}" class="row g-2 align-items-end form-filtres-auto">
        @if ($corbeille)
            <input type="hidden" name="corbeille" value="1">
        @endif
        <div class="col-md-6">
            <label class="form-label small">Recherche (nom, prénoms, email, spécialité)</label>
            <input type="text" name="recherche" class="form-control" value="{{ request('recherche') }}">
        </div>
        <div class="col-12 d-flex gap-2">
            <button type="submit" class="btn btn-primary" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
            @if (request()->filled('recherche'))
                <a href="{{ route('gestion.enseignants.index', $corbeille ? ['corbeille' => 1] : []) }}"
                   class="btn btn-outline-secondary" title="Réinitialiser les filtres">
                    <i class="bi bi-arrow-clockwise"></i>
                </a>
            @endif
        </div>
    </form>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Nom et prénoms</th>
                    <th>Spécialité</th>
                    <th>Email</th>
                    <th>Compte</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($enseignants as $item)
                    <tr>
                        <td>{{ $item->nomComplet() }}</td>
                        <td>{{ $item->specialite ?? '—' }}</td>
                        <td>{{ $item->email }}</td>
                        <td class="text-muted small">
                            @if ($item->utilisateur)
                                <span class="badge text-bg-success">Actif</span>
                            @else
                                <span class="text-danger">Aucun compte</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    <a href="{{ route('gestion.enseignants.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('enseignants', 'edit'))
                                        <a href="{{ route('gestion.enseignants.edit', $item->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.enseignants.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre cette fiche enseignant à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.enseignants.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.enseignants.force-destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Supprimer définitivement cette fiche et son compte de connexion ? Cette action est irréversible.');">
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
                        <td colspan="5">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-easel2 fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucune fiche enseignant pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($enseignants->hasPages())
        <div class="card-footer bg-transparent">
            {{ $enseignants->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection
