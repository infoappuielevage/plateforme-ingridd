@extends('layouts.gestion')

@section('title', 'Courrier — Arrivée')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Courrier — Arrivée</h1>
        <p class="text-muted small mb-0">
            Registre des courriers reçus, classé par année{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.courriers-arrivee.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && \App\Support\ResourceAccess::can('courriers_arrivee', 'delete_definitif'))
                <form method="POST" action="{{ route('gestion.courriers-arrivee.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Tous les courriers arrivée actuellement dans la corbeille seront supprimés définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if (\App\Support\ResourceAccess::can('courriers_arrivee', 'delete') || \App\Support\ResourceAccess::can('courriers_arrivee', 'delete_definitif'))
                <a href="{{ route('gestion.courriers-arrivee.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('courriers_arrivee', 'create'))
                <a href="{{ route('gestion.courriers-arrivee.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouveau courrier
                </a>
            @endif
        @endif
    </div>
</div>

@unless ($corbeille)
    {{-- Filtres — demande explicite du client ("ajoute d'autre filtres...
         pour faciliter les recherches"), en plus du filtre "Année" déjà
         présent ("elle se fait par année") : une recherche libre (sur
         l'expéditeur, le n° de correspondance, l'objet et le service de
         destination à la fois), une plage de dates sur la date d'arrivée,
         et l'état du fichier joint (déposé/vide, depuis que le client est
         revenu sur le choix initial "sans document") — même principe
         (listes déroulantes auto-filtrantes, champ texte filtrant après
         une courte pause de frappe) que
         resources/views/gestion/pv-soutenances/index.blade.php. --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" id="formFiltresCourriersArrivee" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1">Année</label>
                    <select name="annee" class="form-select form-select-sm filtre-auto-courriers-arrivee">
                        <option value="">Toutes</option>
                        @foreach ($anneesDisponibles as $a)
                            <option value="{{ $a }}" @selected((int) $anneeFiltre === (int) $a)>{{ $a }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Arrivée — du</label>
                    <input type="date" name="date_arrivee_debut" class="form-control form-control-sm filtre-auto-courriers-arrivee" value="{{ $dateArriveeDebut }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Arrivée — au</label>
                    <input type="date" name="date_arrivee_fin" class="form-control form-control-sm filtre-auto-courriers-arrivee" value="{{ $dateArriveeFin }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Fichier</label>
                    <select name="fichier" class="form-select form-select-sm filtre-auto-courriers-arrivee">
                        <option value="">Tous</option>
                        <option value="depose" @selected($fichierFiltre === 'depose')>Déposé</option>
                        <option value="vide" @selected($fichierFiltre === 'vide')>Vide</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1">Recherche (expéditeur, n° correspondance, objet, service)</label>
                    <input type="text" name="recherche" id="rechercheFiltreCourriersArrivee" class="form-control form-control-sm" value="{{ $recherche }}">
                </div>
                <div class="col-md-12 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
                    @if ($anneeFiltre || $recherche !== '' || $dateArriveeDebut || $dateArriveeFin || $fichierFiltre !== '')
                        <a href="{{ route('gestion.courriers-arrivee.index') }}" class="btn btn-sm btn-outline-secondary" title="Réinitialiser les filtres">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endunless

@php
    $peutMettreCorbeille = \App\Support\ResourceAccess::can('courriers_arrivee', 'delete');
    $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('courriers_arrivee', 'delete_definitif');
    $peutSupprimer = $peutMettreCorbeille || $peutSupprimerDefinitivement;
@endphp

@if ($peutSupprimer)
    <form id="formSelectionCourriersArrivee" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesCourriersArrivee" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionCourriersArrivee">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionCourriersArrivee" formaction="{{ route('gestion.courriers-arrivee.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les courriers sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionCourriersArrivee" formaction="{{ route('gestion.courriers-arrivee.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionCourriersArrivee" formaction="{{ route('gestion.courriers-arrivee.corbeille.force-destroy-groupe') }}"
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
                            <input type="checkbox" class="form-check-input" id="selectionnerTousCourriersArrivee" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="annee" libelle="Année" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.courriers-arrivee.index" />
                    <x-th-triable cle="date_arrivee" libelle="Date d'arrivée" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.courriers-arrivee.index" />
                    <x-th-triable cle="numero_correspondance" libelle="N° correspondance" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.courriers-arrivee.index" />
                    <x-th-triable cle="expediteur" libelle="Expéditeur" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.courriers-arrivee.index" />
                    <th>Objet</th>
                    <x-th-triable cle="service_destination" libelle="Service destination" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.courriers-arrivee.index" />
                    <x-th-triable cle="fichier" libelle="Fichier" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.courriers-arrivee.index" />
                    <th>Verrouillage</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($courriers as $item)
                    <tr>
                        @if ($peutSupprimer)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-courrier-arrivee"
                                       name="courriers_arrivee[]" value="{{ $item->id }}" form="formSelectionCourriersArrivee">
                            </td>
                        @endif
                        <td class="fw-semibold">{{ $item->annee }}</td>
                        <td>{{ $item->date_arrivee->format('d/m/Y') }}</td>
                        <td>{{ $item->numero_correspondance }}</td>
                        <td>{{ $item->expediteur }}</td>
                        <td class="text-muted small">{{ \Illuminate\Support\Str::limit($item->objet, 60) }}</td>
                        <td>{{ $item->service_destination }}</td>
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
                                    <a href="{{ route('gestion.courriers-arrivee.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('courriers_arrivee', 'edit'))
                                        <a href="{{ route('gestion.courriers-arrivee.edit', $item->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.courriers-arrivee.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce courrier à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.courriers-arrivee.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.courriers-arrivee.force-destroy', $item->id) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimer ? 9 : 8 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-envelope-paper-fill fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun courrier arrivée pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($courriers->hasPages())
        <div class="card-footer bg-transparent">
            {{ $courriers->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    {{-- Filtres auto-filtrants (listes déroulantes/dates immédiatement, champ
         texte après une courte pause de frappe) — même principe que
         resources/views/gestion/pv-soutenances/index.blade.php, non gardé
         par $peutSupprimer (les filtres restent utiles même sans droit de
         suppression) contrairement au script de sélection groupée ci-dessous. --}}
    @unless ($corbeille)
        <script>
            (function () {
                const formulaire = document.getElementById('formFiltresCourriersArrivee');
                if (! formulaire) return;

                formulaire.querySelectorAll('.filtre-auto-courriers-arrivee').forEach(function (champ) {
                    champ.addEventListener('change', function () { formulaire.submit(); });
                });

                const champRecherche = document.getElementById('rechercheFiltreCourriersArrivee');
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
                const casesLigne = document.querySelectorAll('.case-selection-courrier-arrivee');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousCourriersArrivee');
                const barre = document.getElementById('barreActionsGroupeesCourriersArrivee');
                const compteur = document.getElementById('compteurSelectionCourriersArrivee');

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
