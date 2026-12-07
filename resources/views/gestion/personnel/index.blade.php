@extends('layouts.gestion')

@section('title', 'Personnel')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Personnel</h1>
        <p class="text-muted small mb-0">
            La liste du personnel INGRIDD{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    @php
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('personnel', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('personnel', 'delete_definitif');
        // Sélection groupée (demande explicite du client) — même principe
        // que gestion/referentiels/index.blade.php.
        $peutSupprimerPersonnel = $peutMettreCorbeille || $peutSupprimerDefinitivement;
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.personnel.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.personnel.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Toutes les fiches personnel actuellement dans la corbeille seront supprimées définitivement, y compris leur compte de connexion. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.personnel.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('personnel', 'create'))
                <a href="{{ route('gestion.personnel.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouvelle fiche
                </a>
            @endif
        @endif
    </div>
</div>

<div class="card shadow-sm p-3 mb-3">
    {{-- Filtres — demande explicite du client ("ajoute d'autre filtres...
         pour faciliter les recherches") : par état de validation du
         dossier, en plus de la recherche déjà existante. --}}
    <form method="GET" id="formFiltresPersonnel" action="{{ route('gestion.personnel.index') }}" class="row g-2 align-items-end form-filtres-auto">
        @if ($corbeille)
            <input type="hidden" name="corbeille" value="1">
        @endif
        <div class="col-md-3">
            <label class="form-label small">Validation</label>
            <select name="valide" class="form-select filtre-auto-personnel">
                <option value="">Toutes</option>
                <option value="1" @selected($valideFiltre === '1')>Validé</option>
                <option value="0" @selected($valideFiltre === '0')>Non validé</option>
            </select>
        </div>
        <div class="col-md-5">
            <label class="form-label small">Recherche (nom, prénoms, email, fonction)</label>
            <input type="text" name="recherche" id="rechercheFiltrePersonnel" class="form-control" value="{{ request('recherche') }}">
        </div>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
            @if (request()->filled('recherche') || $valideFiltre !== '')
                <a href="{{ route('gestion.personnel.index', $corbeille ? ['corbeille' => 1] : []) }}"
                   class="btn btn-outline-secondary" title="Réinitialiser les filtres">
                    <i class="bi bi-arrow-clockwise"></i>
                </a>
            @endif
        </div>
    </form>
</div>

@if ($peutSupprimerPersonnel)
    <form id="formSelectionPersonnel" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesPersonnel" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionPersonnel">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionPersonnel" formaction="{{ route('gestion.personnel.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les éléments sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionPersonnel" formaction="{{ route('gestion.personnel.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionPersonnel" formaction="{{ route('gestion.personnel.corbeille.force-destroy-groupe') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Supprimer définitivement les éléments sélectionnés, y compris leur compte de connexion le cas échéant ? Cette action est irréversible.');">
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
                    @if ($peutSupprimerPersonnel)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousPersonnel" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="nom" libelle="Nom et prénoms" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.personnel.index" :parametres="$corbeille ? ['corbeille' => 1] : []" />
                    <x-th-triable cle="fonction" libelle="Fonction" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.personnel.index" :parametres="$corbeille ? ['corbeille' => 1] : []" />
                    <th>Email</th>
                    <th>Compte / rôle</th>
                    <x-th-triable cle="valide" libelle="Validation" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.personnel.index" :parametres="$corbeille ? ['corbeille' => 1] : []" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($personnels as $item)
                    <tr>
                        @if ($peutSupprimerPersonnel)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-personnel"
                                       name="ids[]" value="{{ $item->id }}" form="formSelectionPersonnel">
                            </td>
                        @endif
                        <td>{{ $item->nomComplet() }}</td>
                        <td>{{ $item->fonction ?? '—' }}</td>
                        <td>{{ $item->email }}</td>
                        <td class="text-muted small">
                            @if ($item->utilisateur)
                                {{ \App\Models\User::libellesRoles()[$item->utilisateur->role] ?? $item->utilisateur->role }}
                            @else
                                <span class="text-danger">Aucun compte</span>
                            @endif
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
                                    <a href="{{ route('gestion.personnel.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('personnel', 'edit'))
                                        <a href="{{ route('gestion.personnel.edit', $item->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.personnel.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre cette fiche personnel à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.personnel.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.personnel.force-destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Supprimer définitivement cette fiche et son compte de connexion ? Cette action est irréversible.');">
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
                        <td colspan="{{ $peutSupprimerPersonnel ? 7 : 6 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-person-badge fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucune fiche personnel pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($personnels->hasPages())
        <div class="card-footer bg-transparent">
            {{ $personnels->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    {{-- Filtres auto-filtrants — EXACT MIROIR de
         resources/views/gestion/classement-mesri/index.blade.php. --}}
    <script>
        (function () {
            const formulaire = document.getElementById('formFiltresPersonnel');
            if (! formulaire) return;

            formulaire.querySelectorAll('.filtre-auto-personnel').forEach(function (champ) {
                champ.addEventListener('change', function () { formulaire.submit(); });
            });

            const champRecherche = document.getElementById('rechercheFiltrePersonnel');
            if (champRecherche) {
                let delai;
                champRecherche.addEventListener('input', function () {
                    clearTimeout(delai);
                    delai = setTimeout(function () { formulaire.submit(); }, 600);
                });
            }
        })();
    </script>
    @if ($peutSupprimerPersonnel)
        {{-- Sélection groupée — même principe que gestion/referentiels/index.blade.php. --}}
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-personnel');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousPersonnel');
                const barre = document.getElementById('barreActionsGroupeesPersonnel');
                const compteur = document.getElementById('compteurSelectionPersonnel');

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
