@extends('layouts.gestion')

@section('title', "Notes d'information")

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Notes d'information</h1>
        <p class="text-muted small mb-0">
            Registre des notes d'information, classé par année{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.notes-information.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && \App\Support\ResourceAccess::can('notes_information', 'delete_definitif'))
                <form method="POST" action="{{ route('gestion.notes-information.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Toutes les notes d\'information actuellement dans la corbeille seront supprimées définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if (\App\Support\ResourceAccess::can('notes_information', 'delete') || \App\Support\ResourceAccess::can('notes_information', 'delete_definitif'))
                <a href="{{ route('gestion.notes-information.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('notes_information', 'create'))
                <a href="{{ route('gestion.notes-information.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouvelle note
                </a>
            @endif
        @endif
    </div>
</div>

@unless ($corbeille)
    {{-- Filtres — EXACT MIROIR de courriers-depart/index.blade.php (demande
         explicite du client, "ajoute d'autre filtres... pour faciliter les
         recherches") : recherche libre (n° d'ordre, destinataire/service,
         objet, observation) + plage de dates, en plus du filtre "Année"
         déjà présent. --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" id="formFiltresNotesInformation" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1">Année</label>
                    <select name="annee" class="form-select form-select-sm filtre-auto-notes-information">
                        <option value="">Toutes</option>
                        @foreach ($anneesDisponibles as $a)
                            <option value="{{ $a }}" @selected((int) $anneeFiltre === (int) $a)>{{ $a }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Date — du</label>
                    <input type="date" name="date_note_debut" class="form-control form-control-sm filtre-auto-notes-information" value="{{ $dateNoteDebut }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Date — au</label>
                    <input type="date" name="date_note_fin" class="form-control form-control-sm filtre-auto-notes-information" value="{{ $dateNoteFin }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1">Recherche (n° d'ordre, destinataire/service, objet, observation)</label>
                    <input type="text" name="recherche" id="rechercheFiltreNotesInformation" class="form-control form-control-sm" value="{{ $recherche }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Fichier</label>
                    <select name="fichier" class="form-select form-select-sm filtre-auto-notes-information">
                        <option value="" @selected($fichierFiltre === '')>Tous</option>
                        <option value="depose" @selected($fichierFiltre === 'depose')>Déposé</option>
                        <option value="vide" @selected($fichierFiltre === 'vide')>Vide</option>
                    </select>
                </div>
                <div class="col-md-12 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
                    @if ($anneeFiltre || $recherche !== '' || $dateNoteDebut || $dateNoteFin || $fichierFiltre !== '')
                        <a href="{{ route('gestion.notes-information.index') }}" class="btn btn-sm btn-outline-secondary" title="Réinitialiser les filtres">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endunless

@php
    $peutMettreCorbeille = \App\Support\ResourceAccess::can('notes_information', 'delete');
    $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('notes_information', 'delete_definitif');
    $peutSupprimer = $peutMettreCorbeille || $peutSupprimerDefinitivement;
@endphp

@if ($peutSupprimer)
    <form id="formSelectionNotesInformation" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesNotesInformation" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionNotesInformation">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionNotesInformation" formaction="{{ route('gestion.notes-information.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les notes sélectionnées à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionNotesInformation" formaction="{{ route('gestion.notes-information.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionNotesInformation" formaction="{{ route('gestion.notes-information.corbeille.force-destroy-groupe') }}"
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
                            <input type="checkbox" class="form-check-input" id="selectionnerTousNotesInformation" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="annee" libelle="Année" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.notes-information.index" />
                    <x-th-triable cle="numero_ordre" libelle="N° d'ordre" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.notes-information.index" />
                    <x-th-triable cle="date_note" libelle="Date" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.notes-information.index" />
                    <x-th-triable cle="destinataire_service" libelle="Destinataire(s) / service(s)" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.notes-information.index" />
                    <th>Objet</th>
                    <x-th-triable cle="fichier" libelle="Fichier" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.notes-information.index" />
                    <th>Verrouillage</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($notes as $item)
                    <tr>
                        @if ($peutSupprimer)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-note-information"
                                       name="notes_information[]" value="{{ $item->id }}" form="formSelectionNotesInformation">
                            </td>
                        @endif
                        <td class="fw-semibold">{{ $item->annee }}</td>
                        <td>{{ $item->numero_ordre }}</td>
                        <td>{{ $item->date_note->format('d/m/Y') }}</td>
                        <td>{{ $item->destinataire_service }}</td>
                        <td class="text-muted small">{{ \Illuminate\Support\Str::limit($item->objet, 60) }}</td>
                        <td>
                            @if ($item->estRempli())
                                <span class="badge bg-success-subtle text-success-emphasis">Déposé</span>
                            @else
                                <span class="badge bg-secondary-subtle text-secondary-emphasis">Aucun fichier</span>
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
                                    <a href="{{ route('gestion.notes-information.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('notes_information', 'edit'))
                                        <a href="{{ route('gestion.notes-information.edit', $item->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.notes-information.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre cette note à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.notes-information.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.notes-information.force-destroy', $item->id) }}" class="d-inline"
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
                                <i class="bi bi-info-circle-fill fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucune note d\'information pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($notes->hasPages())
        <div class="card-footer bg-transparent">
            {{ $notes->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    {{-- Filtres auto-filtrants — EXACT MIROIR de
         courriers-depart/index.blade.php, non gardé par $peutSupprimer. --}}
    @unless ($corbeille)
        <script>
            (function () {
                const formulaire = document.getElementById('formFiltresNotesInformation');
                if (! formulaire) return;

                formulaire.querySelectorAll('.filtre-auto-notes-information').forEach(function (champ) {
                    champ.addEventListener('change', function () { formulaire.submit(); });
                });

                const champRecherche = document.getElementById('rechercheFiltreNotesInformation');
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
                const casesLigne = document.querySelectorAll('.case-selection-note-information');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousNotesInformation');
                const barre = document.getElementById('barreActionsGroupeesNotesInformation');
                const compteur = document.getElementById('compteurSelectionNotesInformation');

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
