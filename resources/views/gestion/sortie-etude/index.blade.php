@extends('layouts.gestion')

@section('title', "Sortie d'étude")

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Sortie d'étude</h1>
        <p class="text-muted small mb-0">
            Plusieurs sorties peuvent partager la même année académique{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.sortie-etude.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && \App\Support\ResourceAccess::can('sorties_etude', 'delete_definitif'))
                <form method="POST" action="{{ route('gestion.sortie-etude.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Toutes les sorties d\'étude actuellement dans la corbeille seront supprimées définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if (\App\Support\ResourceAccess::can('sorties_etude', 'delete') || \App\Support\ResourceAccess::can('sorties_etude', 'delete_definitif'))
                <a href="{{ route('gestion.sortie-etude.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('sorties_etude', 'create'))
                <a href="{{ route('gestion.sortie-etude.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouvelle sortie
                </a>
            @endif
        @endif
    </div>
</div>

@unless ($corbeille)
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" id="formFiltresSortiesEtude" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small mb-1">Année académique</label>
                    <select name="annee_academique_id" class="form-select form-select-sm filtre-auto-sorties-etude">
                        <option value="">Toutes</option>
                        @foreach ($anneesAcademiques as $a)
                            <option value="{{ $a->id }}" @selected((int) $anneeAcademiqueFiltre === $a->id)>{{ $a->libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Fichier</label>
                    <select name="fichier" class="form-select form-select-sm filtre-auto-sorties-etude">
                        <option value="">Tous</option>
                        <option value="depose" @selected($fichierFiltre === 'depose')>Déposé</option>
                        <option value="vide" @selected($fichierFiltre === 'vide')>Vide</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1">Recherche (libellé, lieu, observation)</label>
                    <input type="text" name="recherche" id="rechercheFiltreSortiesEtude" class="form-control form-control-sm" value="{{ $recherche }}">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
                    @if ($anneeAcademiqueFiltre || $fichierFiltre !== '' || $recherche !== '')
                        <a href="{{ route('gestion.sortie-etude.index') }}" class="btn btn-sm btn-outline-secondary" title="Réinitialiser les filtres">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endunless

@php
    $peutMettreCorbeille = \App\Support\ResourceAccess::can('sorties_etude', 'delete');
    $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('sorties_etude', 'delete_definitif');
    $peutSupprimer = $peutMettreCorbeille || $peutSupprimerDefinitivement;
@endphp

@if ($peutSupprimer)
    <form id="formSelectionSortiesEtude" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesSortiesEtude" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionSortiesEtude">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionSortiesEtude" formaction="{{ route('gestion.sortie-etude.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les sorties sélectionnées à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionSortiesEtude" formaction="{{ route('gestion.sortie-etude.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionSortiesEtude" formaction="{{ route('gestion.sortie-etude.corbeille.force-destroy-groupe') }}"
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
                    @if ($peutSupprimer)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousSortiesEtude" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="libelle" libelle="Libellé" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.sortie-etude.index" />
                    <x-th-triable cle="annee_academique" libelle="Année académique" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.sortie-etude.index" />
                    <x-th-triable cle="date_sortie" libelle="Date" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.sortie-etude.index" />
                    <x-th-triable cle="lieu_sortie" libelle="Lieu" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.sortie-etude.index" />
                    <x-th-triable cle="fichier" libelle="Fichier" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.sortie-etude.index" />
                    <th>Verrouillage</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sorties as $item)
                    <tr>
                        @if ($peutSupprimer)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-sortie-etude"
                                       name="sorties[]" value="{{ $item->id }}" form="formSelectionSortiesEtude">
                            </td>
                        @endif
                        <td class="fw-semibold">{{ $item->libelle ?: '—' }}</td>
                        <td>{{ $item->anneeAcademique?->libelle ?? '—' }}</td>
                        <td>{{ $item->date_sortie?->format('d/m/Y') ?? '—' }}</td>
                        <td class="text-muted small">{{ \Illuminate\Support\Str::limit($item->lieu_sortie, 40) ?: '—' }}</td>
                        <td>
                            @if ($item->estRempli())
                                <span class="badge text-bg-secondary"><i class="bi bi-file-earmark-check"></i> Déposé</span>
                            @else
                                <span class="text-muted small">Aucun fichier</span>
                            @endif
                        </td>
                        <td>
                            @if (! $corbeille)
                                @include('gestion.partials._verrou_document', ['document' => $item->document])
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    <a href="{{ route('gestion.sortie-etude.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('sorties_etude', 'edit'))
                                        <a href="{{ route('gestion.sortie-etude.edit', $item->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.sortie-etude.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre cette sortie à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.sortie-etude.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.sortie-etude.force-destroy', $item->id) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimer ? 8 : 7 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-signpost-2 fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucune sortie d\'étude pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($sorties->hasPages())
        <div class="card-footer bg-transparent">
            {{ $sorties->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    @unless ($corbeille)
        <script>
            (function () {
                const formulaire = document.getElementById('formFiltresSortiesEtude');
                if (! formulaire) return;

                formulaire.querySelectorAll('.filtre-auto-sorties-etude').forEach(function (champ) {
                    champ.addEventListener('change', function () { formulaire.submit(); });
                });

                const champRecherche = document.getElementById('rechercheFiltreSortiesEtude');
                if (champRecherche) {
                    let delai;
                    champRecherche.addEventListener('input', function () {
                        clearTimeout(delai);
                        delai = setTimeout(function () { formulaire.submit(); }, 600);
                    });
                }
            })();
        </script>
    @endunless

    @if ($peutSupprimer)
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-sortie-etude');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousSortiesEtude');
                const barre = document.getElementById('barreActionsGroupeesSortiesEtude');
                const compteur = document.getElementById('compteurSelectionSortiesEtude');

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
    @endif
@endsection
