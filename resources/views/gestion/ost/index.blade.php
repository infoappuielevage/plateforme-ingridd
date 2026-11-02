@extends('layouts.gestion')

@section('title', 'OST')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">OST</h1>
        <p class="text-muted small mb-0">
            Un enregistrement par année — composé de la visite médicale et de la visite des locaux{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.ost.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && \App\Support\ResourceAccess::can('ost', 'delete_definitif'))
                <form method="POST" action="{{ route('gestion.ost.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Toutes les fiches OST actuellement dans la corbeille seront supprimées définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if (\App\Support\ResourceAccess::can('ost', 'delete') || \App\Support\ResourceAccess::can('ost', 'delete_definitif'))
                <a href="{{ route('gestion.ost.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('ost', 'create'))
                <a href="{{ route('gestion.ost.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouvelle fiche OST
                </a>
            @endif
        @endif
    </div>
</div>

@unless ($corbeille)
    {{-- Filtres — EXACT MIROIR de classement-mesri/index.blade.php (demande
         explicite du client, "ajoute d'autre filtres... pour faciliter les
         recherches"), avec DEUX filtres "fichier" (visite médicale/visite
         des locaux — voir le docblock d'App\Http\Controllers\OstController)
         au lieu d'un seul. --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" id="formFiltresOst" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1">Année</label>
                    <select name="annee" class="form-select form-select-sm filtre-auto-ost">
                        <option value="">Toutes</option>
                        @foreach ($anneesDisponibles as $a)
                            <option value="{{ $a }}" @selected((int) $anneeFiltre === (int) $a)>{{ $a }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Visite médicale</label>
                    <select name="visite_medicale" class="form-select form-select-sm filtre-auto-ost">
                        <option value="">Toutes</option>
                        <option value="depose" @selected($visiteMedicaleFiltre === 'depose')>Déposée</option>
                        <option value="vide" @selected($visiteMedicaleFiltre === 'vide')>Vide</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Visite des locaux</label>
                    <select name="visite_locaux" class="form-select form-select-sm filtre-auto-ost">
                        <option value="">Toutes</option>
                        <option value="depose" @selected($visiteLocauxFiltre === 'depose')>Déposée</option>
                        <option value="vide" @selected($visiteLocauxFiltre === 'vide')>Vide</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Recherche (observation)</label>
                    <input type="text" name="recherche" id="rechercheFiltreOst" class="form-control form-control-sm" value="{{ $recherche }}">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
                    @if ($anneeFiltre || $visiteMedicaleFiltre !== '' || $visiteLocauxFiltre !== '' || $recherche !== '')
                        <a href="{{ route('gestion.ost.index') }}" class="btn btn-sm btn-outline-secondary" title="Réinitialiser les filtres">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endunless

@php
    $peutMettreCorbeille = \App\Support\ResourceAccess::can('ost', 'delete');
    $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('ost', 'delete_definitif');
    $peutSupprimer = $peutMettreCorbeille || $peutSupprimerDefinitivement;
@endphp

@if ($peutSupprimer)
    <form id="formSelectionOst" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesOst" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionOst">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionOst" formaction="{{ route('gestion.ost.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les fiches OST sélectionnées à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionOst" formaction="{{ route('gestion.ost.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionOst" formaction="{{ route('gestion.ost.corbeille.force-destroy-groupe') }}"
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
                            <input type="checkbox" class="form-check-input" id="selectionnerTousOst" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="annee" libelle="Année" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.ost.index" />
                    <x-th-triable cle="visite_medicale" libelle="Visite médicale" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.ost.index" />
                    <x-th-triable cle="visite_locaux" libelle="Visite des locaux" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.ost.index" />
                    <x-th-triable cle="observation" libelle="Observation" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.ost.index" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($lignes as $item)
                    <tr>
                        @if ($peutSupprimer)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-ost"
                                       name="lignes[]" value="{{ $item->id }}" form="formSelectionOst">
                            </td>
                        @endif
                        <td class="fw-semibold">{{ $item->annee }}</td>
                        <td>
                            @if ($item->estRempliVisiteMedicale())
                                <span class="badge text-bg-secondary"><i class="bi bi-file-earmark-check"></i> Déposé</span>
                            @else
                                <span class="text-muted small">Aucun fichier</span>
                            @endif
                        </td>
                        <td>
                            @if ($item->estRempliVisiteLocaux())
                                <span class="badge text-bg-secondary"><i class="bi bi-file-earmark-check"></i> Déposé</span>
                            @else
                                <span class="text-muted small">Aucun fichier</span>
                            @endif
                        </td>
                        <td class="text-muted small">{{ \Illuminate\Support\Str::limit($item->observation, 60) }}</td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    <a href="{{ route('gestion.ost.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('ost', 'edit'))
                                        <a href="{{ route('gestion.ost.edit', $item->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.ost.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre cette fiche OST à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.ost.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.ost.force-destroy', $item->id) }}" class="d-inline"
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
                                <i class="bi bi-heart-pulse-fill fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucune fiche OST pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($lignes->hasPages())
        <div class="card-footer bg-transparent">
            {{ $lignes->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    {{-- Filtres auto-filtrants — EXACT MIROIR de
         classement-mesri/index.blade.php, non gardé par $peutSupprimer. --}}
    @unless ($corbeille)
        <script>
            (function () {
                const formulaire = document.getElementById('formFiltresOst');
                if (! formulaire) return;

                formulaire.querySelectorAll('.filtre-auto-ost').forEach(function (champ) {
                    champ.addEventListener('change', function () { formulaire.submit(); });
                });

                const champRecherche = document.getElementById('rechercheFiltreOst');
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
                const casesLigne = document.querySelectorAll('.case-selection-ost');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousOst');
                const barre = document.getElementById('barreActionsGroupeesOst');
                const compteur = document.getElementById('compteurSelectionOst');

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
