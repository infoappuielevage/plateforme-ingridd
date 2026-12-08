@extends('layouts.gestion')

@section('title', "Aperçu de l'import des PV de soutenance")

{{--
    Aperçu de l'import des PV de soutenance (08/12/2026) — même principe
    que l'import du suivi des étudiants : le fichier a été lu et l'import
    SIMULÉ (rien n'est encore enregistré) ; chaque ligne affiche ce qui va
    se passer. Voir PvSoutenanceController::apercuImport().
--}}

@php
    $lignes = collect($rapport['lignes'] ?? []);
    $couleurs = ['nouveau' => 'success', 'mis_a_jour' => 'primary', 'inchange' => 'secondary', 'erreur' => 'danger'];
    $libelles = ['nouveau' => 'Nouveau', 'mis_a_jour' => 'Mis à jour', 'inchange' => 'Inchangé', 'erreur' => 'Erreur'];
    $tuiles = [
        ['nouveau', 'bi-plus-circle', 'Nouveaux PV', 'seront créés'],
        ['mis_a_jour', 'bi-pencil-square', 'Mis à jour', 'PV déjà connus, modifiés'],
        ['inchange', 'bi-check2-all', 'Déjà à jour', 'rien ne change'],
        ['erreur', 'bi-exclamation-octagon', 'Erreurs', 'lignes refusées'],
    ];
    $aImporter = $lignes->whereIn('resultat', ['nouveau', 'mis_a_jour'])->count();
    $niveaux = $lignes->pluck('niveau')->filter()->unique()->values();
@endphp

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0"><i class="bi bi-file-earmark-spreadsheet"></i> Aperçu de l'import des PV</h1>
        <p class="small mb-0 opacity-75">
            Fichier : <strong>{{ $nomFichier }}</strong> — <strong>rien n'est encore enregistré.</strong>
        </p>
    </div>
</div>

<div class="row g-3 mb-3">
    @foreach ($tuiles as [$resultat, $icone, $titre, $sousTitre])
        <div class="col-6 col-xl-3">
            <a href="#" class="card shadow-sm h-100 text-decoration-none text-reset border-0" data-filtre-resultat="{{ $resultat }}">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="fs-2 fw-bold lh-1 text-{{ $couleurs[$resultat] }}">{{ number_format($lignes->where('resultat', $resultat)->count(), 0, ',', ' ') }}</div>
                        <div class="fw-semibold">{{ $titre }}</div>
                        <div class="small text-muted">{{ $sousTitre }}</div>
                    </div>
                    <i class="bi {{ $icone }} fs-2 text-{{ $couleurs[$resultat] }} opacity-50"></i>
                </div>
            </a>
        </div>
    @endforeach
</div>

@if (($rapport['rattaches'] ?? 0) > 0 || $lignes->where('resultat', 'erreur')->isNotEmpty())
    <div class="d-flex flex-wrap gap-2 mb-3 small">
        @if (($rapport['rattaches'] ?? 0) > 0)
            <span class="badge text-bg-light border py-2 px-3 fw-normal">
                <i class="bi bi-link-45deg"></i> Après l'import : <strong>{{ $rapport['rattaches'] }}</strong> PV seront rattachés au dossier de l'étudiant
            </span>
        @endif
        @if ($lignes->where('resultat', 'erreur')->isNotEmpty())
            <span class="badge text-bg-warning py-2 px-3 fw-normal">
                <i class="bi bi-exclamation-triangle"></i> Les lignes en erreur seront ignorées : corrigez-les dans le fichier et renvoyez-le, ou importez le reste maintenant
            </span>
        @endif
    </div>
@endif

<div class="d-flex flex-wrap gap-2 mb-3">
    <form method="POST" action="{{ route('gestion.pv-soutenances.import.confirmer', $jeton) }}"
          onsubmit="const b = this.querySelector('button'); b.disabled = true; b.innerHTML = '<span class=&quot;spinner-border spinner-border-sm me-1&quot;></span> Import en cours, ne fermez pas la page...';">
        @csrf
        <button type="submit" class="btn btn-success btn-lg" @disabled($aImporter === 0)>
            <i class="bi bi-check2-circle"></i> Confirmer l'import ({{ number_format($aImporter, 0, ',', ' ') }} PV)
        </button>
    </form>
    <form method="POST" action="{{ route('gestion.pv-soutenances.import.annuler', $jeton) }}">
        @csrf
        <button type="submit" class="btn btn-outline-secondary btn-lg">Annuler</button>
    </form>
</div>

<div class="card shadow-sm">
    <div class="card-body pb-2">
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <div class="input-group" style="max-width: 360px;">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="text" class="form-control" id="rechercheApercu" placeholder="Rechercher (N° PV, nom, détail)...">
            </div>
            @if ($niveaux->count() > 1)
                <div class="btn-group btn-group-sm" role="group" aria-label="Niveau">
                    <button type="button" class="btn btn-outline-primary active" data-filtre-niveau="">Tous</button>
                    @foreach ($niveaux as $niveau)
                        <button type="button" class="btn btn-outline-primary" data-filtre-niveau="{{ $niveau }}">{{ $niveau }}</button>
                    @endforeach
                </div>
            @endif
            <div class="btn-group btn-group-sm" role="group" aria-label="Résultat">
                <button type="button" class="btn btn-outline-secondary active" data-filtre-resultat="">Tous</button>
                @foreach ($libelles as $cle => $libelle)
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
                    <th>Ligne</th>
                    <th>Résultat</th>
                    <th>N° PV</th>
                    <th>Étudiant</th>
                    <th>Niveau</th>
                    <th>Ce qui sera fait</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($lignes as $ligne)
                    <tr data-niveau="{{ $ligne['niveau'] }}" data-resultat="{{ $ligne['resultat'] }}">
                        <td class="small text-muted">{{ $ligne['ligne'] }}</td>
                        <td><span class="badge text-bg-{{ $couleurs[$ligne['resultat']] }}">{{ $libelles[$ligne['resultat']] }}</span></td>
                        <td class="font-monospace small text-nowrap">{{ $ligne['numero_pv'] ?: '—' }}</td>
                        <td class="fw-semibold">{{ $ligne['nom'] ?: '—' }}</td>
                        <td class="small">{{ $ligne['niveau'] ?: '—' }}</td>
                        <td class="small {{ $ligne['resultat'] === 'erreur' ? 'text-danger' : '' }}">{{ $ligne['detail'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">Aucune ligne lue : vérifiez que le fichier contient bien les colonnes du modèle.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
    (function () {
        const lignes = Array.from(document.querySelectorAll('#tableauApercu tbody tr[data-resultat]'));
        const recherche = document.getElementById('rechercheApercu');
        const compteur = document.getElementById('compteurApercu');
        let niveau = '', resultat = '';
        const sansAccent = (t) => (t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

        function appliquer() {
            const terme = sansAccent(recherche.value);
            let visibles = 0;
            lignes.forEach(function (tr) {
                const ok = (! niveau || tr.dataset.niveau === niveau) && (! resultat || tr.dataset.resultat === resultat) && (! terme || sansAccent(tr.textContent).includes(terme));
                tr.classList.toggle('d-none', ! ok);
                if (ok) visibles++;
            });
            compteur.textContent = visibles.toLocaleString('fr-FR');
        }

        function activer(attribut, valeur) {
            document.querySelectorAll('.btn-group [' + attribut + ']').forEach(function (b) {
                b.classList.toggle('active', b.getAttribute(attribut) === valeur);
            });
        }

        document.querySelectorAll('[data-filtre-niveau]').forEach(function (b) {
            b.addEventListener('click', function () { niveau = b.dataset.filtreNiveau; activer('data-filtre-niveau', niveau); appliquer(); });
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
