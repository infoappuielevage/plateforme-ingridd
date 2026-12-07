@extends('layouts.gestion')

@section('title', 'Relevés bancaires')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Relevés bancaires</h1>
        <p class="text-muted small mb-0">
            Par année civile — plusieurs relevés possibles dans une même année{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.releves-bancaires.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && \App\Support\ResourceAccess::can('releves_bancaires', 'delete_definitif'))
                <form method="POST" action="{{ route('gestion.releves-bancaires.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Tous les relevés bancaires actuellement dans la corbeille seront supprimées définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if (\App\Support\ResourceAccess::can('releves_bancaires', 'delete') || \App\Support\ResourceAccess::can('releves_bancaires', 'delete_definitif'))
                <a href="{{ route('gestion.releves-bancaires.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('releves_bancaires', 'create'))
                <a href="{{ route('gestion.releves-bancaires.create', array_filter(['annee' => $anneeFiltre])) }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouveau relevé
                </a>
            @endif
        @endif
    </div>
</div>

@unless ($corbeille)
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" id="formFiltresReleves" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1">Année</label>
                    <select name="annee" class="form-select form-select-sm filtre-auto-releves">
                        <option value="">Toutes</option>
                        @foreach ($annees as $a)
                            <option value="{{ $a }}" @selected((int) $anneeFiltre === $a)>{{ $a }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Mois</label>
                    <select name="mois" class="form-select form-select-sm filtre-auto-releves">
                        <option value="">Tous</option>
                        @foreach (\App\Models\ReleveBancaire::MOIS as $numero => $libelle)
                            <option value="{{ $numero }}" @selected((int) $moisFiltre === $numero)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1">Recherche (observation, nom du fichier)</label>
                    <input type="text" name="recherche" id="rechercheFiltreReleves" class="form-control form-control-sm" value="{{ $recherche }}">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
                    @if ($anneeFiltre || $moisFiltre || $recherche !== '')
                        <a href="{{ route('gestion.releves-bancaires.index') }}" class="btn btn-sm btn-outline-secondary" title="Réinitialiser les filtres">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endunless

@php
    $peutMettreCorbeille = \App\Support\ResourceAccess::can('releves_bancaires', 'delete');
    $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('releves_bancaires', 'delete_definitif');
    $peutSupprimer = $peutMettreCorbeille || $peutSupprimerDefinitivement;
@endphp

@if ($peutSupprimer)
    <form id="formSelectionReleves" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesReleves" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionReleves">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionReleves" formaction="{{ route('gestion.releves-bancaires.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les relevés sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionReleves" formaction="{{ route('gestion.releves-bancaires.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionReleves" formaction="{{ route('gestion.releves-bancaires.corbeille.force-destroy-groupe') }}"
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
                            <input type="checkbox" class="form-check-input" id="selectionnerTousReleves" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="periode" libelle="Période" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.releves-bancaires.index" />
                    <x-th-triable cle="fichier" libelle="Fichier" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.releves-bancaires.index" />
                    <x-th-triable cle="observation" libelle="Observation" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.releves-bancaires.index" />
                    <th>Verrouillage</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($releves as $item)
                    <tr>
                        @if ($peutSupprimer)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-releve"
                                       name="releves[]" value="{{ $item->id }}" form="formSelectionReleves">
                            </td>
                        @endif
                        <td class="fw-semibold">{{ $item->periodeLibelle() }}</td>
                        <td>
                            @if ($item->estRempli())
                                <a href="{{ route('documents.voir', $item->document_id) }}" target="_blank" rel="noopener" class="badge text-bg-secondary text-decoration-none" title="{{ $item->document?->nom_original }}"><i class="bi bi-file-earmark-check"></i> Voir</a>
                            @else
                                <span class="text-muted small">Aucun fichier</span>
                            @endif
                        </td>
                        <td class="text-muted small">{{ \Illuminate\Support\Str::limit($item->observation, 60) ?: '—' }}</td>
                        <td>
                            @if (! $corbeille)
                                @include('gestion.partials._verrou_document', ['document' => $item->document])
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    <a href="{{ route('gestion.releves-bancaires.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('releves_bancaires', 'edit'))
                                        <a href="{{ route('gestion.releves-bancaires.edit', $item->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.releves-bancaires.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce relevé à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.releves-bancaires.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.releves-bancaires.force-destroy', $item->id) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimer ? 6 : 5 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-bank fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun relevé bancaire pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($releves->hasPages())
        <div class="card-footer bg-transparent">
            {{ $releves->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    @unless ($corbeille)
        <script>
            (function () {
                const formulaire = document.getElementById('formFiltresReleves');
                if (! formulaire) return;

                formulaire.querySelectorAll('.filtre-auto-releves').forEach(function (champ) {
                    champ.addEventListener('change', function () { formulaire.submit(); });
                });

                const champRecherche = document.getElementById('rechercheFiltreReleves');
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
                const casesLigne = document.querySelectorAll('.case-selection-releve');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousReleves');
                const barre = document.getElementById('barreActionsGroupeesReleves');
                const compteur = document.getElementById('compteurSelectionReleves');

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
