@extends('layouts.gestion')

@section('title', 'Sessions de soutenance')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Sessions de soutenance</h1>
        <p class="text-muted small mb-0">
            Une session par période de soutenances (type, dates, programme, liste des attestations){{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    @php
        $peutMettreCorbeille = \App\Support\ResourceAccess::can('sessions_soutenance', 'delete');
        $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('sessions_soutenance', 'delete_definitif');
        // Sélection groupée (demande explicite du client) — même principe
        // que gestion/referentiels/index.blade.php.
        $peutSupprimerSessionSoutenance = $peutMettreCorbeille || $peutSupprimerDefinitivement;
    @endphp
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.sessions-soutenance.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && $peutSupprimerDefinitivement)
                <form method="POST" action="{{ route('gestion.sessions-soutenance.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Toutes les sessions de soutenance actuellement dans la corbeille seront supprimées définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if ($peutMettreCorbeille || $peutSupprimerDefinitivement)
                <a href="{{ route('gestion.sessions-soutenance.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('sessions_soutenance', 'create'))
                <a href="{{ route('gestion.sessions-soutenance.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouvelle session
                </a>
            @endif
        @endif
    </div>
</div>

{{-- Filtres "Type"/"Période" — demande explicite du client ("revoir les
     filtre et recherche afin qu'on puissent filter en fonction des
     periode, session, etc."). --}}
<div class="card shadow-sm p-3 mb-3">
    <form method="GET" action="{{ route('gestion.sessions-soutenance.index') }}" class="row g-2 align-items-end" id="formFiltresSessionsSoutenance">
        @if ($corbeille)
            <input type="hidden" name="corbeille" value="1">
        @endif
        <div class="col-md-3">
            <label class="form-label small">Type</label>
            <select name="type" class="form-select filtre-auto">
                <option value="">Tous</option>
                @foreach ($types as $valeur => $libelle)
                    <option value="{{ $valeur }}" @selected(request('type') === $valeur)>{{ $libelle }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small">Période — du</label>
            <input type="date" name="periode_du" class="form-control filtre-auto" value="{{ request('periode_du') }}">
        </div>
        <div class="col-md-3">
            <label class="form-label small">Période — au</label>
            <input type="date" name="periode_au" class="form-control filtre-auto" value="{{ request('periode_au') }}">
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
            @if (request()->hasAny(['type', 'periode_du', 'periode_au']))
                <a href="{{ route('gestion.sessions-soutenance.index', array_filter(['corbeille' => $corbeille ? 1 : null])) }}"
                   class="btn btn-outline-secondary" title="Réinitialiser les filtres">
                    <i class="bi bi-arrow-clockwise"></i>
                </a>
            @endif
        </div>
    </form>
</div>

<script>
    // Mêmes auto-filtres que resources/views/gestion/pv-soutenances/index.blade.php.
    document.querySelectorAll('#formFiltresSessionsSoutenance .filtre-auto').forEach(function (champ) {
        champ.addEventListener('change', function () {
            document.getElementById('formFiltresSessionsSoutenance').submit();
        });
    });
</script>

@if ($peutSupprimerSessionSoutenance)
    <form id="formSelectionSessionSoutenance" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesSessionSoutenance" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionSessionSoutenance">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionSessionSoutenance" formaction="{{ route('gestion.sessions-soutenance.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les éléments sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionSessionSoutenance" formaction="{{ route('gestion.sessions-soutenance.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionSessionSoutenance" formaction="{{ route('gestion.sessions-soutenance.corbeille.force-destroy-groupe') }}"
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
                    @if ($peutSupprimerSessionSoutenance)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousSessionSoutenance" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="type" libelle="Type" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.sessions-soutenance.index" />
                    <x-th-triable cle="date_debut" libelle="Début" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.sessions-soutenance.index" />
                    <x-th-triable cle="date_fin" libelle="Fin" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.sessions-soutenance.index" />
                    <th>Programme</th>
                    <th>Liste des attestations</th>
                    <th>Étudiants</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sessions as $session)
                    <tr>
                        @if ($peutSupprimerSessionSoutenance)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-session-soutenance"
                                       name="ids[]" value="{{ $session->id }}" form="formSelectionSessionSoutenance">
                            </td>
                        @endif
                        <td>
                            <span class="badge {{ $session->type === \App\Models\SessionSoutenance::TYPE_SPECIALE ? 'text-bg-warning' : 'text-bg-primary' }}">
                                {{ $session->typeLibelle() }}
                            </span>
                        </td>
                        <td>{{ $session->date_debut?->format('d/m/Y') }}</td>
                        <td>{{ $session->date_fin?->format('d/m/Y') }}</td>
                        <td class="text-muted small">
                            {{ $session->programme_document_id ? 'Déposé' : 'Non déposé' }}
                        </td>
                        <td class="text-muted small">
                            {{ $session->liste_attestations_document_id ? 'Déposée' : 'Non déposée' }}
                        </td>
                        <td>
                            <span class="badge text-bg-secondary">{{ $session->pv_soutenances_count }}</span>
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    <a href="{{ route('gestion.sessions-soutenance.show', $session->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('sessions_soutenance', 'edit'))
                                        <a href="{{ route('gestion.sessions-soutenance.edit', $session->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.sessions-soutenance.destroy', $session->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre cette session de soutenance à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.sessions-soutenance.restore', $session->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.sessions-soutenance.force-destroy', $session->id) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimerSessionSoutenance ? 8 : 7 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-calendar2-range fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucune session de soutenance pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($sessions->hasPages())
        <div class="card-footer bg-transparent">
            {{ $sessions->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@if ($peutSupprimerSessionSoutenance)
    @section('scripts')
        {{-- Sélection groupée — même principe que gestion/referentiels/index.blade.php. --}}
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-session-soutenance');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousSessionSoutenance');
                const barre = document.getElementById('barreActionsGroupeesSessionSoutenance');
                const compteur = document.getElementById('compteurSelectionSessionSoutenance');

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
    @endsection
@endif
