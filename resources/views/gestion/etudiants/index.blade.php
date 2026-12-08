@extends('layouts.gestion')

@section('title', 'Dossiers étudiants')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Dossiers étudiants</h1>
        <p class="text-muted small mb-0">
            @if ($corbeille)
                Corbeille — {{ $etudiants->total() }} dossier(s).
            @else
                <strong class="text-white">{{ number_format($chiffres['total'], 0, ',', ' ') }}</strong> dossier(s) étudiant(s) — un dossier par étudiant.
            @endif
        </p>
    </div>
    <div class="d-flex gap-2">
        @if ($corbeille)
            <a href="{{ route('gestion.etudiants.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            @if ($corbeillePeutEtreVidee && \App\Support\ResourceAccess::can('etudiants', 'delete_definitif'))
                <form method="POST" action="{{ route('gestion.etudiants.corbeille.vider') }}" class="d-inline"
                      onsubmit="return confirm('Tous les dossiers étudiant actuellement dans la corbeille seront supprimés définitivement. Cette action est irréversible. Continuer ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash3-fill"></i> Vider la corbeille
                    </button>
                </form>
            @endif
        @else
            @if (\App\Support\ResourceAccess::can('etudiants', 'delete') || \App\Support\ResourceAccess::can('etudiants', 'delete_definitif'))
                <a href="{{ route('gestion.etudiants.index', ['corbeille' => 1]) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-trash3"></i> Corbeille
                </a>
            @endif
            <a href="{{ route('gestion.statistiques-etudiants.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-bar-chart-line"></i> Statistiques
            </a>
            <a href="{{ route('gestion.etudiants.export', request()->query()) }}" class="btn btn-outline-secondary">
                <i class="bi bi-file-earmark-excel"></i> Exporter
            </a>
            @if (\App\Support\ResourceAccess::can('etudiants', 'create'))
                <a href="{{ route('gestion.etudiants.import.formulaire') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-arrow-up"></i> Importer
                </a>
                <a href="{{ route('gestion.etudiants.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Nouveau dossier
                </a>
            @endif
        @endif
    </div>
</div>

{{-- Résumé de l'import Excel (voir App\Http\Controllers\EtudiantController::
     import()) — le flash "resultatImport" existait déjà (créés/mis à jour/
     lignes ignorées) mais n'était affiché QUE sur resources/views/gestion/
     etudiants/import.blade.php, jamais ici, alors qu'import() redirige
     justement vers CET écran (gestion.etudiants.index) une fois l'import
     terminé : le résultat n'était donc jamais vu par personne — même bug
     que PvSoutenanceController::import(), remonté par le client pour cet
     écran-là ("il n'y a pas de notification qui montre si c'était un
     succès ou pas ou combien a été enregistré") et corrigé ici par
     cohérence. Même bloc, recopié tel quel depuis import.blade.php. --}}
@if (session('resultatImport'))
    @php $resultatImport = session('resultatImport'); @endphp
    <div class="alert alert-{{ empty($resultatImport['erreurs']) ? 'success' : 'warning' }}">
        <p class="mb-1">
            <strong>{{ $resultatImport['crees'] }}</strong> dossier(s) créé(s),
            <strong>{{ $resultatImport['mis_a_jour'] }}</strong> mis à jour.
        </p>
        @if (! empty($resultatImport['erreurs']))
            <p class="mb-1">{{ count($resultatImport['erreurs']) }} ligne(s) ignorée(s) :</p>
            <ul class="mb-0 small">
                @foreach ($resultatImport['erreurs'] as $erreur)
                    <li>{{ $erreur }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif

@if ($chiffres)
    {{-- Chiffres clés (tous les dossiers) — un clic filtre la liste. --}}
    @php
        $tuilesEtudiants = [
            [[], 'bi-people', 'primary', $chiffres['total'], 'Dossiers au total'],
            [['statut_parcours' => 'en_cours'], 'bi-hourglass-split', 'info', $chiffres['en_cours'], 'Parcours en cours'],
            [['statut_parcours' => 'acheve'], 'bi-mortarboard', 'success', $chiffres['diplomes'], 'Au moins un diplôme achevé'],
            [['situation' => 'emploi'], 'bi-briefcase', 'success', $chiffres['emploi'], 'En emploi / entrepreneur'],
            [['situation' => 'recherche'], 'bi-search', 'warning', $chiffres['recherche'], "En recherche d'emploi"],
        ];
    @endphp
    <div class="row g-2 mb-3">
        @foreach ($tuilesEtudiants as [$filtre, $icone, $couleur, $valeur, $libelle])
            @php $actif = $filtre !== [] && collect($filtre)->every(fn ($v, $k) => request($k) === $v); @endphp
            <div class="col-6 col-md-4 col-xl">
                <a href="{{ route('gestion.etudiants.index', $filtre) }}"
                   class="card shadow-sm h-100 text-decoration-none text-reset {{ $actif ? 'border border-2 border-'.$couleur : 'border-0' }}">
                    <div class="card-body d-flex align-items-center gap-3 py-2">
                        <div class="rounded-3 d-flex align-items-center justify-content-center bg-{{ $couleur }}-subtle text-{{ $couleur }}-emphasis" style="width: 40px; height: 40px; font-size: 1.2rem;">
                            <i class="bi {{ $icone }}"></i>
                        </div>
                        <div>
                            <div class="fs-4 fw-bold lh-1">{{ number_format($valeur, 0, ',', ' ') }}</div>
                            <div class="small text-muted">{{ $libelle }}</div>
                        </div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
@endif

@php
    // Filtres (revus le 08/12/2026) : les plus utiles toujours visibles, les
    // autres repliés dans « Plus de filtres » (ouvert dès que l'un d'eux est
    // actif). Chaque filtre actif apparaît en étiquette supprimable.
    $libellesFiltres = [
        'recherche' => fn ($v) => 'Recherche : « '.$v.' »',
        'filiere_id' => fn ($v) => 'Filière : '.($filieres->firstWhere('id', (int) $v)?->libelle ?? $v),
        'diplome' => fn ($v) => 'Diplôme : '.(\App\Models\EtudiantParcours::DIPLOMES[$v] ?? $v),
        'statut_parcours' => fn ($v) => 'Parcours : '.(\App\Models\EtudiantParcours::STATUTS[$v] ?? $v),
        'situation' => fn ($v) => 'Situation : '.($v === 'emploi' ? 'en emploi (ou entrepreneur)' : (\App\Models\Etudiant::SITUATIONS[$v] ?? $v)),
        'sexe' => fn ($v) => 'Sexe : '.(['M' => 'Hommes', 'F' => 'Femmes', 'inconnu' => 'non renseigné'][$v] ?? $v),
        'annee_entree' => fn ($v) => 'Entrée en '.$v,
        'annee_academique_id' => fn ($v) => 'Inscrit en '.($anneesAcademiques->firstWhere('id', (int) $v)?->libelle ?? $v),
        'niveau_id' => fn ($v) => 'Niveau : '.($niveaux->firstWhere('id', (int) $v)?->libelle ?? $v),
        'a_completer' => fn ($v) => 'À compléter : '.(\App\Http\Controllers\EtudiantController::A_COMPLETER[$v] ?? $v),
    ];
    $filtresActifs = collect($libellesFiltres)->filter(fn ($f, $cle) => filled(request($cle)))->map(fn ($f, $cle) => $f(request($cle)));
    $filtresSecondaires = ['statut_parcours', 'sexe', 'annee_entree', 'annee_academique_id', 'niveau_id', 'a_completer'];
    $plusDeFiltresOuvert = collect($filtresSecondaires)->contains(fn ($cle) => filled(request($cle)));
    $baseFiltres = $corbeille ? ['corbeille' => 1] : [];
@endphp

@if (! $corbeille && ! empty($aCompleter))
    {{-- Dossiers à vérifier : un clic filtre la liste sur l'information manquante. --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3 small">
        <span class="text-muted"><i class="bi bi-clipboard-check"></i> Dossiers à compléter :</span>
        @foreach ($aCompleter as $cle => $info)
            <a href="{{ route('gestion.etudiants.index', ['a_completer' => $cle]) }}"
               class="btn btn-sm rounded-pill {{ request('a_completer') === $cle ? 'btn-warning' : 'btn-outline-warning text-body' }}">
                {{ $info['libelle'] }} <span class="badge text-bg-light border ms-1">{{ number_format($info['nombre'], 0, ',', ' ') }}</span>
            </a>
        @endforeach
    </div>
@endif

<div class="card shadow-sm mb-3">
    <div class="card-body pb-2">
        <form method="GET" action="{{ route('gestion.etudiants.index') }}" id="formFiltresEtudiants">
            <input type="hidden" name="par_page" value="{{ $parPage }}">
            @if ($corbeille)
                <input type="hidden" name="corbeille" value="1">
            @endif
            <div class="row g-2 align-items-end">
                <div class="col-lg-4">
                    <label class="form-label small mb-1">Rechercher</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="text" name="recherche" id="rechercheFiltreEtudiants" class="form-control" value="{{ request('recherche') }}" placeholder="Matricule, nom ou prénoms">
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label small mb-1">Filière</label>
                    <select name="filiere_id" class="form-select filtre-auto">
                        <option value="">Toutes</option>
                        @foreach ($filieres as $filiere)
                            <option value="{{ $filiere->id }}" @selected(request('filiere_id') == $filiere->id)>{{ $filiere->libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-2">
                    <label class="form-label small mb-1">Diplôme</label>
                    <select name="diplome" class="form-select filtre-auto">
                        <option value="">Tous</option>
                        @foreach (\App\Models\EtudiantParcours::DIPLOMES as $cle => $libelle)
                            <option value="{{ $cle }}" @selected(request('diplome') === $cle)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label small mb-1">Situation actuelle</label>
                    <select name="situation" class="form-select filtre-auto">
                        <option value="">Toutes</option>
                        @foreach (\App\Models\Etudiant::SITUATIONS as $cle => $libelle)
                            <option value="{{ $cle }}" @selected(request('situation') === $cle)>{{ $cle === 'emploi' ? 'En emploi (ou entrepreneur)' : $libelle }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="collapse {{ $plusDeFiltresOuvert ? 'show' : '' }}" id="plusDeFiltresEtudiants">
                <div class="row g-2 align-items-end mt-1">
                    <div class="col-sm-6 col-lg-2">
                        <label class="form-label small mb-1">Statut du parcours</label>
                        <select name="statut_parcours" class="form-select filtre-auto">
                            <option value="">Tous</option>
                            @foreach (\App\Models\EtudiantParcours::STATUTS as $cle => $libelle)
                                <option value="{{ $cle }}" @selected(request('statut_parcours') === $cle)>{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label class="form-label small mb-1">Sexe</label>
                        <select name="sexe" class="form-select filtre-auto">
                            <option value="">Tous</option>
                            <option value="F" @selected(request('sexe') === 'F')>Femmes</option>
                            <option value="M" @selected(request('sexe') === 'M')>Hommes</option>
                            <option value="inconnu" @selected(request('sexe') === 'inconnu')>Non renseigné</option>
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label class="form-label small mb-1">Année d'entrée</label>
                        <select name="annee_entree" class="form-select filtre-auto">
                            <option value="">Toutes</option>
                            @foreach ($anneesEntree as $annee)
                                <option value="{{ $annee }}" @selected((string) request('annee_entree') === (string) $annee)>{{ $annee }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label class="form-label small mb-1">Inscrit en (année acad.)</label>
                        <select name="annee_academique_id" class="form-select filtre-auto">
                            <option value="">Toutes</option>
                            @foreach ($anneesAcademiques as $annee)
                                <option value="{{ $annee->id }}" @selected(request('annee_academique_id') == $annee->id)>{{ $annee->libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label class="form-label small mb-1">Niveau (inscription)</label>
                        <select name="niveau_id" class="form-select filtre-auto">
                            <option value="">Tous</option>
                            @foreach ($niveaux as $niveau)
                                <option value="{{ $niveau->id }}" @selected(request('niveau_id') == $niveau->id)>{{ $niveau->libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label class="form-label small mb-1">Données à compléter</label>
                        <select name="a_completer" class="form-select filtre-auto">
                            <option value="">—</option>
                            @foreach (\App\Http\Controllers\EtudiantController::A_COMPLETER as $cle => $libelle)
                                <option value="{{ $cle }}" @selected(request('a_completer') === $cle)>{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            {{-- Résultat + filtres actifs --}}
            <div class="d-flex flex-wrap align-items-center gap-2 mt-3 pt-2 border-top">
                <span class="me-1">
                    <strong class="fs-5">{{ number_format($etudiants->total(), 0, ',', ' ') }}</strong>
                    dossier(s) {{ $filtresActifs->isNotEmpty() ? 'correspondent' : ($corbeille ? 'dans la corbeille' : 'au total') }}
                </span>
                @foreach ($filtresActifs as $cle => $libelle)
                    <a href="{{ route('gestion.etudiants.index', array_merge(request()->except([$cle, 'page']), $baseFiltres)) }}"
                       class="badge rounded-pill text-bg-primary text-decoration-none fw-normal py-2 px-3" title="Retirer ce filtre">
                        {{ $libelle }} <i class="bi bi-x-lg ms-1"></i>
                    </a>
                @endforeach
                @if ($filtresActifs->count() > 1)
                    <a href="{{ route('gestion.etudiants.index', $baseFiltres) }}" class="small">Tout effacer</a>
                @endif
                <button type="button" class="btn btn-sm btn-link ms-auto text-decoration-none" data-bs-toggle="collapse" data-bs-target="#plusDeFiltresEtudiants">
                    <i class="bi bi-sliders"></i> Plus de filtres
                </button>
                <noscript><button type="submit" class="btn btn-sm btn-primary">Filtrer</button></noscript>
            </div>
        </form>
    </div>
</div>

<script>
    // Les filtres à liste déroulante (Année académique, Niveau, Filière)
    // filtrent immédiatement au choix, sans attendre un clic sur "Filtrer" —
    // même comportement que les autres écrans dédiés.
    document.querySelectorAll('#formFiltresEtudiants .filtre-auto').forEach(function (select) {
        select.addEventListener('change', function () {
            document.getElementById('formFiltresEtudiants').submit();
        });
    });

    // La recherche texte filtre elle aussi automatiquement, mais avec un
    // court délai après la dernière frappe (600 ms) plutôt qu'à chaque
    // caractère : sinon chaque frappe déclencherait un aller-retour serveur.
    var champRechercheEtudiants = document.getElementById('rechercheFiltreEtudiants');
    if (champRechercheEtudiants) {
        var delaiRechercheEtudiants;
        champRechercheEtudiants.addEventListener('input', function () {
            clearTimeout(delaiRechercheEtudiants);
            delaiRechercheEtudiants = setTimeout(function () {
                document.getElementById('formFiltresEtudiants').submit();
            }, 600);
        });
        if (champRechercheEtudiants.value) {
            champRechercheEtudiants.focus();
            var fin = champRechercheEtudiants.value.length;
            champRechercheEtudiants.setSelectionRange(fin, fin);
        }
    }
</script>

@php
    // Deux droits désormais distincts (demande explicite du client) : voir
    // le commentaire équivalent dans champs-supplementaires/index.blade.php.
    $peutMettreCorbeille = \App\Support\ResourceAccess::can('etudiants', 'delete');
    $peutSupprimerDefinitivement = \App\Support\ResourceAccess::can('etudiants', 'delete_definitif');
    $peutModifierEtudiants = \App\Support\ResourceAccess::can('etudiants', 'edit');
    // Cases à cocher : toujours sur la liste (au moins l'export de la
    // sélection est possible) ; dans la corbeille, seulement avec un droit
    // de suppression (restaurer / supprimer définitivement).
    $peutSupprimerEtudiants = $corbeille ? ($peutMettreCorbeille || $peutSupprimerDefinitivement) : true;
@endphp

@if ($peutSupprimerEtudiants)
    {{-- Formulaire "porteur" de la sélection — les cases à cocher et les
         boutons de la barre s'y rattachent via l'attribut `form="..."`.
         Hors corbeille, il pointe vers actions-groupees AVEC les filtres en
         cours dans l'adresse (pour « tous les dossiers du filtre »). --}}
    <form id="formSelectionEtudiants" method="POST" class="d-none"
          action="{{ $corbeille ? '' : route('gestion.etudiants.actions-groupees', request()->except(['page', 'par_page', 'tri', 'direction'])) }}">
        @csrf
        <input type="hidden" name="tout_le_filtre" id="toutLeFiltreEtudiants" value="0">
    </form>

    <div id="barreActionsGroupeesEtudiants" class="alert alert-primary d-none flex-wrap align-items-center justify-content-between gap-2 mb-3 sticky-top shadow-sm" style="top: 70px; z-index: 5;">
        <div>
            <i class="bi bi-check2-square"></i>
            <strong id="compteurSelectionEtudiants">0</strong> dossier(s) sélectionné(s)
            @if (! $corbeille && $etudiants->total() > $etudiants->count())
                <span id="lienToutLeFiltre"> —
                    <a href="#" class="fw-semibold" data-tout-le-filtre="1">sélectionner les {{ number_format($etudiants->total(), 0, ',', ' ') }} dossiers {{ $filtresActifs->isNotEmpty() ? 'du filtre' : 'de la liste' }}</a>
                </span>
            @endif
            <a href="#" class="ms-2 small" id="annulerSelectionEtudiants">Annuler</a>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            @if (! $corbeille)
                <button type="submit" form="formSelectionEtudiants" name="action" value="exporter" class="btn btn-sm btn-outline-primary bg-white">
                    <i class="bi bi-file-earmark-excel"></i> Exporter
                </button>
                @if ($peutModifierEtudiants)
                    <div class="input-group input-group-sm w-auto">
                        <select name="nouvelle_situation" form="formSelectionEtudiants" class="form-select form-select-sm" aria-label="Nouvelle situation">
                            <option value="">Changer la situation…</option>
                            @foreach (\App\Models\Etudiant::SITUATIONS as $cle => $libelle)
                                <option value="{{ $cle }}">{{ $libelle }}</option>
                            @endforeach
                        </select>
                        <button type="submit" form="formSelectionEtudiants" name="action" value="situation" class="btn btn-outline-primary bg-white"
                                onclick="return confirm('Changer la situation des dossiers sélectionnés ?');">Appliquer</button>
                    </div>
                @endif
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionEtudiants" name="action" value="corbeille"
                            class="btn btn-sm btn-outline-danger bg-white"
                            onclick="return confirm('Mettre les dossiers sélectionnés à la corbeille ?');">
                        <i class="bi bi-trash3"></i> Corbeille
                    </button>
                @endif
            @else
                @if ($peutMettreCorbeille)
                    <button type="submit" form="formSelectionEtudiants" formaction="{{ route('gestion.etudiants.corbeille.restaurer-groupe') }}"
                            class="btn btn-sm btn-outline-success bg-white">
                        <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                    </button>
                @endif
                @if ($peutSupprimerDefinitivement)
                    <button type="submit" form="formSelectionEtudiants" formaction="{{ route('gestion.etudiants.corbeille.force-destroy-groupe') }}"
                            class="btn btn-sm btn-outline-danger bg-white"
                            onclick="return confirm('Supprimer définitivement les dossiers sélectionnés ? Cette action est irréversible.');">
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
                    @if ($peutSupprimerEtudiants)
                        <th style="width: 2rem;">
                            <input type="checkbox" class="form-check-input" id="selectionnerTousEtudiants" title="Tout sélectionner">
                        </th>
                    @endif
                    <x-th-triable cle="matricule" libelle="Matricule" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.etudiants.index" />
                    <x-th-triable cle="nom" libelle="Nom et prénoms" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.etudiants.index" />
                    <th>Parcours</th>
                    <th>Dernière inscription</th>
                    <th>Situation</th>
                    <x-th-triable cle="pieces_deposees" libelle="Pièces" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.etudiants.index" />
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($etudiants as $item)
                    @php $inscription = $item->inscriptionActuelle(); @endphp
                    <tr>
                        @if ($peutSupprimerEtudiants)
                            <td>
                                <input type="checkbox" class="form-check-input case-selection-etudiant"
                                       name="etudiants[]" value="{{ $item->id }}" form="formSelectionEtudiants">
                            </td>
                        @endif
                        <td class="text-nowrap"><span class="badge text-bg-light border font-monospace">{{ $item->matricule }}</span></td>
                        <td>
                            @if (! $corbeille)
                                <a href="{{ route('gestion.etudiants.show', $item->id) }}" class="fw-semibold text-decoration-none">
                                    {{ \Illuminate\Support\Str::upper($item->nom) }} {{ $item->prenoms }}
                                </a>
                            @else
                                <span class="fw-semibold">{{ \Illuminate\Support\Str::upper($item->nom) }} {{ $item->prenoms }}</span>
                            @endif
                            @php $sousLigne = collect([$item->sexeLibelle(), $item->annee_entree ? 'entrée '.$item->annee_entree : null, $item->telephone])->filter()->implode(' · '); @endphp
                            @if ($sousLigne)
                                <div class="small text-muted">{{ $sousLigne }}</div>
                            @endif
                        </td>
                        <td>
                            @forelse ($item->parcours->sortBy(fn ($p) => array_search($p->diplome, array_keys(\App\Models\EtudiantParcours::DIPLOMES))) as $parcours)
                                @php
                                    $couleurParcours = match ($parcours->statut) {
                                        \App\Models\EtudiantParcours::STATUT_ACHEVE => 'success',
                                        \App\Models\EtudiantParcours::STATUT_ABANDON => 'secondary',
                                        default => 'info',
                                    };
                                @endphp
                                <span class="badge bg-{{ $couleurParcours }}-subtle text-{{ $couleurParcours }}-emphasis border border-{{ $couleurParcours }}-subtle mb-1"
                                      title="{{ $parcours->statutLibelle() }}{{ $parcours->periode() !== '—' ? ' — '.$parcours->periode() : '' }}">
                                    {{ $parcours->libelle() }}
                                    <i class="bi {{ $parcours->statut === \App\Models\EtudiantParcours::STATUT_ACHEVE ? 'bi-check-lg' : ($parcours->statut === \App\Models\EtudiantParcours::STATUT_ABANDON ? 'bi-x' : 'bi-hourglass-split') }}"></i>
                                </span>
                            @empty
                                <span class="text-muted">—</span>
                            @endforelse
                        </td>
                        <td class="small">
                            @if ($inscription)
                                {{ $inscription->anneeAcademique?->libelle }}
                                <div class="text-muted">{{ $inscription->niveau?->libelle }} · {{ $inscription->filiere?->code ?? $inscription->filiere?->libelle }}</div>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td>
                            @if ($item->situationLibelle())
                                @php
                                    $couleurSituation = match ($item->situation_actuelle) {
                                        'emploi', 'entrepreneur' => 'success',
                                        'recherche' => 'warning',
                                        'etudes' => 'info',
                                        default => 'secondary',
                                    };
                                @endphp
                                <span class="badge text-bg-{{ $couleurSituation }}">{{ $item->situationLibelle() }}</span>
                                @if ($item->employeur_actuel)
                                    <div class="small text-muted text-truncate" style="max-width: 180px;" title="{{ $item->employeur_actuel }}">{{ $item->employeur_actuel }}</div>
                                @endif
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="text-muted small text-nowrap">
                            @php $deposees = $item->fichiers->whereNotNull('document_id')->count(); $totalPieces = $item->fichiers->count(); @endphp
                            <span class="{{ $totalPieces > 0 && $deposees === $totalPieces ? 'text-success' : '' }}">{{ $deposees }}/{{ $totalPieces }}</span>
                        </td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                @if (! $corbeille)
                                    <a href="{{ route('gestion.etudiants.show', $item->id) }}" class="btn btn-outline-secondary" title="Ouvrir">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                    @if (\App\Support\ResourceAccess::can('etudiants', 'edit'))
                                        <a href="{{ route('gestion.etudiants.edit', $item->id) }}" class="btn btn-outline-secondary" title="Modifier">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endif
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.etudiants.destroy', $item->id) }}" class="d-inline"
                                              onsubmit="return confirm('Mettre ce dossier étudiant à la corbeille ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Mettre à la corbeille">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    @if ($peutMettreCorbeille)
                                        <form method="POST" action="{{ route('gestion.etudiants.restore', $item->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success" title="Restaurer">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if ($peutSupprimerDefinitivement)
                                        <form method="POST" action="{{ route('gestion.etudiants.force-destroy', $item->id) }}" class="d-inline"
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
                        <td colspan="{{ $peutSupprimerEtudiants ? 8 : 7 }}">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-person-vcard fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    {{ $corbeille ? 'La corbeille est vide.' : 'Aucun dossier étudiant pour l\'instant.' }}
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Pied : nombre total de lignes, lignes par page, pages. --}}
    <style>
        /* Le compte est déjà affiché à gauche : on masque celui du gabarit de pagination. */
        .pied-liste-pages nav p.small.text-muted { display: none; }
        .pied-liste-pages .pagination { margin-bottom: 0; }
    </style>
    <div class="card-footer bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="small text-muted d-flex flex-wrap align-items-center gap-2">
            <span>
                @if ($etudiants->total() > 0)
                    {{ $etudiants->firstItem() }}–{{ $etudiants->lastItem() }} sur
                @endif
                <strong class="text-body">{{ number_format($etudiants->total(), 0, ',', ' ') }}</strong> dossier(s)
                @if (! $corbeille && $chiffres && $etudiants->total() !== $chiffres['total'])
                    (filtrés, sur {{ number_format($chiffres['total'], 0, ',', ' ') }} au total)
                @endif
            </span>
            <form method="GET" action="{{ route('gestion.etudiants.index') }}" class="d-flex align-items-center gap-1">
                @foreach (request()->except(['par_page', 'page']) as $cle => $valeur)
                    @if (is_scalar($valeur))
                        <input type="hidden" name="{{ $cle }}" value="{{ $valeur }}">
                    @endif
                @endforeach
                <label for="parPageEtudiants" class="text-nowrap">— afficher</label>
                <select id="parPageEtudiants" name="par_page" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                    @foreach ([10, 25, 50, 100] as $n)
                        <option value="{{ $n }}" @selected($parPage === $n)>{{ $n }}</option>
                    @endforeach
                </select>
                <span>par page</span>
            </form>
        </div>
        @if ($etudiants->hasPages())
            <div class="pied-liste-pages">{{ $etudiants->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
</div>
@endsection

@if ($peutSupprimerEtudiants)
    @section('scripts')
        <script>
            (function () {
                const casesLigne = document.querySelectorAll('.case-selection-etudiant');
                if (! casesLigne.length) return;

                const caseTout = document.getElementById('selectionnerTousEtudiants');
                const barre = document.getElementById('barreActionsGroupeesEtudiants');
                const compteur = document.getElementById('compteurSelectionEtudiants');
                const champToutLeFiltre = document.getElementById('toutLeFiltreEtudiants');
                const lienToutLeFiltre = document.querySelector('[data-tout-le-filtre]');
                const zoneLien = document.getElementById('lienToutLeFiltre');
                const totalFiltre = {{ $etudiants->total() }};
                let toutLeFiltre = false;

                function casesCochees() {
                    return Array.from(casesLigne).filter(function (c) { return c.checked; });
                }

                function actualiserBarre() {
                    const nombre = casesCochees().length;
                    const pageComplete = nombre > 0 && nombre === casesLigne.length;
                    if (! pageComplete) { toutLeFiltre = false; }
                    if (champToutLeFiltre) { champToutLeFiltre.value = toutLeFiltre ? '1' : '0'; }
                    barre.classList.toggle('d-none', nombre === 0);
                    barre.classList.toggle('d-flex', nombre > 0);
                    compteur.textContent = toutLeFiltre ? totalFiltre.toLocaleString('fr-FR') : nombre;
                    // Le lien « tous les dossiers du filtre » n'apparaît qu'une fois la page entière cochée.
                    if (zoneLien) { zoneLien.classList.toggle('d-none', ! pageComplete || toutLeFiltre); }
                    if (caseTout) {
                        caseTout.checked = pageComplete;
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

                if (lienToutLeFiltre) {
                    lienToutLeFiltre.addEventListener('click', function (e) {
                        e.preventDefault();
                        toutLeFiltre = true;
                        actualiserBarre();
                    });
                }

                document.getElementById('annulerSelectionEtudiants')?.addEventListener('click', function (e) {
                    e.preventDefault();
                    casesLigne.forEach(function (c) { c.checked = false; });
                    toutLeFiltre = false;
                    actualiserBarre();
                });

                actualiserBarre();
            })();
        </script>
    @endsection
@endif
