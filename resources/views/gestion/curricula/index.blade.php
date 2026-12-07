@extends('layouts.gestion')

@section('title', 'Curricula')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Curricula</h1>
        <p class="text-muted small mb-0">
            Un programme par combinaison niveau/filière (ex. « Licence 1 — EGEO »){{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    @php
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('curricula', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('curricula', 'delete_definitif');
        // Sélection groupée (demande explicite du client) — même principe
        // que gestion/referentiels/index.blade.php.
        $peutSupprimerProgramme = $peutMettreCorbeille || $peutSupprimerDefinitivement;
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.curricula.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.curricula.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Tous les programmes actuellement dans la corbeille (et leurs modules/syllabus) seront supprimés définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.curricula.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('syllabus', 'view'))
                <a href="{{ route('gestion.syllabus.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-book-half"></i> Syllabus
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('curricula', 'create'))
                <a href="{{ route('gestion.curricula.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Ajouter un programme
                </a>
            @endif
        @endif
    </div>
</div>

@unless ($corbeille)
    {{-- Filtres — demande explicite du client ("ajoute d'autre filtres...
         pour faciliter les recherches") : par niveau, par filière, par état
         (actif/inactif), par état du curriculum et une recherche libre sur
         le libellé — même principe que
         resources/views/gestion/classement-mesri/index.blade.php. --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" id="formFiltresCurricula" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1">Niveau</label>
                    <select name="niveau_id" class="form-select form-select-sm filtre-auto-curricula">
                        <option value="">Tous</option>
                        @foreach ($niveaux as $niveau)
                            <option value="{{ $niveau->id }}" @selected((int) $niveauFiltre === $niveau->id)>{{ $niveau->libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Filière</label>
                    <select name="filiere_id" class="form-select form-select-sm filtre-auto-curricula">
                        <option value="">Toutes</option>
                        @foreach ($filieres as $filiere)
                            <option value="{{ $filiere->id }}" @selected((int) $filiereFiltre === $filiere->id)>{{ $filiere->libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">État</label>
                    <select name="actif" class="form-select form-select-sm filtre-auto-curricula">
                        <option value="">Tous</option>
                        <option value="1" @selected($actifFiltre === '1')>Actif</option>
                        <option value="0" @selected($actifFiltre === '0')>Inactif</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Curriculum</label>
                    <select name="curriculum" class="form-select form-select-sm filtre-auto-curricula">
                        <option value="">Tous</option>
                        <option value="depose" @selected($curriculumFiltre === 'depose')>Déposé</option>
                        <option value="vide" @selected($curriculumFiltre === 'vide')>Vide</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Recherche (libellé)</label>
                    <input type="text" name="recherche" id="rechercheFiltreCurricula" class="form-control form-control-sm" value="{{ $recherche }}">
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
                    @if ($niveauFiltre || $filiereFiltre || $actifFiltre !== '' || $curriculumFiltre !== '' || $recherche !== '')
                        <a href="{{ route('gestion.curricula.index') }}" class="btn btn-sm btn-outline-secondary" title="Réinitialiser les filtres">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endunless

@php
    $peutModifier = \App\Support\ResourceAccess::can('curricula', 'edit');
@endphp

@if ($peutSupprimerProgramme)
    <form id="formSelectionProgramme" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesProgramme" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionProgramme">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionProgramme" formaction="{{ route('gestion.curricula.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les programmes sélectionnés à la corbeille ? Leur curriculum et tous leurs modules/syllabus suivront.');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionProgramme" formaction="{{ route('gestion.curricula.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionProgramme" formaction="{{ route('gestion.curricula.corbeille.force-destroy-groupe') }}"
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
                    @if ($peutSupprimerProgramme)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousProgramme" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="niveau" libelle="Niveau" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.curricula.index" />
                    <x-th-triable cle="filiere" libelle="Filière" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.curricula.index" />
                    <th>Libellé</th>
                    <th>Curriculum</th>
                    <x-th-triable cle="ordre" libelle="Ordre" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.curricula.index" />
                    <x-th-triable cle="actif" libelle="Actif" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.curricula.index" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($programmes as $programme)
                    <tr>
                        @if ($peutSupprimerProgramme)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-programme"
                                       name="ids[]" value="{{ $programme->id }}" form="formSelectionProgramme">
                            </td>
                        @endif
                        <td>{{ $programme->niveau?->libelle }}</td>
                        <td>{{ $programme->filiere?->libelle }}</td>
                        <td class="text-muted small">{{ $programme->libelleAffiche() }}</td>
                        <td style="min-width: 260px;">
                            @if (! $corbeille)
                                @include('gestion.partials._case_document', [
                                    'document' => $programme->curriculum,
                                    'peutModifier' => $peutModifier,
                                    'peutSupprimer' => $peutMettreCorbeille,
                                    'routeStore' => route('gestion.curricula.curriculum.store', $programme->id),
                                    'routeDestroy' => route('gestion.curricula.curriculum.destroy', $programme->id),
                                    'idSuffix' => 'Curriculum'.$programme->id,
                                ])
                            @else
                                <span class="text-muted small">{{ $programme->curriculum ? $programme->curriculum->nom_original : 'Aucun document déposé.' }}</span>
                            @endif
                        </td>
                        <td class="text-muted small">{{ $programme->ordre }}</td>
                        <td>
                            @if ($programme->actif)
                                <span class="badge text-bg-success">Actif</span>
                            @else
                                <span class="badge text-bg-secondary">Inactif</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    @if (\App\Support\ResourceAccess::can('syllabus', 'view'))
                                        <a href="{{ route('gestion.syllabus.show', $programme->id) }}" class="btn btn-outline-secondary" title="Gérer les modules/syllabus">
                                            <i class="bi bi-book-half"></i>
                                        </a>
                                    @endif
                                    @if ($peutModifier)
                                        <a href="{{ route('gestion.curricula.edit', $programme->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.curricula.destroy', $programme->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce programme à la corbeille ? Son curriculum et tous ses modules/syllabus suivront.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.curricula.restore', $programme->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.curricula.force-destroy', $programme->id) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimerProgramme ? 8 : 7 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-signpost-split fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun programme pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($programmes->hasPages())
        <div class="card-footer bg-transparent">
            {{ $programmes->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    @unless ($corbeille)
        {{-- Filtres auto-filtrants — EXACT MIROIR de
             resources/views/gestion/classement-mesri/index.blade.php. --}}
        <script>
            (function () {
                const formulaire = document.getElementById('formFiltresCurricula');
                if (! formulaire) return;

                formulaire.querySelectorAll('.filtre-auto-curricula').forEach(function (champ) {
                    champ.addEventListener('change', function () { formulaire.submit(); });
                });

                const champRecherche = document.getElementById('rechercheFiltreCurricula');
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

    @if ($peutSupprimerProgramme)
        {{-- Sélection groupée — même principe que gestion/referentiels/index.blade.php.
             Doit rester disponible aussi dans la vue "corbeille" ci-dessus,
             contrairement aux filtres (d'où la section commune non limitée
             par @unless ($corbeille) comme avant. --}}
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-programme');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousProgramme');
                const barre = document.getElementById('barreActionsGroupeesProgramme');
                const compteur = document.getElementById('compteurSelectionProgramme');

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
