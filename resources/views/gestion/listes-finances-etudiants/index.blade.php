@extends('layouts.gestion')

@section('title', 'Situation financière des étudiants')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Situation financière des étudiants</h1>
        <p class="text-muted small mb-0">
            Un dossier par année académique{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    @php
        // Deux droits désormais distincts (demande explicite du client) :
        // voir le commentaire équivalent dans champs-supplementaires/index.blade.php.
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('listes_finances_etudiants', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('listes_finances_etudiants', 'delete_definitif');
        // Sélection groupée (demande explicite du client) — même principe
        // que gestion/referentiels/index.blade.php.
        $peutSupprimerListeFinanceEtudiant = $peutMettreCorbeille || $peutSupprimerDefinitivement;
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.listes-finances-etudiants.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.listes-finances-etudiants.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Toutes les listes actuellement dans la corbeille seront supprimées définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.listes-finances-etudiants.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('listes_finances_etudiants', 'create'))
                <a href="{{ route('gestion.listes-finances-etudiants.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouveau dossier
                </a>
            @endif
        @endif
    </div>
</div>

@if ($peutSupprimerListeFinanceEtudiant)
    <form id="formSelectionListeFinanceEtudiant" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesListeFinanceEtudiant" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionListeFinanceEtudiant">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionListeFinanceEtudiant" formaction="{{ route('gestion.listes-finances-etudiants.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les éléments sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionListeFinanceEtudiant" formaction="{{ route('gestion.listes-finances-etudiants.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionListeFinanceEtudiant" formaction="{{ route('gestion.listes-finances-etudiants.corbeille.force-destroy-groupe') }}"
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
                    @if ($peutSupprimerListeFinanceEtudiant)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousListeFinanceEtudiant" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="annee_academique" libelle="Année académique" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.listes-finances-etudiants.index" />
                    <x-th-triable cle="fichiers_deposes" libelle="Fichiers déposés" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.listes-finances-etudiants.index" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($listes as $item)
                    <tr>
                        @if ($peutSupprimerListeFinanceEtudiant)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-liste-finance-etudiant"
                                       name="ids[]" value="{{ $item->id }}" form="formSelectionListeFinanceEtudiant">
                            </td>
                        @endif
                        <td class="fw-semibold">{{ $item->anneeAcademique?->libelle }}</td>
                        <td class="text-muted small">{{ $item->fichiers->count() }}</td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    <a href="{{ route('gestion.listes-finances-etudiants.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.listes-finances-etudiants.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce dossier à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.listes-finances-etudiants.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.listes-finances-etudiants.force-destroy', $item->id) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimerListeFinanceEtudiant ? 4 : 3 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-people fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun dossier pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@if ($peutSupprimerListeFinanceEtudiant)
    @section('scripts')
        {{-- Sélection groupée — même principe que gestion/referentiels/index.blade.php. --}}
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-liste-finance-etudiant');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousListeFinanceEtudiant');
                const barre = document.getElementById('barreActionsGroupeesListeFinanceEtudiant');
                const compteur = document.getElementById('compteurSelectionListeFinanceEtudiant');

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
