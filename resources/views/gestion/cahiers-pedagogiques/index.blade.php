@extends('layouts.gestion')

@section('title', 'Cahier pédagogique')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Cahier pédagogique</h1>
        <p class="text-muted small mb-0">
            Un cahier par combinaison année académique/niveau/filière{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    @php
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('cahiers_pedagogiques', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('cahiers_pedagogiques', 'delete_definitif');
        // Sélection groupée (demande explicite du client) — même principe
        // que gestion/referentiels/index.blade.php.
        $peutSupprimerCahierPedagogique = $peutMettreCorbeille || $peutSupprimerDefinitivement;
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.cahiers-pedagogiques.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.cahiers-pedagogiques.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Tous les cahiers pédagogiques actuellement dans la corbeille seront supprimés définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.cahiers-pedagogiques.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('cahiers_pedagogiques', 'create'))
                <a href="{{ route('gestion.cahiers-pedagogiques.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Ajouter un cahier
                </a>
            @endif
        @endif
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('cahiers_pedagogiques', 'edit');
@endphp

@if ($peutSupprimerCahierPedagogique)
    <form id="formSelectionCahierPedagogique" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesCahierPedagogique" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionCahierPedagogique">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionCahierPedagogique" formaction="{{ route('gestion.cahiers-pedagogiques.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les éléments sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionCahierPedagogique" formaction="{{ route('gestion.cahiers-pedagogiques.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionCahierPedagogique" formaction="{{ route('gestion.cahiers-pedagogiques.corbeille.force-destroy-groupe') }}"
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
                    @if ($peutSupprimerCahierPedagogique)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousCahierPedagogique" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="annee_academique" libelle="Année académique" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.cahiers-pedagogiques.index" />
                    <x-th-triable cle="niveau" libelle="Niveau" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.cahiers-pedagogiques.index" />
                    <x-th-triable cle="filiere" libelle="Filière" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.cahiers-pedagogiques.index" />
                    <th>Cahier</th>
                    <x-th-triable cle="ordre" libelle="Ordre" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.cahiers-pedagogiques.index" />
                    <x-th-triable cle="actif" libelle="Actif" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.cahiers-pedagogiques.index" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($cahiers as $cahier)
                    <tr>
                        @if ($peutSupprimerCahierPedagogique)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-cahier-pedagogique"
                                       name="ids[]" value="{{ $cahier->id }}" form="formSelectionCahierPedagogique">
                            </td>
                        @endif
                        <td>{{ $cahier->anneeAcademique?->libelle }}</td>
                        <td>{{ $cahier->niveau?->libelle }}</td>
                        <td>{{ $cahier->filiere?->libelle }}</td>
                        <td style="min-width: 260px;">
                            @if (! $corbeille)
                                @include('gestion.partials._case_document', [
                                    'document' => $cahier->document,
                                    'peutModifier' => $peutModifier,
                                    'peutSupprimer' => $peutMettreCorbeille,
                                    'routeStore' => route('gestion.cahiers-pedagogiques.fichier.store', $cahier->id),
                                    'routeDestroy' => route('gestion.cahiers-pedagogiques.fichier.destroy', $cahier->id),
                                    'idSuffix' => 'CahierPedagogique'.$cahier->id,
                                ])
                            @else
                                <span class="text-muted small">{{ $cahier->document ? $cahier->document->nom_original : 'Aucun document déposé.' }}</span>
                            @endif
                        </td>
                        <td class="text-muted small">{{ $cahier->ordre }}</td>
                        <td>
                            @if ($cahier->actif)
                                <span class="badge text-bg-success">Actif</span>
                            @else
                                <span class="badge text-bg-secondary">Inactif</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    @if ($peutModifier)
                                        <a href="{{ route('gestion.cahiers-pedagogiques.edit', $cahier->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.cahiers-pedagogiques.destroy', $cahier->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce cahier pédagogique à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.cahiers-pedagogiques.restore', $cahier->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.cahiers-pedagogiques.force-destroy', $cahier->id) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimerCahierPedagogique ? 8 : 7 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-journal-bookmark fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun cahier pédagogique pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($cahiers->hasPages())
        <div class="card-footer bg-transparent">
            {{ $cahiers->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@if ($peutSupprimerCahierPedagogique)
    @section('scripts')
        {{-- Sélection groupée — même principe que gestion/referentiels/index.blade.php. --}}
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-cahier-pedagogique');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousCahierPedagogique');
                const barre = document.getElementById('barreActionsGroupeesCahierPedagogique');
                const compteur = document.getElementById('compteurSelectionCahierPedagogique');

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
