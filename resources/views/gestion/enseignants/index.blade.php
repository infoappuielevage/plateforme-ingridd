@extends('layouts.gestion')

@section('title', 'Enseignants')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Enseignants</h1>
        <p class="text-muted small mb-0">
            La liste des enseignants INGRIDD{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    @php
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('enseignants', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('enseignants', 'delete_definitif');
        // Sélection groupée (demande explicite du client) — même principe
        // que gestion/referentiels/index.blade.php.
        $peutSupprimerEnseignant = $peutMettreCorbeille || $peutSupprimerDefinitivement;
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.enseignants.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.enseignants.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Toutes les fiches enseignant actuellement dans la corbeille seront supprimées définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.enseignants.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('enseignants', 'create'))
                <a href="{{ route('gestion.enseignants.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouvelle fiche
                </a>
            @endif
        @endif
    </div>
</div>

<div class="card shadow-sm p-3 mb-3">
    {{-- Filtres — demande explicite du client ("ajoute d'autre filtres...
         pour faciliter les recherches") : par grade et par état de
         validation du dossier, en plus de statut/recherche déjà existants.
         Auto-filtrant comme les autres écrans — EXACT MIROIR de
         resources/views/gestion/classement-mesri/index.blade.php. --}}
    <form method="GET" id="formFiltresEnseignants" action="{{ route('gestion.enseignants.index') }}" class="row g-2 align-items-end">
        @if ($corbeille)
            <input type="hidden" name="corbeille" value="1">
        @endif
        <div class="col-md-4">
            <label class="form-label small">Recherche (nom, prénoms, email, spécialité)</label>
            <input type="text" name="recherche" id="rechercheFiltreEnseignants" class="form-control" value="{{ request('recherche') }}">
        </div>
        <div class="col-md-2">
            <label class="form-label small">Statut</label>
            <select name="statut" class="form-select filtre-auto-enseignants">
                <option value="">— Tous —</option>
                @foreach (\App\Models\Enseignant::STATUTS as $code => $libelle)
                    <option value="{{ $code }}" {{ $statutActuel === $code ? 'selected' : '' }}>{{ $libelle }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small">Grade</label>
            <select name="grade_id" class="form-select filtre-auto-enseignants">
                <option value="">Tous</option>
                @foreach ($grades as $grade)
                    <option value="{{ $grade->id }}" @selected((int) $gradeFiltre === $grade->id)>{{ $grade->libelle }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small">Validation</label>
            <select name="valide" class="form-select filtre-auto-enseignants">
                <option value="">Toutes</option>
                <option value="1" @selected($valideFiltre === '1')>Validé</option>
                <option value="0" @selected($valideFiltre === '0')>Non validé</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
            @if (request()->filled('recherche') || request()->filled('statut') || $gradeFiltre || $valideFiltre !== '')
                <a href="{{ route('gestion.enseignants.index', $corbeille ? ['corbeille' => 1] : []) }}"
                   class="btn btn-outline-secondary" title="Réinitialiser les filtres">
                    <i class="bi bi-arrow-clockwise"></i>
                </a>
            @endif
        </div>
    </form>
</div>

@if ($peutSupprimerEnseignant)
    <form id="formSelectionEnseignant" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesEnseignant" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionEnseignant">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionEnseignant" formaction="{{ route('gestion.enseignants.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les éléments sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionEnseignant" formaction="{{ route('gestion.enseignants.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionEnseignant" formaction="{{ route('gestion.enseignants.corbeille.force-destroy-groupe') }}"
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
                    @if ($peutSupprimerEnseignant)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousEnseignant" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="nom" libelle="Nom et prénoms" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.enseignants.index" :parametres="$corbeille ? ['corbeille' => 1] : []" />
                    <x-th-triable cle="specialite" libelle="Spécialité" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.enseignants.index" :parametres="$corbeille ? ['corbeille' => 1] : []" />
                    <x-th-triable cle="grade" libelle="Grade" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.enseignants.index" :parametres="$corbeille ? ['corbeille' => 1] : []" />
                    <th>Email</th>
                    <th>Statut</th>
                    <x-th-triable cle="valide" libelle="Validation" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.enseignants.index" :parametres="$corbeille ? ['corbeille' => 1] : []" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($enseignants as $item)
                    <tr>
                        @if ($peutSupprimerEnseignant)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-enseignant"
                                       name="ids[]" value="{{ $item->id }}" form="formSelectionEnseignant">
                            </td>
                        @endif
                        <td>{{ $item->nomComplet() }}</td>
                        <td>{{ $item->specialite ?? '—' }}</td>
                        <td class="text-muted small">{{ $item->grade?->libelle ?? '—' }}</td>
                        <td>{{ $item->email }}</td>
                        <td class="text-muted small">
                            <span class="badge text-bg-light border">{{ $item->statutLibelle() }}</span>
                        </td>
                        <td>
                            @if ($item->valide_le)
                                <span class="badge text-bg-success">Validé</span>
                            @else
                                <span class="badge text-bg-secondary">Non validé</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    <a href="{{ route('gestion.enseignants.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('enseignants', 'edit'))
                                        <a href="{{ route('gestion.enseignants.edit', $item->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.enseignants.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre cette fiche enseignant à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.enseignants.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.enseignants.force-destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Supprimer définitivement cette fiche ? Cette action est irréversible.');">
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
                        <td colspan="{{ $peutSupprimerEnseignant ? 8 : 7 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-easel2 fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucune fiche enseignant pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($enseignants->hasPages())
        <div class="card-footer bg-transparent">
            {{ $enseignants->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    {{-- Filtres auto-filtrants — EXACT MIROIR de
         resources/views/gestion/classement-mesri/index.blade.php. --}}
    <script>
        (function () {
            const formulaire = document.getElementById('formFiltresEnseignants');
            if (! formulaire) return;

            formulaire.querySelectorAll('.filtre-auto-enseignants').forEach(function (champ) {
                champ.addEventListener('change', function () { formulaire.submit(); });
            });

            const champRecherche = document.getElementById('rechercheFiltreEnseignants');
            if (champRecherche) {
                let delai;
                champRecherche.addEventListener('input', function () {
                    clearTimeout(delai);
                    delai = setTimeout(function () { formulaire.submit(); }, 600);
                });
            }
        })();
    </script>
    @if ($peutSupprimerEnseignant)
        {{-- Sélection groupée — même principe que gestion/referentiels/index.blade.php. --}}
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-enseignant');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousEnseignant');
                const barre = document.getElementById('barreActionsGroupeesEnseignant');
                const compteur = document.getElementById('compteurSelectionEnseignant');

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
