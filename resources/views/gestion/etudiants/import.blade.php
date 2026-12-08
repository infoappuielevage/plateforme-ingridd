@extends('layouts.gestion')

@section('title', 'Importer des dossiers étudiant')

{{--
    Écran d'import (réorganisé le 07/12/2026) : deux imports bien séparés,
    côte à côte, chacun avec ses étapes — « Inscriptions d'une année »
    (EtudiantController::import) et « Suivi complet » (identité, parcours,
    stages — SuiviEtudiantController::import, App\Support\Etudiants\ImportSuivi).
    Les rapports s'affichent tout en haut.
--}}

@push('styles')
<style>
    .ecran-import .carte-import { border: 0; border-radius: .9rem; height: 100%; }
    .ecran-import .carte-import .entete-import { display: flex; gap: .9rem; align-items: center; }
    .ecran-import .carte-import .icone-import { width: 48px; height: 48px; border-radius: .75rem; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0; }
    .ecran-import .etapes { list-style: none; padding: 0; margin: 0; counter-reset: etape; }
    .ecran-import .etapes > li { position: relative; padding-left: 2.4rem; margin-bottom: 1rem; counter-increment: etape; }
    .ecran-import .etapes > li::before {
        content: counter(etape); position: absolute; left: 0; top: 0; width: 1.7rem; height: 1.7rem; border-radius: 50%;
        background: var(--bs-primary); color: #fff; font-weight: 700; font-size: .85rem; display: flex; align-items: center; justify-content: center;
    }
    .ecran-import .colonnes-attendues { font-size: .8rem; }
    .ecran-import .colonnes-attendues .badge { font-weight: 500; }
</style>
@endpush

@section('content')
<div class="ecran-import">
    <div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-0">Importer des dossiers étudiants</h1>
            <p class="text-muted small mb-0">Choisissez l'import qui correspond à votre fichier Excel. Rien n'est jamais créé en double.</p>
        </div>
        <a href="{{ route('gestion.etudiants.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour à la liste
        </a>
    </div>

    {{-- Rapport de l'import du suivi : celui qui vient d'être fait, sinon le dernier. --}}
    @php $suivi = session('resultatImportSuivi') ?? \App\Http\Controllers\SuiviEtudiantController::dernierRapport(); @endphp
    @if ($suivi)
        @php
            $r = $suivi['resultat'];
            $chiffres = [
                    [$r['etudiants_crees'], 'dossiers créés', $r['etudiants_completes'].' complété(s)'],
                    [$r['parcours_crees'], 'parcours ajoutés', $r['parcours_completes'].' complété(s)'],
                    [$r['stages_crees'], 'stages ajoutés', null],
                    [$r['pv_rattaches'] + $r['attestations_rattachees'], 'PV / attestations rattachés', $r['pv_rattaches'].' PV · '.$r['attestations_rattachees'].' attest.'],
                ];
        @endphp
        <div id="rapport-suivi" class="alert alert-{{ empty($suivi['erreurs']) ? 'success' : 'warning' }} mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h2 class="h6 mb-0">
                    <i class="bi bi-clipboard-check"></i>
                    {{ session('resultatImportSuivi') ? 'Rapport de l\'import du suivi' : 'Dernier import du suivi' }}
                    @if (! empty($suivi['date']))
                        <span class="fw-normal small">— le {{ $suivi['date'] }}{{ ! empty($suivi['par']) ? ' par '.$suivi['par'] : '' }}</span>
                    @endif
                </h2>
                <a href="{{ route('gestion.etudiants.index') }}" class="btn btn-sm btn-light border">Voir les dossiers</a>
            </div>
            <div class="row g-2 text-center mb-2">
                @foreach ($chiffres as [$valeur, $libelle, $detail])
                    <div class="col-6 col-md-3">
                        <div class="bg-white bg-opacity-50 rounded py-2">
                            <div class="fs-4 fw-bold">{{ $valeur }}</div>
                            <div class="small">{{ $libelle }}</div>
                            @if ($detail)
                                <div class="small text-muted">{{ $detail }}</div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            @php $inchanges = ($r['etudiants_inchanges'] ?? 0) + ($r['parcours_inchanges'] ?? 0) + ($r['stages_inchanges'] ?? 0); @endphp
            @if ($inchanges > 0)
                <p class="mb-1 small">
                    <i class="bi bi-check2-all"></i>
                    Déjà présents dans la plateforme et déjà à jour (rien à changer) :
                    <strong>{{ $r['etudiants_inchanges'] ?? 0 }}</strong> dossier(s),
                    <strong>{{ $r['parcours_inchanges'] ?? 0 }}</strong> parcours,
                    <strong>{{ $r['stages_inchanges'] ?? 0 }}</strong> stage(s)
                    — normal si ce fichier a déjà été importé.
                </p>
            @endif
            @if (! empty($suivi['filieres_inconnues']))
                <p class="mb-1 small">
                    <i class="bi bi-exclamation-triangle"></i>
                    Filière(s) absente(s) du référentiel : <strong>{{ implode(', ', $suivi['filieres_inconnues']) }}</strong> —
                    parcours importés sans filière (code noté en observation). Créez-les dans Référentiels &gt; Filières si besoin.
                </p>
            @endif
            @if (! empty($suivi['erreurs']))
                <details {{ session('resultatImportSuivi') ? 'open' : '' }}>
                    <summary class="small fw-semibold">{{ count($suivi['erreurs']) }} ligne(s) ignorée(s) — voir le détail</summary>
                    <ul class="mb-0 small mt-1" style="max-height: 240px; overflow-y: auto;">
                        @foreach ($suivi['erreurs'] as $erreur)
                            <li>{{ $erreur }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    @endif

    {{-- Rapport de l'import des inscriptions. --}}
    @if (session('resultatImport'))
        @php $resultat = session('resultatImport'); @endphp
        <div class="alert alert-{{ empty($resultat['erreurs']) ? 'success' : 'warning' }} mb-3">
            <p class="mb-1">
                <i class="bi bi-clipboard-check"></i>
                <strong>{{ $resultat['crees'] }}</strong> dossier(s) créé(s),
                <strong>{{ $resultat['mis_a_jour'] }}</strong> mis à jour.
            </p>
            @if (! empty($resultat['erreurs']))
                <details open>
                    <summary class="small fw-semibold">{{ count($resultat['erreurs']) }} ligne(s) ignorée(s)</summary>
                    <ul class="mb-0 small">
                        @foreach ($resultat['erreurs'] as $erreur)
                            <li>{{ $erreur }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    @endif

    <div class="row g-3">
        {{-- 1. Inscriptions d'une année --}}
        <div class="col-lg-6">
            <div class="card shadow-sm carte-import">
                <div class="card-body p-4">
                    <div class="entete-import mb-3">
                        <div class="icone-import bg-info-subtle text-info-emphasis"><i class="bi bi-calendar-check"></i></div>
                        <div>
                            <h2 class="h5 mb-0">Inscriptions d'une année</h2>
                            <div class="text-muted small">Une ligne par étudiant inscrit : crée le dossier et son inscription.</div>
                        </div>
                    </div>

                    <div class="colonnes-attendues mb-3">
                        <span class="text-muted">Colonnes :</span>
                        @foreach (['Matricule', 'Nom', 'Prénoms', 'Année académique', 'Niveau', 'Filière'] as $colonne)
                            <span class="badge text-bg-light border">{{ $colonne }}</span>
                        @endforeach
                    </div>

                    <ol class="etapes">
                        <li>
                            <div class="fw-semibold">Télécharger le modèle</div>
                            <a href="{{ route('gestion.etudiants.import.modele') }}" class="btn btn-sm btn-outline-secondary mt-1">
                                <i class="bi bi-download"></i> Modèle « inscriptions »
                            </a>
                        </li>
                        <li>
                            <div class="fw-semibold">Le remplir</div>
                            <div class="small text-muted">Ou utilisez votre propre tableau : les colonnes sont reconnues par leur titre, dans n'importe quel ordre.</div>
                        </li>
                        <li>
                            <div class="fw-semibold mb-1">L'envoyer</div>
                            <form method="POST" action="{{ route('gestion.etudiants.import') }}" enctype="multipart/form-data"
                                  onsubmit="const b = this.querySelector('button[type=submit]'); b.disabled = true; b.innerHTML = '<span class=&quot;spinner-border spinner-border-sm me-1&quot;></span> Import en cours...';">
                                @csrf
                                <div class="input-group">
                                    <input type="file" name="fichier" class="form-control" accept=".xlsx,.xls,.ods" required>
                                    <button type="submit" class="btn btn-primary"><i class="bi bi-upload"></i> Importer</button>
                                </div>
                            </form>
                        </li>
                    </ol>

                    <p class="small text-muted mb-0">
                        <i class="bi bi-info-circle"></i>
                        Un matricule existant met à jour le nom/les prénoms et l'inscription de l'année indiquée. Une ligne
                        invalide (année, niveau ou filière inconnus...) est signalée et ignorée, sans bloquer les autres.
                    </p>
                </div>
            </div>
        </div>

        {{-- 2. Suivi complet --}}
        <div class="col-lg-6">
            <div id="suivi" class="card shadow-sm carte-import">
                <div class="card-body p-4">
                    <div class="entete-import mb-3">
                        <div class="icone-import bg-primary-subtle text-primary-emphasis"><i class="bi bi-signpost-split"></i></div>
                        <div>
                            <h2 class="h5 mb-0">Suivi complet des étudiants</h2>
                            <div class="text-muted small">Identité, parcours (BTS → Doctorat), stages et devenir — idéal pour l'historique.</div>
                        </div>
                    </div>

                    <div class="colonnes-attendues mb-3">
                        <span class="text-muted">Un classeur à 3 onglets :</span>
                        @foreach (['Etudiants', 'Parcours', 'Stages'] as $onglet)
                            <span class="badge text-bg-light border"><i class="bi bi-table"></i> {{ $onglet }}</span>
                        @endforeach
                        <span class="text-muted">reliés par le matricule.</span>
                    </div>

                    <ol class="etapes">
                        <li>
                            <div class="fw-semibold">Télécharger le modèle</div>
                            <a href="{{ route('gestion.etudiants.import-suivi.modele') }}" class="btn btn-sm btn-outline-secondary mt-1">
                                <i class="bi bi-download"></i> Modèle « suivi » (avec onglet Aide)
                            </a>
                        </li>
                        <li>
                            <div class="fw-semibold">Le remplir</div>
                            <div class="small text-muted">Un onglet « A corriger » ou « Lisez-moi » éventuel est ignoré.</div>
                        </li>
                        <li>
                            <div class="fw-semibold mb-1">L'envoyer</div>
                            <form method="POST" action="{{ route('gestion.etudiants.import-suivi.envoyer') }}" enctype="multipart/form-data"
                                  onsubmit="const b = this.querySelector('button[type=submit]'); b.disabled = true; b.innerHTML = '<span class=&quot;spinner-border spinner-border-sm me-1&quot;></span> Lecture du fichier...';">
                                @csrf
                                <div class="input-group">
                                    <input type="file" name="fichier" class="form-control" accept=".xlsx,.xls,.ods" required>
                                    <button type="submit" class="btn btn-primary"><i class="bi bi-eye"></i> Voir l'aperçu</button>
                                </div>
                            </form>
                            <div class="small text-muted mt-1">Rien n'est enregistré avant votre confirmation sur l'écran d'aperçu.</div>
                        </li>
                    </ol>

                    <p class="small text-muted mb-0">
                        <i class="bi bi-shield-check"></i>
                        Aucune information déjà saisie n'est remplacée : un dossier existant est seulement complété (nom et
                        prénoms jamais modifiés). Les PV et attestations sont ensuite rattachés quand c'est certain.
                        Vous pouvez relancer l'import sans risque.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
