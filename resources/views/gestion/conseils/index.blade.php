@extends('layouts.gestion')

@section('title', $definition['pluriel'])

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">{{ $definition['pluriel'] }}</h1>
        <p class="text-muted small mb-0">
            Un enregistrement par conseil{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.conseils.index', ['typeConseil' => $typeConseil]) }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && \App\Support\ResourceAccess::can($definition['cle'], 'delete_definitif'))
                <form method="POST" action="{{ route('gestion.conseils.corbeille.vider', ['typeConseil' => $typeConseil]) }}" class="d-inline"
                      onsubmit="return confirm('Tous les {{ $definition['pluriel'] }} actuellement dans la corbeille seront supprimés définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if (\App\Support\ResourceAccess::can($definition['cle'], 'delete') || \App\Support\ResourceAccess::can($definition['cle'], 'delete_definitif'))
                <a href="{{ route('gestion.conseils.index', ['typeConseil' => $typeConseil, 'corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            <a href="{{ route('gestion.conseils.export', array_merge(['typeConseil' => $typeConseil], request()->query())) }}" class="btn btn-outline-secondary">
                <i class="bi bi-file-earmark-excel"></i> Exporter
            </a>
            @if (\App\Support\ResourceAccess::can($definition['cle'], 'create'))
                <a href="{{ route('gestion.conseils.create', ['typeConseil' => $typeConseil]) }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouveau {{ $definition['singulier'] }}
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

{{-- Onglets par année académique — même principe que resources/views/gestion/reunions/index.blade.php
     (voir son docblock pour le détail des couleurs par rotation). --}}
@unless ($corbeille)
    <ul class="nav nav-tabs-niveaux nav-tabs-scroll mb-3">
        <li class="nav-item">
            <a class="nav-link niveau-tab-tous {{ $anneeActifId === null ? 'active' : '' }}"
               href="{{ route('gestion.conseils.index', array_merge(request()->except('page'), ['typeConseil' => $typeConseil, 'annee_academique_id' => null])) }}">
                Toutes
            </a>
        </li>
        @foreach ($anneesAcademiques as $annee)
            <li class="nav-item">
                <a class="nav-link palette-tab-{{ $annee->paletteIndex() }} {{ $anneeActifId === $annee->id ? 'active' : '' }}"
                   href="{{ route('gestion.conseils.index', array_merge(request()->except('page'), ['typeConseil' => $typeConseil, 'annee_academique_id' => $annee->id])) }}">
                    {{ $annee->libelle }}
                </a>
            </li>
        @endforeach
    </ul>
@endunless

<div class="card shadow-sm p-3 mb-3">
    <form method="GET" action="{{ route('gestion.conseils.index', ['typeConseil' => $typeConseil]) }}" class="row g-2 align-items-end" id="formFiltresConseils">
        @if ($corbeille)
            <input type="hidden" name="corbeille" value="1">
        @endif
        @if ($anneeActifId !== null)
            <input type="hidden" name="annee_academique_id" value="{{ $anneeActifId }}">
        @endif
        <div class="col-md-10">
            <label class="form-label small">Recherche (description)</label>
            <input type="text" name="recherche" id="rechercheFiltreConseils" class="form-control" value="{{ request('recherche') }}">
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
            @if (request()->hasAny(['recherche']))
                <a href="{{ route('gestion.conseils.index', array_filter(['typeConseil' => $typeConseil, 'corbeille' => $corbeille ? 1 : null, 'annee_academique_id' => $anneeActifId])) }}"
                   class="btn btn-outline-secondary" title="Réinitialiser les filtres">
                    <i class="bi bi-arrow-clockwise"></i>
                </a>
            @endif
        </div>
    </form>
</div>

<script>
    // Même comportement que les PV de réunion (demande explicite du client) :
    // la recherche filtre automatiquement avec un court délai après la
    // dernière frappe.
    var champRechercheConseils = document.getElementById('rechercheFiltreConseils');
    if (champRechercheConseils) {
        var delaiRechercheConseils;
        champRechercheConseils.addEventListener('input', function () {
            clearTimeout(delaiRechercheConseils);
            delaiRechercheConseils = setTimeout(function () {
                document.getElementById('formFiltresConseils').submit();
            }, 600);
        });
        if (champRechercheConseils.value) {
            champRechercheConseils.focus();
            var fin = champRechercheConseils.value.length;
            champRechercheConseils.setSelectionRange(fin, fin);
        }
    }
</script>

@php
    $peutMettreCorbeille = \App\Support\ResourceAccess::can($definition['cle'], 'delete');
    $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can($definition['cle'], 'delete_definitif');
    $peutSupprimerConseils = $peutMettreCorbeille || $peutSupprimerDefinitivement;
@endphp

@if ($peutSupprimerConseils)
    <form id="formSelectionConseils" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesConseils" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionConseils">0</strong> {{ $definition['singulier'] }}(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionConseils" formaction="{{ route('gestion.conseils.corbeille-groupee', ['typeConseil' => $typeConseil]) }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les éléments sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionConseils" formaction="{{ route('gestion.conseils.corbeille.restaurer-groupe', ['typeConseil' => $typeConseil]) }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionConseils" formaction="{{ route('gestion.conseils.corbeille.force-destroy-groupe', ['typeConseil' => $typeConseil]) }}"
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
                    @if ($peutSupprimerConseils)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousConseils" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="date_conseil" libelle="Date" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.conseils.index" :parametres="['typeConseil' => $typeConseil]" />
                    <x-th-triable cle="annee_academique" libelle="Année académique" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.conseils.index" :parametres="['typeConseil' => $typeConseil]" />
                    <x-th-triable cle="description" libelle="Description" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.conseils.index" :parametres="['typeConseil' => $typeConseil]" />
                    <x-th-triable cle="fichiers_deposes" libelle="Fichiers déposés" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.conseils.index" :parametres="['typeConseil' => $typeConseil]" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($conseils as $item)
                    <tr>
                        @if ($peutSupprimerConseils)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-conseil"
                                       name="conseils[]" value="{{ $item->id }}" form="formSelectionConseils">
                            </td>
                        @endif
                        <td>{{ $item->date_conseil?->format('d/m/Y') }}</td>
                        <td><span class="badge bg-palette-{{ $item->anneeAcademique->paletteIndex() }}">{{ $item->anneeAcademique->libelle }}</span></td>
                        <td>{{ \Illuminate\Support\Str::limit($item->description, 60) }}</td>
                        <td class="text-muted small">
                            {{ $item->fichiers->whereNotNull('document_id')->count() }} / {{ $item->fichiers->count() }}
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    <a href="{{ route('gestion.conseils.show', ['typeConseil' => $typeConseil, 'conseil' => $item->id]) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can($definition['cle'], 'edit'))
                                        <a href="{{ route('gestion.conseils.edit', ['typeConseil' => $typeConseil, 'conseil' => $item->id]) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.conseils.destroy', ['typeConseil' => $typeConseil, 'conseil' => $item->id]) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre {{ $definition['singulier'] }} à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.conseils.restore', ['typeConseil' => $typeConseil, 'conseil' => $item->id]) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.conseils.force-destroy', ['typeConseil' => $typeConseil, 'conseil' => $item->id]) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimerConseils ? 6 : 5 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-bank2 fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun '.$definition['singulier'].' pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($conseils->hasPages())
        <div class="card-footer bg-transparent">
            {{ $conseils->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@if ($peutSupprimerConseils)
    @section('scripts')
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-conseil');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousConseils');
                const barre = document.getElementById('barreActionsGroupeesConseils');
                const compteur = document.getElementById('compteurSelectionConseils');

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
