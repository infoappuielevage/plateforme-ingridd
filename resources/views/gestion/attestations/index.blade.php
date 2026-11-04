@extends('layouts.gestion')

@section('title', 'Attestations')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Attestations</h1>
        <p class="text-muted small mb-0">
            Vacation, Inscription, Niveau, Recommandation, Suspension de scolarité, Travail, Correction — l'attestation de succès se gère depuis le PV de soutenance{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.attestations.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && \App\Support\ResourceAccess::can('attestations', 'delete_definitif'))
                <form method="POST" action="{{ route('gestion.attestations.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Toutes les attestations actuellement dans la corbeille seront supprimées définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if (\App\Support\ResourceAccess::can('attestations', 'delete') || \App\Support\ResourceAccess::can('attestations', 'delete_definitif'))
                <a href="{{ route('gestion.attestations.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('attestations', 'create'))
                <a href="{{ route('gestion.attestations.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouvelle attestation
                </a>
            @endif
        @endif
    </div>
</div>

@unless ($corbeille)
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" id="formFiltresAttestations" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1">Sous-type</label>
                    <select name="sous_type_document_id" class="form-select form-select-sm filtre-auto-attestations">
                        <option value="">Tous</option>
                        @foreach ($sousTypes as $sousType)
                            <option value="{{ $sousType->id }}" @selected((int) $sousTypeFiltre === $sousType->id)>{{ $sousType->libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Filière</label>
                    <select name="filiere_id" class="form-select form-select-sm filtre-auto-attestations">
                        <option value="">Toutes</option>
                        @foreach ($filieres as $f)
                            <option value="{{ $f->id }}" @selected((int) $filiereFiltre === $f->id)>{{ $f->libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Année académique</label>
                    <select name="annee_academique_id" class="form-select form-select-sm filtre-auto-attestations">
                        <option value="">Toutes</option>
                        @foreach ($anneesAcademiques as $a)
                            <option value="{{ $a->id }}" @selected((int) $anneeAcademiqueFiltre === $a->id)>{{ $a->libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Statut de retrait</label>
                    <select name="statut_retrait" class="form-select form-select-sm filtre-auto-attestations">
                        <option value="">Tous</option>
                        <option value="{{ \App\Models\Attestation::STATUT_RETRAIT_RETIRE }}" @selected($statutRetraitFiltre === \App\Models\Attestation::STATUT_RETRAIT_RETIRE)>Retiré</option>
                        <option value="{{ \App\Models\Attestation::STATUT_RETRAIT_NON_RETIRE }}" @selected($statutRetraitFiltre === \App\Models\Attestation::STATUT_RETRAIT_NON_RETIRE)>Non retiré</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1">Recherche (titulaire, numéro, observation)</label>
                    <input type="text" name="recherche" id="rechercheFiltreAttestations" class="form-control form-control-sm" value="{{ $recherche }}">
                </div>
                <div class="col-md-12 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
                    @if ($sousTypeFiltre || $filiereFiltre || $anneeAcademiqueFiltre || $statutRetraitFiltre !== '' || $recherche !== '')
                        <a href="{{ route('gestion.attestations.index') }}" class="btn btn-sm btn-outline-secondary" title="Réinitialiser les filtres">
                            <i class="bi bi-arrow-clockwise"></i> Réinitialiser
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endunless

@php
    $peutMettreCorbeille = \App\Support\ResourceAccess::can('attestations', 'delete');
    $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('attestations', 'delete_definitif');
    $peutSupprimer = $peutMettreCorbeille || $peutSupprimerDefinitivement;
@endphp

@if ($peutSupprimer)
    <form id="formSelectionAttestations" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesAttestations" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionAttestations">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionAttestations" formaction="{{ route('gestion.attestations.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les attestations sélectionnées à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionAttestations" formaction="{{ route('gestion.attestations.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionAttestations" formaction="{{ route('gestion.attestations.corbeille.force-destroy-groupe') }}"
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
                            <input type="checkbox" class="form-check-input" id="selectionnerTousAttestations" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="nom_titulaire" libelle="Titulaire" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.attestations.index" />
                    <x-th-triable cle="sous_type" libelle="Sous-type" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.attestations.index" />
                    <x-th-triable cle="numero" libelle="Numéro" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.attestations.index" />
                    <x-th-triable cle="date_delivrance" libelle="Délivrance" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.attestations.index" />
                    <x-th-triable cle="statut_retrait" libelle="Retrait" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.attestations.index" />
                    <x-th-triable cle="fichier" libelle="Fichier" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.attestations.index" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($attestations as $item)
                    <tr>
                        @if ($peutSupprimer)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-attestation"
                                       name="attestations[]" value="{{ $item->id }}" form="formSelectionAttestations">
                            </td>
                        @endif
                        <td class="fw-semibold">{{ $item->nom_titulaire ?: '—' }}</td>
                        <td>
                            {{ $item->sousTypeDocument?->libelle ?? '—' }}
                            @if ($item->sousTypeEstSucces())
                                <span class="badge text-bg-light text-muted border" title="Lecture seule — géré depuis le PV de soutenance">Succès</span>
                            @endif
                        </td>
                        <td>{{ $item->numero ?: '—' }}</td>
                        <td>{{ $item->date_delivrance?->format('d/m/Y') ?? '—' }}</td>
                        <td>
                            @if ($item->statut_retrait)
                                <span class="badge {{ $item->estRetire() ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $item->statutRetraitLibelle() }}</span>
                            @else
                                <span class="text-muted small">—</span>
                            @endif
                        </td>
                        <td>
                            @if ($item->estRempli())
                                <span class="badge text-bg-secondary"><i class="bi bi-file-earmark-check"></i> Déposé</span>
                            @else
                                <span class="text-muted small">Aucun fichier</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    <a href="{{ route('gestion.attestations.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('attestations', 'edit'))
                                        <a href="{{ route('gestion.attestations.edit', $item->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.attestations.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre cette attestation à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.attestations.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.attestations.force-destroy', $item->id) }}" class="d-inline"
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
                                <i class="bi bi-patch-check fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucune attestation pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($attestations->hasPages())
        <div class="card-footer bg-transparent">
            {{ $attestations->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@section('scripts')
    @unless ($corbeille)
        <script>
            (function () {
                const formulaire = document.getElementById('formFiltresAttestations');
                if (! formulaire) return;

                formulaire.querySelectorAll('.filtre-auto-attestations').forEach(function (champ) {
                    champ.addEventListener('change', function () { formulaire.submit(); });
                });

                const champRecherche = document.getElementById('rechercheFiltreAttestations');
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
                const casesLigne = document.querySelectorAll('.case-selection-attestation');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousAttestations');
                const barre = document.getElementById('barreActionsGroupeesAttestations');
                const compteur = document.getElementById('compteurSelectionAttestations');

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
