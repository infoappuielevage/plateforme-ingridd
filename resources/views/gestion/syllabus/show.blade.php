@extends('layouts.gestion')

@section('title', 'Syllabus — '.$programme->libelleAffiche())

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Syllabus — {{ $programme->libelleAffiche() }}</h1>
        <p class="text-muted small mb-0">La liste des modules de ce programme, chacun son syllabus{{ $corbeille ? ' — corbeille' : '' }}.</p>
    </div>
    @php
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('syllabus', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('syllabus', 'delete_definitif');
        $peutModifier = \App\Support\ResourceAccess::can('syllabus', 'edit');
        // Sélection groupée (demande explicite du client, traitée comme les
        // autres tableaux) — même principe que gestion/referentiels/index.blade.php,
        // bornée à CE programme (voir SyllabusController::mettreCorbeilleGroupee()).
        $peutSupprimerModuleSyllabus = $peutMettreCorbeille || $peutSupprimerDefinitivement;
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.syllabus.show', $programme->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.syllabus.corbeille.vider', $programme->id) }}" class="d-inline"
                      onsubmit="return confirm('Tous les modules actuellement dans la corbeille de ce programme seront supprimés définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.syllabus.show', ['programme' => $programme->id, 'corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            <a href="{{ route('gestion.syllabus.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Tous les programmes
            </a>
        @endif
    </div>
</div>

@if ($peutSupprimerModuleSyllabus)
    <form id="formSelectionModuleSyllabus" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesModuleSyllabus" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionModuleSyllabus">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionModuleSyllabus" formaction="{{ route('gestion.syllabus.modules.corbeille-groupee', $programme->id) }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les modules sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionModuleSyllabus" formaction="{{ route('gestion.syllabus.modules.corbeille.restaurer-groupe', $programme->id) }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionModuleSyllabus" formaction="{{ route('gestion.syllabus.modules.corbeille.force-destroy-groupe', $programme->id) }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Supprimer définitivement les modules sélectionnés ? Cette action est irréversible.');">
                        <i class="bi bi-x-circle"></i> Supprimer définitivement
                    </button>
                @endif
            @endif
        </div>
    </div>
@endif

@unless ($corbeille)
    {{-- Filtres — demande explicite du client ("ajoute d'autre filtres...
         pour faciliter les recherches") : état du syllabus et une recherche
         libre sur le code/libellé du module. --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" id="formFiltresSyllabusShow" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small mb-1">Syllabus</label>
                    <select name="syllabus" class="form-select form-select-sm filtre-auto-syllabus-show">
                        <option value="">Tous</option>
                        <option value="depose" @selected($syllabusFiltre === 'depose')>Déposé</option>
                        <option value="vide" @selected($syllabusFiltre === 'vide')>Vide</option>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label small mb-1">Recherche (code, module)</label>
                    <input type="text" name="recherche" id="rechercheFiltreSyllabusShow" class="form-control form-control-sm" value="{{ $recherche }}">
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
                    @if ($syllabusFiltre !== '' || $recherche !== '')
                        <a href="{{ route('gestion.syllabus.show', $programme->id) }}" class="btn btn-sm btn-outline-secondary" title="Réinitialiser les filtres">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endunless

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    @if ($peutSupprimerModuleSyllabus)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousModuleSyllabus" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="code" libelle="Code" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.syllabus.show" :parametres="['programme' => $programme->id]" />
                    <x-th-triable cle="libelle" libelle="Module" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.syllabus.show" :parametres="['programme' => $programme->id]" />
                    <th>Syllabus</th>
                    <x-th-triable cle="ordre" libelle="Ordre" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.syllabus.show" :parametres="['programme' => $programme->id]" />
                    <x-th-triable cle="actif" libelle="Actif" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.syllabus.show" :parametres="['programme' => $programme->id]" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($modules as $module)
                    <tr>
                        @if ($peutSupprimerModuleSyllabus)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-module-syllabus"
                                       name="ids[]" value="{{ $module->id }}" form="formSelectionModuleSyllabus">
                            </td>
                        @endif
                        <td class="text-muted small">{{ $module->code }}</td>
                        <td>
                            @if (! $corbeille && $peutModifier)
                                <button type="button" class="btn btn-link btn-sm p-0" data-bs-toggle="collapse" data-bs-target="#modifierModule{{ $module->id }}">
                                    {{ $module->libelle }}
                                </button>
                            @else
                                {{ $module->libelle }}
                            @endif
                        </td>
                        <td style="min-width: 260px;">
                            @if (! $corbeille)
                                @include('gestion.partials._case_document', [
                                    'document' => $module->syllabus,
                                    'peutModifier' => $peutModifier,
                                    'peutSupprimer' => $peutMettreCorbeille,
                                    'routeStore' => route('gestion.syllabus.modules.fichier.store', ['programme' => $programme->id, 'module' => $module->id]),
                                    'routeDestroy' => route('gestion.syllabus.modules.fichier.destroy', ['programme' => $programme->id, 'module' => $module->id]),
                                    'idSuffix' => 'Syllabus'.$module->id,
                                ])
                            @else
                                <span class="text-muted small">{{ $module->syllabus?->nom_original ?? 'Aucun document déposé.' }}</span>
                            @endif
                        </td>
                        <td class="text-muted small">{{ $module->ordre }}</td>
                        <td>
                            @if ($module->actif)
                                <span class="badge text-bg-success">Actif</span>
                            @else
                                <span class="badge text-bg-secondary">Inactif</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.syllabus.modules.destroy', ['programme' => $programme->id, 'module' => $module->id]) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce module à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.syllabus.modules.restore', ['programme' => $programme->id, 'module' => $module->id]) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.syllabus.modules.force-destroy', ['programme' => $programme->id, 'module' => $module->id]) }}" class="d-inline"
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
                    @if (! $corbeille && $peutModifier)
                        <tr class="collapse" id="modifierModule{{ $module->id }}">
                            <td colspan="{{ $peutSupprimerModuleSyllabus ? 7 : 6 }}" class="bg-light">
                                <form method="POST" action="{{ route('gestion.syllabus.modules.update', ['programme' => $programme->id, 'module' => $module->id]) }}" class="row g-2 align-items-end">
                                    @csrf
                                    @method('PUT')
                                    <div class="col-md-2">
                                        <label class="form-label small">Code</label>
                                        <input type="text" name="code" class="form-control form-control-sm" maxlength="50" value="{{ $module->code }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small">Libellé</label>
                                        <input type="text" name="libelle" class="form-control form-control-sm" maxlength="150" value="{{ $module->libelle }}" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label small">Ordre</label>
                                        <input type="number" name="ordre" class="form-control form-control-sm" min="0" value="{{ $module->ordre }}" required>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="form-check">
                                            <input type="hidden" name="actif" value="0">
                                            <input type="checkbox" name="actif" class="form-check-input" value="1" @checked($module->actif)>
                                            <label class="form-check-label small">Actif</label>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <button type="submit" class="btn btn-sm btn-primary w-100">Enregistrer</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="{{ $peutSupprimerModuleSyllabus ? 7 : 6 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-book fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun module pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if (! $corbeille && \App\Support\ResourceAccess::can('syllabus', 'create'))
        <div class="card-footer bg-transparent">
            <form method="POST" action="{{ route('gestion.syllabus.modules.store', $programme->id) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-2">
                    <label class="form-label small">Code (optionnel)</label>
                    <input type="text" name="code" class="form-control form-control-sm" maxlength="50">
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Libellé du module <span class="text-danger">*</span></label>
                    <input type="text" name="libelle" class="form-control form-control-sm" maxlength="150" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Ordre</label>
                    <input type="number" name="ordre" class="form-control form-control-sm" min="0" value="0" required>
                </div>
                <div class="col-md-2">
                    <div class="form-check">
                        <input type="hidden" name="actif" value="0">
                        <input type="checkbox" name="actif" class="form-check-input" value="1" checked>
                        <label class="form-check-label small">Actif</label>
                    </div>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-primary w-100">
                        <i class="bi bi-plus-lg"></i> Ajouter
                    </button>
                </div>
            </form>
            <div class="form-text">Taille maximale par fichier de syllabus : {{ $tailleMaxMo }} Mo.</div>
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
                const formulaire = document.getElementById('formFiltresSyllabusShow');
                if (! formulaire) return;

                formulaire.querySelectorAll('.filtre-auto-syllabus-show').forEach(function (champ) {
                    champ.addEventListener('change', function () { formulaire.submit(); });
                });

                const champRecherche = document.getElementById('rechercheFiltreSyllabusShow');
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

    @if ($peutSupprimerModuleSyllabus)
        {{-- Sélection groupée — même principe que gestion/referentiels/index.blade.php.
             Déplacé hors du @unless ($corbeille) ci-dessus (qui ne couvrait à
             l'origine que les filtres, absents de la vue corbeille) car cette
             JS doit tourner dans LES DEUX vues (normale ET corbeille). --}}
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-module-syllabus');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousModuleSyllabus');
                const barre = document.getElementById('barreActionsGroupeesModuleSyllabus');
                const compteur = document.getElementById('compteurSelectionModuleSyllabus');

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
