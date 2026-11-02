@extends('layouts.gestion')

@section('title', 'Certificats de salubrité')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Certificats de salubrité</h1>
        <p class="text-muted small mb-0">
            Un enregistrement par année{{ $corbeille ? ' — corbeille' : '' }}.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.certificats-salubrite.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && \App\Support\ResourceAccess::can('certificats_salubrite', 'delete_definitif'))
                <form method="POST" action="{{ route('gestion.certificats-salubrite.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Tous les certificats de salubrité actuellement dans la corbeille seront supprimés définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if (\App\Support\ResourceAccess::can('certificats_salubrite', 'delete') || \App\Support\ResourceAccess::can('certificats_salubrite', 'delete_definitif'))
                <a href="{{ route('gestion.certificats-salubrite.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            @if (\App\Support\ResourceAccess::can('certificats_salubrite', 'create'))
                <a href="{{ route('gestion.certificats-salubrite.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouveau certificat
                </a>
            @endif
        @endif
    </div>
</div>

@unless ($corbeille)
    {{-- Filtres — EXACT MIROIR de classement-mesri/index.blade.php (demande
         explicite du client, "ajoute d'autre filtres... pour faciliter les
         recherches"). --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <form method="GET" id="formFiltresCertificatsSalubrite" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small mb-1">Année</label>
                    <select name="annee" class="form-select form-select-sm filtre-auto-certificats-salubrite">
                        <option value="">Toutes</option>
                        @foreach ($anneesDisponibles as $a)
                            <option value="{{ $a }}" @selected((int) $anneeFiltre === (int) $a)>{{ $a }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Fichier</label>
                    <select name="fichier" class="form-select form-select-sm filtre-auto-certificats-salubrite">
                        <option value="">Tous</option>
                        <option value="depose" @selected($fichierFiltre === 'depose')>Déposé</option>
                        <option value="vide" @selected($fichierFiltre === 'vide')>Vide</option>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label small mb-1">Recherche (observation)</label>
                    <input type="text" name="recherche" id="rechercheFiltreCertificatsSalubrite" class="form-control form-control-sm" value="{{ $recherche }}">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
                    @if ($anneeFiltre || $fichierFiltre !== '' || $recherche !== '')
                        <a href="{{ route('gestion.certificats-salubrite.index') }}" class="btn btn-sm btn-outline-secondary" title="Réinitialiser les filtres">
                            <i class="bi bi-arrow-clockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endunless

@php
    $peutMettreCorbeille = \App\Support\ResourceAccess::can('certificats_salubrite', 'delete');
    $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('certificats_salubrite', 'delete_definitif');
    $peutSupprimer = $peutMettreCorbeille || $peutSupprimerDefinitivement;
@endphp

@if ($peutSupprimer)
    <form id="formSelectionCertificatsSalubrite" method="POST" class="d-none">
        @csrf
    </form>

    <div id="barreActionsGroupeesCertificatsSalubrite" class="alert alert-secondary d-none align-items-center justify-content-between gap-2 mb-3">
        <span><strong id="compteurSelectionCertificatsSalubrite">0</strong> élément(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            @if (! $corbeille)
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionCertificatsSalubrite" formaction="{{ route('gestion.certificats-salubrite.corbeille-groupee') }}"
                            class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('Mettre les certificats sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Mettre à la corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionCertificatsSalubrite" formaction="{{ route('gestion.certificats-salubrite.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionCertificatsSalubrite" formaction="{{ route('gestion.certificats-salubrite.corbeille.force-destroy-groupe') }}"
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
                            <input type="checkbox" class="form-check-input" id="selectionnerTousCertificatsSalubrite" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="annee" libelle="Année" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.certificats-salubrite.index" />
                    <x-th-triable cle="fichier" libelle="Fichier" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.certificats-salubrite.index" />
                    <x-th-triable cle="observation" libelle="Observation" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.certificats-salubrite.index" />
                    <th>Verrouillage</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($certificats as $item)
                    <tr>
                        @if ($peutSupprimer)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-certificat-salubrite"
                                       name="certificats[]" value="{{ $item->id }}" form="formSelectionCertificatsSalubrite">
                            </td>
                        @endif
                        <td class="fw-semibold">{{ $item->annee }}</td>
                        <td>
                            @if ($item->estRempli())
                                <span class="badge text-bg-secondary"><i class="bi bi-file-earmark-check"></i> Déposé</span>
                            @else
                                <span class="text-muted small">Aucun fichier</span>
                            @endif
                        </td>
                        <td class="text-muted small">{{ \Illuminate\Support\Str::limit($item->observation, 60) }}</td>
                        <td>
                            @if (! $corbeille)
                                @include('gestion.partials._verrou_document', ['document' => $item->document])
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    <a href="{{ route('gestion.certificats-salubrite.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('certificats_salubrite', 'edit'))
                                        <a href="{{ route('gestion.certificats-salubrite.edit', $item->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.certificats-salubrite.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce certificat à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.certificats-salubrite.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.certificats-salubrite.force-destroy', $item->id) }}" class="d-inline"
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
                                <i class="bi bi-droplet-fill fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun certificat de salubrité pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($certificats->hasPages())
        <div class="card-footer bg-transparent">
            {{ $certificats->links('pagination::bootstrap-5') }}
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
                const formulaire = document.getElementById('formFiltresCertificatsSalubrite');
                if (! formulaire) return;

                formulaire.querySelectorAll('.filtre-auto-certificats-salubrite').forEach(function (champ) {
                    champ.addEventListener('change', function () { formulaire.submit(); });
                });

                const champRecherche = document.getElementById('rechercheFiltreCertificatsSalubrite');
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
                const casesLigne = document.querySelectorAll('.case-selection-certificat-salubrite');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousCertificatsSalubrite');
                const barre = document.getElementById('barreActionsGroupeesCertificatsSalubrite');
                const compteur = document.getElementById('compteurSelectionCertificatsSalubrite');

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
