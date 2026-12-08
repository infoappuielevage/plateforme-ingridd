@extends('layouts.gestion')

@section('title', $etudiant->nomComplet())

{{--
    Fiche de l'étudiant — réorganisée le 07/12/2026 pour se repérer au
    premier coup d'œil : en-tête (identité, situation, contacts), chiffres
    clés, puis onglets (Parcours & stages / Inscriptions / Pièces /
    Soutenances & attestations). L'onglet ouvert est retenu (adresse
    #parcours, #inscriptions, #pieces, #soutenances, et mémorisé pour
    revenir au même onglet après un ajout ou un dépôt de fichier).
--}}

@push('styles')
<style>
    .fiche-etudiant .avatar-etudiant {
        width: 64px; height: 64px; border-radius: 50%; flex-shrink: 0;
        display: flex; align-items: center; justify-content: center;
        background: rgba(255, 255, 255, .16); border: 2px solid rgba(255, 255, 255, .45);
        color: #fff; font-size: 1.4rem; font-weight: 700; letter-spacing: .5px;
    }
    .fiche-etudiant .badge-entete { background: rgba(255, 255, 255, .16); color: #fff; font-weight: 500; border: 1px solid rgba(255, 255, 255, .3); }
    .fiche-etudiant .infos-entete { color: rgba(255, 255, 255, .85); font-size: .875rem; }
    .fiche-etudiant .infos-entete i { opacity: .75; }
    .fiche-etudiant .tuile-chiffre { border: 0; border-radius: .75rem; text-decoration: none; color: inherit; display: block; height: 100%; transition: transform .15s, box-shadow .15s; }
    .fiche-etudiant .tuile-chiffre:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(18, 58, 94, .12) !important; }
    .fiche-etudiant .tuile-chiffre .valeur { font-size: 1.6rem; font-weight: 700; line-height: 1.1; }
    .fiche-etudiant .tuile-chiffre .icone { width: 40px; height: 40px; border-radius: .6rem; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
    .fiche-etudiant .onglets-fiche .nav-link { font-weight: 600; }
    .fiche-etudiant .onglets-fiche .badge { font-weight: 600; }
</style>
@endpush

@section('content')
@php
    $peutModifier = \App\Support\ResourceAccess::can('etudiants', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('etudiants', 'delete');
    // Années déjà utilisées par une inscription de cet étudiant — exclues du
    // formulaire d'ajout (une seule inscription par année, voir le docblock
    // de la migration etudiant_inscriptions).
    $anneesDisponibles = $anneesAcademiques->whereNotIn('id', $inscriptions->pluck('annee_academique_id'));

    $initiales = \Illuminate\Support\Str::upper(mb_substr(trim((string) $etudiant->prenoms), 0, 1).mb_substr(trim((string) $etudiant->nom), 0, 1));
    $inscriptionActuelle = $inscriptions->first();
    $dernierParcours = $etudiant->parcours->first();
    $parcoursAcheves = $etudiant->parcours->where('statut', \App\Models\EtudiantParcours::STATUT_ACHEVE)->count();
    $piecesTotal = $etudiant->fichiers->count();
    $piecesDeposees = $etudiant->fichiers->whereNotNull('document_id')->count();
    $nbSoutenances = $etudiant->pvSoutenances->count() + $etudiant->attestations->count();
    $couleurSituation = match ($etudiant->situation_actuelle) {
        'emploi', 'entrepreneur' => 'success',
        'recherche' => 'warning',
        'etudes' => 'info',
        default => 'secondary',
    };
    $contacts = collect([
        ['bi-telephone', collect([$etudiant->telephone, $etudiant->telephone_secondaire])->filter()->implode(' / ')],
        ['bi-envelope', $etudiant->email],
        ['bi-cake2', $etudiant->date_naissance ? 'Né(e) le '.$etudiant->date_naissance->format('d/m/Y').($etudiant->lieu_naissance ? ' à '.$etudiant->lieu_naissance : '') : ($etudiant->lieu_naissance ? 'Né(e) à '.$etudiant->lieu_naissance : null)],
        ['bi-flag', $etudiant->nationalite],
        ['bi-box-arrow-in-right', $etudiant->annee_entree || $etudiant->statut_entree ? 'Entré(e) à INGRIDD'.($etudiant->annee_entree ? ' en '.$etudiant->annee_entree : '').($etudiant->statutEntreeLibelle() ? ' ('.\Illuminate\Support\Str::lower($etudiant->statutEntreeLibelle()).')' : '') : null],
        ['bi-book', $etudiant->matricule_bibliotheque ? 'Bibliothèque n° '.$etudiant->matricule_bibliotheque : null],
    ])->filter(fn ($info) => filled($info[1]));
    // [onglet ouvert au clic, icône, couleur, valeur, libellé, détail]
    $tuiles = [
            ['parcours', 'bi-signpost-split', 'primary', $etudiant->parcours->count(), 'Parcours', $parcoursAcheves.' achevé(s)'],
            ['inscriptions', 'bi-calendar-check', 'info', $inscriptions->count(), 'Inscriptions', $inscriptionActuelle ? 'dernière : '.$inscriptionActuelle->anneeAcademique?->libelle : 'aucune'],
            ['parcours', 'bi-briefcase', 'success', $etudiant->stages->count(), 'Stages', $etudiant->stages->first()?->structure ?? '—'],
            ['pieces', 'bi-folder2-open', $piecesTotal > 0 && $piecesDeposees === $piecesTotal ? 'success' : 'warning', $piecesDeposees.'/'.$piecesTotal, 'Pièces déposées', $piecesTotal - $piecesDeposees > 0 ? ($piecesTotal - $piecesDeposees).' manquante(s)' : 'complet'],
            ['soutenances', 'bi-mortarboard', 'secondary', $nbSoutenances, 'Soutenances & attestations', $etudiant->pvSoutenances->count().' PV · '.$etudiant->attestations->count().' attestation(s)'],
        ];
    // [onglet, icône, libellé, compteur]
    $onglets = [
            ['parcours', 'bi-signpost-split', 'Parcours & stages', $etudiant->parcours->count() + $etudiant->stages->count()],
            ['inscriptions', 'bi-calendar-check', 'Inscriptions', $inscriptions->count()],
            ['pieces', 'bi-folder2-open', 'Pièces du dossier', $piecesDeposees.'/'.$piecesTotal],
            ['soutenances', 'bi-mortarboard', 'Soutenances & attestations', $nbSoutenances],
        ];
@endphp

<div class="fiche-etudiant">
    {{-- En-tête : qui est-ce, où en est-il, comment le joindre. --}}
    <div class="page-header-hero mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="avatar-etudiant">{{ $initiales }}</div>
                <div>
                    <h1 class="h3 mb-1">{{ \Illuminate\Support\Str::upper($etudiant->nom) }} {{ $etudiant->prenoms }}</h1>
                    <div class="d-flex flex-wrap gap-1 align-items-center">
                        <span class="badge badge-entete"><i class="bi bi-person-badge"></i> {{ $etudiant->matricule }}</span>
                        @if ($etudiant->sexeLibelle())
                            <span class="badge badge-entete">{{ $etudiant->sexeLibelle() }}</span>
                        @endif
                        @if ($inscriptionActuelle)
                            <span class="badge badge-entete"><i class="bi bi-calendar-check"></i> {{ $inscriptionActuelle->anneeAcademique?->libelle }} · {{ $inscriptionActuelle->niveau?->libelle }} · {{ $inscriptionActuelle->filiere?->code ?? $inscriptionActuelle->filiere?->libelle }}</span>
                        @elseif ($dernierParcours)
                            <span class="badge badge-entete"><i class="bi bi-signpost-split"></i> {{ $dernierParcours->libelle() }} — {{ \Illuminate\Support\Str::lower($dernierParcours->statutLibelle()) }}</span>
                        @endif
                        @if ($etudiant->situationLibelle())
                            <span class="badge text-bg-{{ $couleurSituation }}" title="Situation{{ $etudiant->situation_mise_a_jour_le ? ' au '.$etudiant->situation_mise_a_jour_le->format('d/m/Y') : '' }}">
                                <i class="bi bi-briefcase"></i> {{ $etudiant->situationLibelle() }}{{ $etudiant->employeur_actuel ? ' — '.$etudiant->employeur_actuel : '' }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if ($peutModifier)
                    <a href="{{ route('gestion.etudiants.edit', $etudiant->id) }}" class="btn btn-primary">
                        <i class="bi bi-pencil"></i> Modifier la fiche
                    </a>
                @endif
                <div class="dropdown">
                    <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                        <i class="bi bi-download"></i> Télécharger
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="{{ route('gestion.etudiants.pdf', $etudiant->id) }}"><i class="bi bi-file-earmark-pdf"></i> Fiche du dossier (PDF)</a></li>
                        <li><a class="dropdown-item" href="{{ route('gestion.etudiants.zip', $etudiant->id) }}"><i class="bi bi-file-earmark-zip"></i> Dossier complet avec les pièces (ZIP)</a></li>
                    </ul>
                </div>
                <a href="{{ route('gestion.etudiants.index') }}" class="btn btn-outline-secondary" title="Retour à la liste">
                    <i class="bi bi-arrow-left"></i>
                </a>
            </div>
        </div>
        @if ($contacts->isNotEmpty())
            <div class="infos-entete d-flex flex-wrap gap-3 mt-3 pt-3 border-top" style="border-color: rgba(255,255,255,.2) !important;">
                @foreach ($contacts as [$icone, $texte])
                    <span><i class="bi {{ $icone }}"></i> {{ $texte }}</span>
                @endforeach
            </div>
        @elseif ($peutModifier)
            <div class="infos-entete mt-3 pt-3 border-top" style="border-color: rgba(255,255,255,.2) !important;">
                <i class="bi bi-info-circle"></i> Contacts et identité à compléter via « Modifier la fiche ».
            </div>
        @endif
    </div>

    {{-- Chiffres clés : un clic ouvre l'onglet correspondant. --}}
    <div class="row g-3 mb-3">
        @foreach ($tuiles as [$onglet, $icone, $couleur, $valeur, $libelle, $detail])
            <div class="col-6 col-md-4 col-xl">
                <a href="#{{ $onglet }}" class="card shadow-sm tuile-chiffre" data-ouvrir-onglet="{{ $onglet }}">
                    <div class="card-body d-flex align-items-center gap-3 py-3">
                        <div class="icone bg-{{ $couleur }}-subtle text-{{ $couleur }}-emphasis"><i class="bi {{ $icone }}"></i></div>
                        <div class="min-w-0">
                            <div class="valeur">{{ $valeur }}</div>
                            <div class="small fw-semibold">{{ $libelle }}</div>
                            <div class="small text-muted text-truncate" style="max-width: 160px;">{{ $detail }}</div>
                        </div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    {{-- Onglets --}}
    <ul class="nav nav-tabs onglets-fiche mb-3" role="tablist">
        @foreach ($onglets as $i => [$onglet, $icone, $libelle, $compte])
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link {{ $i === 0 ? 'active' : '' }}" id="onglet-{{ $onglet }}" data-bs-toggle="tab" data-bs-target="#panneau-{{ $onglet }}" role="tab">
                    <i class="bi {{ $icone }}"></i> {{ $libelle }}
                    <span class="badge rounded-pill text-bg-light border ms-1">{{ $compte }}</span>
                </button>
            </li>
        @endforeach
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="panneau-parcours" role="tabpanel">
            @include('gestion.etudiants._suivi')
        </div>

        <div class="tab-pane fade" id="panneau-inscriptions" role="tabpanel">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-calendar-check"></i> Inscriptions par année académique</span>
                    @if ($peutModifier && $anneesDisponibles->isNotEmpty())
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#ajouterInscription">
                            <i class="bi bi-plus-lg"></i> Ajouter une inscription
                        </button>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Année académique</th>
                                <th>Niveau</th>
                                <th>Filière</th>
                                @if ($peutModifier || $peutSupprimer)
                                    <th class="text-end">Actions</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($inscriptions as $inscription)
                                @include('gestion.etudiants._inscription', ['inscription' => $inscription, 'etudiant' => $etudiant, 'niveaux' => $niveaux, 'filieres' => $filieres, 'peutModifier' => $peutModifier, 'peutSupprimer' => $peutSupprimer])
                            @empty
                                <tr>
                                    <td colspan="4" class="text-muted small py-3">Aucune inscription pour l'instant.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($peutModifier)
                    <div class="card-footer bg-transparent collapse {{ $inscriptions->isEmpty() ? 'show' : '' }}" id="ajouterInscription">
                        @if ($anneesDisponibles->isNotEmpty())
                            <form method="POST" action="{{ route('gestion.etudiants.inscriptions.store', $etudiant->id) }}" class="row g-2 align-items-end">
                                @csrf
                                <div class="col-md-4">
                                    <label class="form-label small">Année académique</label>
                                    <select name="annee_academique_id" class="form-select form-select-sm" required>
                                        <option value="">— Choisir —</option>
                                        @foreach ($anneesDisponibles as $annee)
                                            <option value="{{ $annee->id }}">{{ $annee->libelle }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small">Niveau</label>
                                    <select name="niveau_id" class="form-select form-select-sm" required>
                                        <option value="">— Choisir —</option>
                                        @foreach ($niveaux as $niveau)
                                            <option value="{{ $niveau->id }}">{{ $niveau->libelle }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small">Filière</label>
                                    <select name="filiere_id" class="form-select form-select-sm" required>
                                        <option value="">— Choisir —</option>
                                        @foreach ($filieres as $filiere)
                                            <option value="{{ $filiere->id }}">{{ $filiere->libelle }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-sm btn-primary w-100">
                                        <i class="bi bi-plus-lg"></i> Ajouter
                                    </button>
                                </div>
                            </form>
                        @else
                            <p class="text-muted small mb-0">Toutes les années académiques actives ont déjà une inscription pour cet étudiant.</p>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        <div class="tab-pane fade" id="panneau-pieces" role="tabpanel">
            @php
                /**
                 * Une case = soit un lien de téléchargement + bouton "Retirer" si un
                 * fichier est déjà déposé, soit un petit formulaire d'upload sinon —
                 * voir gestion/etudiants/_fichier.blade.php (liste fixe pilotée par
                 * Référentiels > Types de pièces, voir App\Models\TypePieceEtudiant).
                 */
            @endphp

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-transparent"><i class="bi bi-person-vcard"></i> Pièces d'identité</div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 30%;">Pièce</th>
                                <th>Fichier</th>
                                <th style="width: 220px;">Verrouillage</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($piecesIdentite as $fichier)
                                <tr>
                                    <td style="width: 30%;">{{ $fichier->libelle() }}</td>
                                    <td>
                                        @include('gestion.etudiants._fichier', ['fichier' => $fichier, 'etudiant' => $etudiant, 'peutModifier' => $peutModifier, 'peutSupprimer' => $peutSupprimer])
                                    </td>
                                    <td>
                                        @include('gestion.partials._verrou_document', ['document' => $fichier->document])
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-muted small py-3">Aucun type de pièce d'identité configuré — voir Référentiels &gt; Types de pièces (dossier étudiant).</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($peutModifier)
                    <div class="card-footer bg-transparent">
                        <div class="form-text mb-0">Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</div>
                    </div>
                @endif
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-transparent"><i class="bi bi-calendar3"></i> Pièces par année académique</div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 30%;">Pièce</th>
                                <th>Fichier</th>
                                <th style="width: 220px;">Verrouillage</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($inscriptions as $inscription)
                                @continue ($piecesParAnnee->get($inscription->id, collect())->isEmpty())
                                <tr class="table-light">
                                    <td colspan="3">
                                        <strong>{{ $inscription->anneeAcademique->libelle }}</strong>
                                        <span class="text-muted">— {{ $inscription->niveau->libelle }} — {{ $inscription->filiere->libelle }}</span>
                                    </td>
                                </tr>
                                @foreach ($piecesParAnnee->get($inscription->id) as $fichier)
                                    <tr>
                                        <td style="width: 30%; padding-left: 2rem;">{{ $fichier->libelle() }}</td>
                                        <td>
                                            @include('gestion.etudiants._fichier', ['fichier' => $fichier, 'etudiant' => $etudiant, 'peutModifier' => $peutModifier, 'peutSupprimer' => $peutSupprimer])
                                        </td>
                                        <td>
                                            @include('gestion.partials._verrou_document', ['document' => $fichier->document])
                                        </td>
                                    </tr>
                                @endforeach
                            @empty
                                <tr>
                                    <td colspan="3" class="text-muted small py-3">Aucune inscription pour l'instant.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="panneau-soutenances" role="tabpanel">
            @include('gestion.etudiants._soutenances')
        </div>
    </div>
</div>

<script>
    // Onglet ouvert : celui de l'adresse (#parcours, #inscriptions,
    // #pieces, #soutenances — #suivi = parcours), sinon le dernier ouvert
    // sur CETTE fiche (retour au même endroit après un ajout ou un dépôt).
    document.addEventListener('DOMContentLoaded', function () {
        const cle = 'fiche-etudiant-onglet-{{ $etudiant->id }}';
        const ouvrir = function (nom) {
            const bouton = document.getElementById('onglet-' + nom);
            if (bouton && window.bootstrap) { bootstrap.Tab.getOrCreateInstance(bouton).show(); }
        };
        let depart = (location.hash || '').replace('#', '');
        if (depart === 'suivi') { depart = 'parcours'; }
        if (! document.getElementById('onglet-' + depart)) {
            try { depart = sessionStorage.getItem(cle) || ''; } catch (e) { depart = ''; }
        }
        if (depart) { ouvrir(depart); }
        document.querySelectorAll('.onglets-fiche [data-bs-toggle="tab"]').forEach(function (bouton) {
            bouton.addEventListener('shown.bs.tab', function () {
                const nom = bouton.id.replace('onglet-', '');
                try { sessionStorage.setItem(cle, nom); } catch (e) {}
                history.replaceState(null, '', '#' + nom);
            });
        });
        document.querySelectorAll('[data-ouvrir-onglet]').forEach(function (lien) {
            lien.addEventListener('click', function (e) {
                e.preventDefault();
                ouvrir(lien.dataset.ouvrirOnglet);
                document.querySelector('.onglets-fiche').scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });
    });
</script>
@endsection
