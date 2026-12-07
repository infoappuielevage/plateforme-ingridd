@extends('layouts.gestion')

@section('title', 'Types de documents divers')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Types de documents divers</h1>
        <p class="text-muted small mb-0">
            La liste des types de document divers gérés{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    @php
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('types_autres_documents', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('types_autres_documents', 'delete_definitif');
        // Sélection groupée (demande explicite du client) — même principe
        // que gestion/referentiels/index.blade.php.
        $peutSupprimerTypeAutreDocument = $peutMettreCorbeille || $peutSupprimerDefinitivement;
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.types-autres-documents.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.types-autres-documents.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Tous les types de document actuellement dans la corbeille seront supprimés définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.types-autres-documents.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('autres_documents', 'view'))
                <a href="{{ route('gestion.autres-documents.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-files"></i> Documents
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('types_autres_documents', 'create'))
                <a href="{{ route('gestion.types-autres-documents.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Ajouter
                </a>
            @endif
        @endif
    </div>
</div>

{{-- Filtre libre + statut — demande explicite du client ("filtres
     facilement") pour ce volet volontairement extensible. --}}
<div class="card shadow-sm p-3 mb-3">
    <form method="GET" action="{{ route('gestion.types-autres-documents.index') }}" class="row g-2 align-items-end" id="formFiltresTypesAutresDocuments">
        @if ($corbeille)
            <input type="hidden" name="corbeille" value="1">
        @endif
        <div class="col-md-6">
            <label class="form-label small">Recherche (libellé)</label>
            <input type="text" name="recherche" id="rechercheFiltreTypesAutresDocuments" class="form-control" value="{{ request('recherche') }}">
        </div>
        <div class="col-md-3">
            <label class="form-label small">Statut</label>
            <select name="actif" class="form-select filtre-auto">
                <option value="">Tous</option>
                <option value="1" @selected(request('actif') === '1')>Actif</option>
                <option value="0" @selected(request('actif') === '0')>Inactif</option>
            </select>
        </div>
        <div class="col-12 d-flex gap-2">
            <button type="submit" class="btn btn-primary" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
            @if (request()->hasAny(['recherche', 'actif']))
                <a href="{{ route('gestion.types-autres-documents.index', $corbeille ? ['corbeille' => 1] : []) }}"
                   class="btn btn-outline-secondary" title="Réinitialiser les filtres">
                    <i class="bi bi-arrow-clockwise"></i>
                </a>
            @endif
        </div>
    </form>
</div>

<script>
    document.querySelectorAll('#formFiltresTypesAutresDocuments .filtre-auto').forEach(function (select) {
        select.addEventListener('change', function () {
            document.getElementById('formFiltresTypesAutresDocuments').submit();
        });
    });

    var rechercheFiltreTypesAutresDocuments = document.getElementById('rechercheFiltreTypesAutresDocuments');
    if (rechercheFiltreTypesAutresDocuments) {
        var delaiFiltreTypesAutresDocuments;
        rechercheFiltreTypesAutresDocuments.addEventListener('input', function () {
            clearTimeout(delaiFiltreTypesAutresDocuments);
            delaiFiltreTypesAutresDocuments = setTimeout(function () {
                document.getElementById('formFiltresTypesAutresDocuments').submit();
            }, 600);
        });
        if (rechercheFiltreTypesAutresDocuments.value) {
            rechercheFiltreTypesAutresDocuments.focus();
            var fin = rechercheFiltreTypesAutresDocuments.value.length;
            rechercheFiltreTypesAutresDocuments.setSelectionRange(fin, fin);
        }
    }
</script>

@if ($peutSupprimerTypeAutreDocument)
    <form id="formSelectionTypeAutreDocument" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesTypeAutreDocument" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionTypeAutreDocument">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionTypeAutreDocument" formaction="{{ route('gestion.types-autres-documents.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les éléments sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionTypeAutreDocument" formaction="{{ route('gestion.types-autres-documents.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionTypeAutreDocument" formaction="{{ route('gestion.types-autres-documents.corbeille.force-destroy-groupe') }}"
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
                    @if ($peutSupprimerTypeAutreDocument)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousTypeAutreDocument" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="libelle" libelle="Libellé" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-autres-documents.index" />
                    <th>Par filière</th>
                    <x-th-triable cle="ordre" libelle="Ordre" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-autres-documents.index" />
                    <x-th-triable cle="actif" libelle="Actif" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.types-autres-documents.index" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($types as $type)
                    <tr>
                        @if ($peutSupprimerTypeAutreDocument)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-type-autre-document"
                                       name="ids[]" value="{{ $type->id }}" form="formSelectionTypeAutreDocument">
                            </td>
                        @endif
                        <td>{{ $type->libelle }}</td>
                        <td>
                            @if ($type->lie_a_filiere)
                                <span class="badge text-bg-info">Une par filière</span>
                            @else
                                <span class="badge text-bg-secondary">Sans lien</span>
                            @endif
                        </td>
                        <td class="text-muted small">{{ $type->ordre }}</td>
                        <td>
                            @if ($type->actif)
                                <span class="badge text-bg-success">Actif</span>
                            @else
                                <span class="badge text-bg-secondary">Inactif</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    @if (\App\Support\ResourceAccess::can('types_autres_documents', 'edit'))
                                        <a href="{{ route('gestion.types-autres-documents.edit', $type->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.types-autres-documents.destroy', $type->id) }}" class="d-inline"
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
                                        <form method="POST" action="{{ route('gestion.types-autres-documents.restore', $type->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.types-autres-documents.force-destroy', $type->id) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimerTypeAutreDocument ? 6 : 5 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-folder2-open fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun type de document pour l\'instant.' }}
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

@if ($peutSupprimerTypeAutreDocument)
    @section('scripts')
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-type-autre-document');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousTypeAutreDocument');
                const barre = document.getElementById('barreActionsGroupeesTypeAutreDocument');
                const compteur = document.getElementById('compteurSelectionTypeAutreDocument');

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
