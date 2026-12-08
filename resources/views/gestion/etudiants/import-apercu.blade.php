@extends('layouts.gestion')

@section('title', "Aperçu de l'import du suivi")

{{--
    Aperçu de l'import du suivi (08/12/2026) — même principe que l'import
    de la bibliothèque : le fichier a été lu et l'import SIMULÉ (rien n'est
    encore enregistré), chaque ligne affiche ce qui va se passer. Voir
    SuiviEtudiantController::apercuImport() et ImportSuivi::simuler().
--}}

@php
    $lignes = collect($rapport['lignes'] ?? []);
    $r = $rapport['resultat'];
    $compte = fn (string $resultat, ?string $onglet = null) => $lignes->where('resultat', $resultat)->when($onglet, fn ($c) => $c->where('onglet', $onglet))->count();
    $avecRemarque = $lignes->whereNotNull('remarque')->count();
    $couleurs = ['nouveau' => 'success', 'complete' => 'primary', 'inchange' => 'secondary', 'erreur' => 'danger'];
    $tuiles = [
        ['nouveau', 'bi-plus-circle', 'Nouveaux', 'à créer'],
        ['complete', 'bi-pencil-square', 'Complétés', 'champs vides remplis'],
        ['inchange', 'bi-check2-all', 'Déjà à jour', 'rien à changer'],
        ['erreur', 'bi-exclamation-octagon', 'Erreurs', 'lignes ignorées'],
    ];
@endphp

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0"><i class="bi bi-file-earmark-spreadsheet"></i> Aperçu de l'import du suivi</h1>
        <p class="text-muted small mb-0">
            Fichier : <strong class="text-white">{{ $nomFichier }}</strong> — <strong class="text-white">rien n'est encore enregistré.</strong>
        </p>
    </div>
</div>

<div class="row g-3 mb-3">
    @foreach ($tuiles as [$resultat, $icone, $titre, $sousTitre])
        <div class="col-6 col-xl-3">
            <a href="#" class="card shadow-sm h-100 text-decoration-none text-reset border-0" data-filtre-resultat="{{ $resultat }}">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="fs-2 fw-bold lh-1 text-{{ $couleurs[$resultat] }}">{{ number_format($compte($resultat), 0, ',', ' ') }}</div>
                            <div class="fw-semibold">{{ $titre }}</div>
                            <div class="small text-muted">{{ $sousTitre }}</div>
                        </div>
                        <i class="bi {{ $icone }} fs-2 text-{{ $couleurs[$resultat] }} opacity-50"></i>
                    </div>
                    <div class="small text-muted mt-2">
                        @foreach (['Etudiants' => 'dossiers', 'Parcours' => 'parcours', 'Stages' => 'stages'] as $onglet => $mot)
                            <span class="me-2">{{ $compte($resultat, $onglet) }} {{ $mot }}</span>
                        @endforeach
                    </div>
                </div>
            </a>
        </div>
    @endforeach
</div>

<div class="d-flex flex-wrap gap-2 mb-3 small">
    <span class="badge text-bg-light border py-2 px-3 fw-normal">
        <i class="bi bi-link-45deg"></i> Après l'import : <strong>{{ $r['pv_rattaches'] }}</strong> PV et <strong>{{ $r['attestations_rattachees'] }}</strong> attestation(s) seront rattachés aux dossiers
    </span>
    @if ($avecRemarque)
        <span class="badge text-bg-warning py-2 px-3 fw-normal"><i class="bi bi-exclamation-triangle"></i> {{ $avecRemarque }} ligne(s) avec avertissement (importées quand même)</span>
    @endif
    @if (! empty($rapport['filieres_inconnues']))
        <span class="badge text-bg-warning py-2 px-3 fw-normal">
            Filières absentes du référentiel : <strong>{{ implode(', ', $rapport['filieres_inconnues']) }}</strong> — créez-les dans Référentiels &gt; Filières puis renvoyez le fichier pour les rattacher
        </span>
    @endif
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <form method="POST" action="{{ route('gestion.etudiants.import-suivi.confirmer', $jeton) }}"
          onsubmit="const b = this.querySelector('button'); b.disabled = true; b.innerHTML = '<span class=&quot;spinner-border spinner-border-sm me-1&quot;></span> Import en cours, ne fermez pas la page...';">
        @csrf
        <button type="submit" class="btn btn-success btn-lg">
            <i class="bi bi-check2-circle"></i> Confirmer l'import ({{ number_format($lignes->where('resultat', '!=', 'erreur')->count(), 0, ',', ' ') }} ligne(s))
        </button>
    </form>
    <form method="POST" action="{{ route('gestion.etudiants.import-suivi.annuler', $jeton) }}">
        @csrf
        <button type="submit" class="btn btn-outline-secondary btn-lg">Annuler</button>
    </form>
</div>

<div class="card shadow-sm">
    <div class="card-body pb-2">
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <div class="input-group" style="max-width: 360px;">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="text" class="form-control" id="rechercheApercu" placeholder="Rechercher (matricule, nom, détail)...">
            </div>
            <div class="btn-group btn-group-sm" role="group" aria-label="Onglet">
                @foreach (['' => 'Tous', 'Etudiants' => 'Dossiers', 'Parcours' => 'Parcours', 'Stages' => 'Stages'] as $valeur => $libelle)
                    <button type="button" class="btn btn-outline-primary {{ $valeur === '' ? 'active' : '' }}" data-filtre-onglet="{{ $valeur }}">{{ $libelle }}</button>
                @endforeach
            </div>
            <div class="btn-group btn-group-sm" role="group" aria-label="Résultat">
                <button type="button" class="btn btn-outline-secondary active" data-filtre-resultat="">Tous</button>
                @foreach (\App\Support\Etudiants\ImportSuivi::RESULTATS as $cle => $libelle)
                    <button type="button" class="btn btn-outline-{{ $couleurs[$cle] }}" data-filtre-resultat="{{ $cle }}">{{ $libelle }}</button>
                @endforeach
            </div>
            <span class="small text-muted ms-auto"><strong id="compteurApercu">{{ $lignes->count() }}</strong> ligne(s) affichée(s)</span>
        </div>
    </div>
    <div class="table-responsive" style="max-height: 640px;">
        <table class="table table-sm table-hover align-middle mb-0" id="tableauApercu">
            <thead>
                <tr>
                    <th>Onglet</th>
                    <th>Ligne</th>
                    <th>Résultat</th>
                    <th>Matricule</th>
                    <th>Étudiant</th>
                    <th>Ce qui sera fait</th>
                    <th>Remarques</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($lignes as $ligne)
                    <tr data-onglet="{{ $ligne['onglet'] }}" data-resultat="{{ $ligne['resultat'] }}">
                        <td class="small">{{ $ligne['onglet'] === 'Etudiants' ? 'Dossiers' : $ligne['onglet'] }}</td>
                        <td class="small text-muted">{{ $ligne['ligne'] }}</td>
                        <td><span class="badge text-bg-{{ $couleurs[$ligne['resultat']] }}">{{ \App\Support\Etudiants\ImportSuivi::RESULTATS[$ligne['resultat']] }}</span></td>
                        <td class="font-monospace small text-nowrap">{{ $ligne['matricule'] ?: '—' }}</td>
                        <td class="fw-semibold">{{ $ligne['nom'] ?: '—' }}</td>
                        <td class="small">{{ $ligne['detail'] }}</td>
                        <td class="small text-warning-emphasis">
                            @if ($ligne['remarque'])
                                <i class="bi bi-exclamation-circle"></i> {{ $ligne['remarque'] }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">Aucune ligne lue : vérifiez que le classeur contient les onglets « Etudiants », « Parcours » et « Stages ».</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
    (function () {
        const lignes = Array.from(document.querySelectorAll('#tableauApercu tbody tr[data-onglet]'));
        const recherche = document.getElementById('rechercheApercu');
        const compteur = document.getElementById('compteurApercu');
        let onglet = '', resultat = '';

        function appliquer() {
            const terme = (recherche.value || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
            let visibles = 0;
            lignes.forEach(function (tr) {
                const texte = tr.textContent.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
                const ok = (! onglet || tr.dataset.onglet === onglet) && (! resultat || tr.dataset.resultat === resultat) && (! terme || texte.includes(terme));
                tr.classList.toggle('d-none', ! ok);
                if (ok) visibles++;
            });
            compteur.textContent = visibles.toLocaleString('fr-FR');
        }

        function activer(selecteur, valeur) {
            document.querySelectorAll('.btn-group [' + selecteur + ']').forEach(function (b) {
                b.classList.toggle('active', b.getAttribute(selecteur) === valeur);
            });
        }

        document.querySelectorAll('[data-filtre-onglet]').forEach(function (b) {
            b.addEventListener('click', function () { onglet = b.dataset.filtreOnglet; activer('data-filtre-onglet', onglet); appliquer(); });
        });
        document.querySelectorAll('[data-filtre-resultat]').forEach(function (b) {
            b.addEventListener('click', function (e) {
                e.preventDefault();
                resultat = b.dataset.filtreResultat;
                activer('data-filtre-resultat', resultat);
                appliquer();
                if (b.tagName === 'A') document.getElementById('tableauApercu').scrollIntoView({ behavior: 'smooth' });
            });
        });
        let delai;
        recherche.addEventListener('input', function () { clearTimeout(delai); delai = setTimeout(appliquer, 200); });
    })();
</script>
@endsection
