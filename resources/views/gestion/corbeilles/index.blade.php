{{--
    Vue d'ensemble de toutes les corbeilles de l'application — demande
    explicite du client après discussion sur les insuffisances de la
    corbeille (voir le docblock de App\Support\CorbeillesGlobales). Chaque
    ligne reste filtrée par le droit "delete" de sa propre ressource (voir
    CorbeillesGlobales::elements()) : cet écran ne montre jamais plus que ce
    que l'utilisateur pourrait déjà voir en visitant chaque écran un par un.

    Variables attendues : $elements (voir CorbeillesGlobales::elements()),
    $total (voir CorbeillesGlobales::total()).

    Sélection groupée multi-écrans (demande explicite du client, voir le
    docblock de App\Http\Controllers\CorbeilleGlobaleController) : chaque
    case à cocher correspond à une LIGNE ENTIÈRE (= "tout ce qui est
    actuellement à la corbeille pour cet écran"), jamais à un élément
    individuel. Une ligne ne propose "Vider"/"Restaurer" groupé que si
    $element['peut_vider_groupe']/['peut_restaurer_groupe'] le permet (voir
    CorbeillesGlobales::action() pour les écrans où l'un des deux — ou les
    deux — n'existe pas encore côté contrôleur).
--}}
@extends('layouts.gestion')

@section('title', 'Corbeilles')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Corbeilles</h1>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge {{ $total > 0 ? 'text-bg-warning' : 'text-bg-success' }} fs-6">
            {{ $total }} élément{{ $total > 1 ? 's' : '' }} au total
        </span>
        <x-bouton-aide cible="aideCorbeilles" />
        <button type="button" class="btn btn-light btn-sm border" data-bs-toggle="collapse" data-bs-target="#reglagesCorbeilles">
            <i class="bi bi-gear"></i> Purge automatique :
            {{ $parametres->purge_corbeille_jours ? 'après '.$parametres->purge_corbeille_jours.' jours' : 'désactivée' }}
        </button>
    </div>
</div>

<div class="collapse {{ $errors->has('purge_corbeille_jours') ? 'show' : '' }} mb-3" id="reglagesCorbeilles" style="max-width: 760px;">
    @include('gestion.parametres._corbeille')
</div>

<x-aide-ecran id="aideCorbeilles">
    <p class="mb-0">Cette page rassemble ce qui se trouve à la corbeille de chaque écran. Cliquez sur une ligne pour ouvrir l'écran concerné en mode corbeille (restaurer ou supprimer définitivement un élément), ou cochez plusieurs écrans pour les vider ou les restaurer en une fois. La <strong>purge automatique</strong> (bouton en haut) supprime définitivement, chaque jour, ce qui est à la corbeille depuis plus longtemps que le délai choisi.</p>
</x-aide-ecran>

<form id="formSelectionCorbeilles" method="POST" action="{{ route('gestion.corbeilles.vider-selection') }}">
    @csrf
    <div id="zoneActionsGroupees" class="card shadow-sm mb-3 d-none">
        <div class="card-body d-flex flex-wrap align-items-center gap-2">
            <strong><span id="nombreSelectionnes">0</span> écran(s) sélectionné(s)</strong>
            <div class="ms-auto d-flex flex-wrap gap-2">
                <button type="button" id="btnRestaurerSelection" class="btn btn-outline-success btn-sm" disabled>
                    <i class="bi bi-arrow-counterclockwise"></i> Restaurer la sélection
                </button>
                <button type="button" id="btnViderSelection" class="btn btn-outline-danger btn-sm" disabled>
                    <i class="bi bi-trash3"></i> Vider la sélection (suppression définitive)
                </button>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 2.5rem;">
                            <input type="checkbox" class="form-check-input" id="toutCocher" aria-label="Tout sélectionner">
                        </th>
                        <th>Écran</th>
                        <th class="text-end">À la corbeille</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($elements as $element)
                        <tr class="{{ $element['compteur'] > 0 ? '' : 'text-muted' }}">
                            <td>
                                @if ($element['compteur'] > 0 && ($element['peut_vider_groupe'] || $element['peut_restaurer_groupe']))
                                    <input
                                        type="checkbox"
                                        class="form-check-input case-ecran"
                                        name="cles[]"
                                        value="{{ $element['cle'] }}"
                                        data-peut-vider="{{ $element['peut_vider_groupe'] ? '1' : '0' }}"
                                        data-peut-restaurer="{{ $element['peut_restaurer_groupe'] ? '1' : '0' }}"
                                        aria-label="Sélectionner {{ $element['libelle'] }}"
                                    >
                                @endif
                            </td>
                            <td>
                                <i class="bi {{ $element['icone'] }}"></i>
                                {{ $element['libelle'] }}
                                @if ($element['compteur'] > 0 && ! $element['peut_vider_groupe'] && ! $element['peut_restaurer_groupe'])
                                    <span class="badge text-bg-secondary ms-1" title="Aucune action groupée ni individuelle disponible pour cet écran pour le moment.">
                                        <i class="bi bi-exclamation-triangle"></i> action indisponible
                                    </span>
                                @elseif ($element['compteur'] > 0 && ! $element['peut_restaurer_groupe'])
                                    <span class="badge text-bg-light text-muted ms-1" title="Restauration groupée indisponible pour cet écran — ouvrez-le pour restaurer un par un.">
                                        restauration groupée indisponible
                                    </span>
                                @endif
                            </td>
                            <td class="text-end">
                                @if ($element['compteur'] > 0)
                                    <span class="badge text-bg-warning">{{ $element['compteur'] }}</span>
                                @else
                                    <span class="text-muted">0</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ $element['url'] }}" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-box-arrow-up-right"></i> Ouvrir
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <div class="empty-state text-center py-5">
                                    <i class="bi bi-trash3 fs-1 text-muted"></i>
                                    <p class="text-muted mb-0">Aucune corbeille accessible avec vos droits actuels.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</form>

{{--
    Formulaire caché séparé pour "Restaurer la sélection" : même liste de
    cases à cocher (name="cles[]"), mais une action différente
    (gestion.corbeilles.restaurer-selection) — on ne peut pas changer
    l'action d'un <form> déjà soumis une fois JS déclenché, donc deux
    formulaires distincts partagent les mêmes inputs via JS (voir
    @section('scripts') ci-dessous) plutôt qu'un seul formulaire dont on
    changerait l'action dynamiquement (plus fragile).
--}}
<form id="formRestaurerSelection" method="POST" action="{{ route('gestion.corbeilles.restaurer-selection') }}" class="d-none">
    @csrf
</form>
@endsection

@section('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var toutCocher = document.getElementById('toutCocher');
        var cases = Array.prototype.slice.call(document.querySelectorAll('.case-ecran'));
        var zoneActions = document.getElementById('zoneActionsGroupees');
        var nombreSelectionnes = document.getElementById('nombreSelectionnes');
        var btnVider = document.getElementById('btnViderSelection');
        var btnRestaurer = document.getElementById('btnRestaurerSelection');
        var formulaireVider = document.getElementById('formSelectionCorbeilles');
        var formulaireRestaurer = document.getElementById('formRestaurerSelection');

        function rafraichir() {
            var cochees = cases.filter(function (c) { return c.checked; });

            nombreSelectionnes.textContent = cochees.length;
            zoneActions.classList.toggle('d-none', cochees.length === 0);

            btnVider.disabled = cochees.length === 0 || ! cochees.some(function (c) { return c.dataset.peutVider === '1'; });
            btnRestaurer.disabled = cochees.length === 0 || ! cochees.some(function (c) { return c.dataset.peutRestaurer === '1'; });

            if (toutCocher) {
                toutCocher.checked = cases.length > 0 && cochees.length === cases.length;
                toutCocher.indeterminate = cochees.length > 0 && cochees.length < cases.length;
            }
        }

        cases.forEach(function (c) { c.addEventListener('change', rafraichir); });

        if (toutCocher) {
            toutCocher.addEventListener('change', function () {
                cases.forEach(function (c) { c.checked = toutCocher.checked; });
                rafraichir();
            });
        }

        btnVider.addEventListener('click', function () {
            var cochees = cases.filter(function (c) { return c.checked && c.dataset.peutVider === '1'; });

            if (cochees.length === 0) {
                return;
            }

            if (! confirm('Vider définitivement la corbeille de ' + cochees.length + ' écran(s) sélectionné(s) ? Cette action est IRRÉVERSIBLE.')) {
                return;
            }

            formulaireVider.action = @json(route('gestion.corbeilles.vider-selection'));
            formulaireVider.submit();
        });

        btnRestaurer.addEventListener('click', function () {
            var cochees = cases.filter(function (c) { return c.checked && c.dataset.peutRestaurer === '1'; });

            if (cochees.length === 0) {
                return;
            }

            if (! confirm('Restaurer tout le contenu de la corbeille de ' + cochees.length + ' écran(s) sélectionné(s) ?')) {
                return;
            }

            // Recopie les cases cochées (restaurables) dans le formulaire
            // dédié à "Restaurer la sélection" avant de le soumettre — voir
            // le commentaire Blade ci-dessus sur les deux formulaires.
            formulaireRestaurer.querySelectorAll('input[name="cles[]"]').forEach(function (input) { input.remove(); });

            cochees.forEach(function (c) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'cles[]';
                input.value = c.value;
                formulaireRestaurer.appendChild(input);
            });

            formulaireRestaurer.submit();
        });
    });
</script>
@endsection
