@extends('layouts.gestion')

@section('title', 'Types de documents')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Types de documents</h1>
        <p class="text-muted small mb-0">
            Référentiel{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    @php
        // Deux droits désormais distincts (demande explicite du client) :
        // voir le commentaire équivalent dans champs-supplementaires/index.blade.php.
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('types_documents', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('types_documents', 'delete_definitif');
        // Sélection groupée (demande explicite du client, "permettre de
        // faire des sélections pour des actions sur les tableaux
        // différents") — même principe que gestion/referentiels/index.blade.php.
        $peutSupprimerTypeDocument = $peutMettreCorbeille || $peutSupprimerDefinitivement;
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.types-documents.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.types-documents.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Tous les types de document actuellement dans la corbeille seront supprimés définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            <a href="{{ route('gestion.types-documents.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                <i class="bi bi-trash3"></i> Corbeille
            </a>
            <a href="{{ route('gestion.types-documents.export', request()->query()) }}" class="btn btn-outline-secondary">
                <i class="bi bi-file-earmark-excel"></i> Exporter
            </a>
            @if (\App\Support\ResourceAccess::can('types_documents', 'create'))
                <a href="{{ route('gestion.types-documents.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Ajouter
                </a>
            @endif
        @endif
    </div>
</div>

<div class="card shadow-sm p-3 mb-3">
    <form method="GET" action="{{ route('gestion.types-documents.index') }}" class="row g-2 align-items-end">
        @if ($corbeille)
            <input type="hidden" name="corbeille" value="1">
        @endif
        <div class="col-md-8">
            <label class="form-label small">Recherche</label>
            <input type="text" name="recherche" class="form-control" placeholder="Code, libellé..." value="{{ request('recherche') }}">
        </div>
        <div class="col-md-2 d-grid">
            <button type="submit" class="btn btn-primary" title="Filtrer"><i class="bi bi-search"></i></button>
        </div>
    </form>
</div>

@if ($peutSupprimerTypeDocument)
    <form id="formSelectionTypeDocument" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesTypeDocument" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionTypeDocument">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionTypeDocument" formaction="{{ route('gestion.types-documents.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les éléments sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionTypeDocument" formaction="{{ route('gestion.types-documents.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionTypeDocument" formaction="{{ route('gestion.types-documents.corbeille.force-destroy-groupe') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Supprimer définitivement les éléments sélectionnés ? Cette action est irréversible.');">
                        <i class="bi bi-x-circle"></i> Supprimer définitivement
                    </button>
                @endif
            @endif
        </div>
    </div>
@endif

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    @if ($peutSupprimerTypeDocument)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousTypeDocument" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="code" libelle="Code" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-documents.index" />
                    <x-th-triable cle="libelle" libelle="Libellé" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-documents.index" />
                    <x-th-triable cle="ordre" libelle="Ordre" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-documents.index" />
                    <x-th-triable cle="actif" libelle="Actif" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-documents.index" />
                    <x-th-triable cle="epingle_secretariat" libelle="Secrétariat" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-documents.index" />
                    <x-th-triable cle="champs_diplome_actifs" libelle="Champs diplôme" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-documents.index" />
                    <x-th-triable cle="champs_soutenance_actifs" libelle="Champs soutenance" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-documents.index" />
                    <x-th-triable cle="champ_semestre_actif" libelle="Semestre" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-documents.index" />
                    <x-th-triable cle="documents_count" libelle="Documents" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-documents.index" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($types as $type)
                    <tr>
                        @if ($peutSupprimerTypeDocument)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-type-document"
                                       name="ids[]" value="{{ $type->id }}" form="formSelectionTypeDocument">
                            </td>
                        @endif
                        <td><code>{{ $type->code }}</code></td>
                        <td>{{ $type->libelle }}</td>
                        <td class="text-muted small">{{ $type->ordre }}</td>
                        <td>
                            @if ($type->actif)
                                <span class="badge text-bg-success">Actif</span>
                            @else
                                <span class="badge text-bg-secondary">Inactif</span>
                            @endif
                        </td>
                        <td>{!! $type->epingle_secretariat ? '<i class="bi bi-check-lg text-success"></i>' : '<i class="bi bi-dash text-muted"></i>' !!}</td>
                        <td>{!! $type->champs_diplome_actifs ? '<i class="bi bi-check-lg text-success"></i>' : '<i class="bi bi-dash text-muted"></i>' !!}</td>
                        <td>{!! $type->champs_soutenance_actifs ? '<i class="bi bi-check-lg text-success"></i>' : '<i class="bi bi-dash text-muted"></i>' !!}</td>
                        <td>{!! $type->champ_semestre_actif ? '<i class="bi bi-check-lg text-success"></i>' : '<i class="bi bi-dash text-muted"></i>' !!}</td>
                        <td class="text-muted small">{{ $type->documents_count }}</td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    @if (\App\Support\ResourceAccess::can('types_documents', 'edit'))
                                        <a href="{{ route('gestion.types-documents.edit', $type->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.types-documents.destroy', $type->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce type de document à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.types-documents.restore', $type->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.types-documents.force-destroy', $type->id) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimerTypeDocument ? 11 : 10 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-inbox fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun type de document.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($types->hasPages())
        <div class="card-footer bg-transparent">
            {{ $types->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@if ($peutSupprimerTypeDocument)
    @section('scripts')
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-type-document');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousTypeDocument');
                const barre = document.getElementById('barreActionsGroupeesTypeDocument');
                const compteur = document.getElementById('compteurSelectionTypeDocument');

                function casesCochees() {
                    return Array.from(casesLigne).filter(function (c) { return c.checked; });
                }

                function actualiserBarre() {
                    const nombre = casesCochees().length;
                    barre.classList.toggle('d-none', nombre === 0);
                    barre.classList.toggle('d-flex', nombre > 0);
                    compteur.textContent = nombre;
                    if (caseTout) {
                        caseTout.checked = nombre > 0 && nombre === casesLigne.length;
                        caseTout.indeterminate = nombre > 0 && nombre < casesLigne.length;
                    }
                }

                casesLigne.forEach(function (c) {
                    c.addEventListener('change', actualiserBarre);
                });

                if (caseTout) {
                    caseTout.addEventListener('change', function () {
                        casesLigne.forEach(function (c) { c.checked = caseTout.checked; });
                        actualiserBarre();
                    });
                }

                actualiserBarre();
            })();
        </script>
    @endsection
@endif
