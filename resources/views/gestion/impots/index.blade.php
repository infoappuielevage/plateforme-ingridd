@extends('layouts.gestion')

@section('title', 'Dossier impôts — '.$definition['pluriel'])

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Dossier impôts — {{ $definition['pluriel'] }}</h1>
        <p class="text-muted small mb-0">
            Par année civile — plusieurs {{ mb_strtolower($definition['pluriel']) }} possibles dans une même année{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.impots.index', ['volet' => $volet]) }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && \App\Support\ResourceAccess::can('dossier_impots', 'delete_definitif'))
                <form method="POST" action="{{ route('gestion.impots.corbeille.vider', ['volet' => $volet]) }}" class="d-inline"
                      onsubmit="return confirm('Tous les documents de ce volet actuellement dans la corbeille seront supprimées définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if (\App\Support\ResourceAccess::can('dossier_impots', 'delete') || \App\Support\ResourceAccess::can('dossier_impots', 'delete_definitif'))
                <a href="{{ route('gestion.impots.index', ['volet' => $volet, 'corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('dossier_impots', 'create'))
                <a href="{{ route('gestion.impots.create', array_filter(['volet' => $volet, 'annee' => $anneeFiltre])) }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouvelle {{ $definition['singulier'] }}
                </a>
            @endif
        @endif
    </div>
</div>


<ul class="nav nav-tabs mb-3">
    @foreach (\App\Models\ImpotDocument::VOLETS as $cleVolet => $def)
        <li class="nav-item">
            <a class="nav-link {{ $cleVolet === $volet ? 'active' : '' }}" href="{{ route('gestion.impots.index', ['volet' => $cleVolet]) }}">
                <i class="bi {{ $def['icone'] }}"></i> {{ $def['pluriel'] }}
                <span class="badge rounded-pill text-bg-light ms-1">{{ $compteurs[$cleVolet] ?? 0 }}</span>
            </a>
        </li>
    @endforeach
</ul>

@unless ($corbeille)
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" id="formFiltresImpots" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1">Année</label>
                    <select name="annee" class="form-select form-select-sm filtre-auto-impots">
                        <option value="">Toutes</option>
                        @foreach ($annees as $a)
                            <option value="{{ $a }}" @selected((int) $anneeFiltre === $a)>{{ $a }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-7">
                    <label class="form-label small mb-1">Recherche (observation, nom du fichier)</label>
                    <input type="text" name="recherche" id="rechercheFiltreImpots" class="form-control form-control-sm" value="{{ $recherche }}">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
                    @if ($anneeFiltre || $recherche !== '')
                        <a href="{{ route('gestion.impots.index', ['volet' => $volet]) }}" class="btn btn-sm btn-outline-secondary" title="Réinitialiser les filtres">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endunless

@php
    $peutMettreCorbeille = \App\Support\ResourceAccess::can('dossier_impots', 'delete');
    $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('dossier_impots', 'delete_definitif');
    $peutSupprimer = $peutMettreCorbeille || $peutSupprimerDefinitivement;
@endphp

@if ($peutSupprimer)
    <form id="formSelectionImpots" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesImpots" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionImpots">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionImpots" formaction="{{ route('gestion.impots.corbeille-groupee', ['volet' => $volet]) }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les documents sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionImpots" formaction="{{ route('gestion.impots.corbeille.restaurer-groupe', ['volet' => $volet]) }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionImpots" formaction="{{ route('gestion.impots.corbeille.force-destroy-groupe', ['volet' => $volet]) }}"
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
                            <input type="checkbox" class="form-check-input" id="selectionnerTousImpots" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="annee" libelle="Année" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.impots.index" :parametres="['volet' => $volet]" />
                    <x-th-triable cle="date_document" libelle="Date" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.impots.index" :parametres="['volet' => $volet]" />
                    <x-th-triable cle="fichier" libelle="Fichier" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.impots.index" :parametres="['volet' => $volet]" />
                    <x-th-triable cle="observation" libelle="Observation" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.impots.index" :parametres="['volet' => $volet]" />
                    <th>Verrouillage</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($documents as $item)
                    <tr>
                        @if ($peutSupprimer)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-impot"
                                       name="impots[]" value="{{ $item->id }}" form="formSelectionImpots">
                            </td>
                        @endif
                        <td class="fw-semibold">{{ $item->annee }}</td>
                        <td>{{ $item->date_document?->format('d/m/Y') ?? '—' }}</td>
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
                                    <a href="{{ route('gestion.impots.show', ['volet' => $volet, 'impot' => $item->id]) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('dossier_impots', 'edit'))
                                        <a href="{{ route('gestion.impots.edit', ['volet' => $volet, 'impot' => $item->id]) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.impots.destroy', ['volet' => $volet, 'impot' => $item->id]) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce document à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.impots.restore', ['volet' => $volet, 'impot' => $item->id]) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.impots.force-destroy', ['volet' => $volet, 'impot' => $item->id]) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimer ? 7 : 6 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi {{ $definition['icone'] }} fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucune '.$definition['singulier'].' pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($documents->hasPages())
        <div class="card-footer bg-transparent">
            {{ $documents->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    @unless ($corbeille)
        <script>
            (function () {
                const formulaire = document.getElementById('formFiltresImpots');
                if (! formulaire) return;

                formulaire.querySelectorAll('.filtre-auto-impots').forEach(function (champ) {
                    champ.addEventListener('change', function () { formulaire.submit(); });
                });

                const champRecherche = document.getElementById('rechercheFiltreImpots');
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
                const casesLigne = document.querySelectorAll('.case-selection-impot');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousImpots');
                const barre = document.getElementById('barreActionsGroupeesImpots');
                const compteur = document.getElementById('compteurSelectionImpots');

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
