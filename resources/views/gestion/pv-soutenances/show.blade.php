@extends('layouts.gestion')

@section('title', 'PV de soutenance — '.$pvSoutenance->nomComplet())

{{--
    Fiche d'un PV de soutenance — réorganisée le 08/12/2026 pour se repérer
    au premier coup d'œil (même présentation que la fiche étudiant) :
    en-tête (identité, niveau, filière, décision), chiffres clés (moyenne,
    mention, documents, retraits), le mémoire et le jury, puis des onglets
    Documents / Retrait du diplôme / Retrait de l'attestation de succès.
    L'onglet ouvert est retenu (adresse #documents, #diplome, #attestation)
    pour revenir au même endroit après un dépôt de fichier.
--}}

@push('styles')
<style>
    .fiche-pv .avatar-pv {
        width: 68px; height: 68px; border-radius: 50%; flex-shrink: 0; object-fit: cover;
        display: flex; align-items: center; justify-content: center;
        background: rgba(255, 255, 255, .16); border: 2px solid rgba(255, 255, 255, .45);
        color: #fff; font-size: 1.4rem; font-weight: 700; letter-spacing: .5px;
    }
    .fiche-pv .badge-entete { background: rgba(255, 255, 255, .16); color: #fff; font-weight: 500; border: 1px solid rgba(255, 255, 255, .3); }
    .fiche-pv .infos-entete { color: rgba(255, 255, 255, .85); font-size: .875rem; }
    .fiche-pv .infos-entete i { opacity: .75; }
    .fiche-pv .infos-entete a { color: #fff; }
    .fiche-pv .tuile-chiffre { border: 0; border-radius: .75rem; text-decoration: none; color: inherit; display: block; height: 100%; transition: transform .15s, box-shadow .15s; }
    a.tuile-chiffre:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(18, 58, 94, .12) !important; }
    .fiche-pv .tuile-chiffre .valeur { font-size: 1.5rem; font-weight: 700; line-height: 1.1; }
    .fiche-pv .tuile-chiffre .icone { width: 40px; height: 40px; border-radius: .6rem; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
    .fiche-pv .theme-memoire { border-left: 4px solid var(--ingridd-accent, #f0a04b); background: rgba(var(--bs-primary-rgb), .05); border-radius: .5rem; padding: .9rem 1.1rem; font-size: 1.02rem; }
    .fiche-pv .jury-item { padding: .6rem .8rem; border-radius: .5rem; background: var(--bs-tertiary-bg); height: 100%; }
    .fiche-pv .jury-item .etiquette { font-size: .75rem; text-transform: uppercase; letter-spacing: .4px; color: var(--bs-secondary-color); }
    .fiche-pv .onglets-pv .nav-link { font-weight: 600; }
    .fiche-pv .min-w-0 { min-width: 0; }
</style>
@endpush

@section('content')
@php
    $peutModifier = \App\Support\ResourceAccess::can('pv_soutenances', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('pv_soutenances', 'delete');

    $initiales = \Illuminate\Support\Str::upper(mb_substr(trim((string) $pvSoutenance->prenoms), 0, 1).mb_substr(trim((string) $pvSoutenance->nom), 0, 1));
    $admis = $pvSoutenance->decision_jury === \App\Models\PvSoutenance::DECISION_ADMIS;
    $moyenne = (float) $pvSoutenance->moyenne;
    $couleurMoyenne = $moyenne >= 16 ? 'success' : ($moyenne >= 14 ? 'primary' : ($moyenne >= 10 ? 'warning' : 'danger'));
    $tousFichiers = $fixes->concat($supplementaires);
    $deposes = $tousFichiers->whereNotNull('document_id')->count();
    $total = $tousFichiers->count();
    $diplomeRetire = $pvSoutenance->estDiplomeRetire();
    $attestationRetiree = $pvSoutenance->estAttestationSuccesRetiree();

    $infos = collect([
        ['bi-calendar-event', $pvSoutenance->date_soutenance ? 'Soutenu le '.$pvSoutenance->date_soutenance->format('d/m/Y') : null],
        ['bi-cake2', $pvSoutenance->date_naissance ? 'Né(e) le '.$pvSoutenance->date_naissance->format('d/m/Y').($pvSoutenance->lieu_naissance ? ' à '.$pvSoutenance->lieu_naissance : '') : null],
        ['bi-flag', $pvSoutenance->nationalite],
        ['bi-telephone', $pvSoutenance->contact_etudiant],
    ])->filter(fn ($info) => filled($info[1]));

    // [onglet ouvert au clic (ou null), icône, couleur, valeur, libellé, détail]
    $tuiles = [
        [null, 'bi-123', $couleurMoyenne, number_format($moyenne, 2, ',', ' ').'/20', 'Moyenne', $pvSoutenance->mentionLibelle() ? 'mention '.$pvSoutenance->mentionLibelle() : '—'],
        [null, $admis ? 'bi-patch-check' : 'bi-x-octagon', $admis ? 'success' : 'danger', $pvSoutenance->decisionLibelle(), 'Décision du jury', $pvSoutenance->date_soutenance?->format('d/m/Y') ?? '—'],
        ['documents', 'bi-folder2-open', $total > 0 && $deposes === $total ? 'success' : 'warning', $deposes.'/'.$total, 'Documents déposés', $total - $deposes > 0 ? ($total - $deposes).' manquant(s)' : 'complet'],
        ['diplome', 'bi-mortarboard', $diplomeRetire ? 'success' : 'secondary', $diplomeRetire ? 'Retiré' : 'Non retiré', 'Diplôme', $diplomeRetire ? 'le '.$pvSoutenance->diplome_date_retrait?->format('d/m/Y') : 'à remettre'],
        ['attestation', 'bi-award', $attestationRetiree ? 'success' : 'secondary', $attestationRetiree ? 'Retirée' : 'Non retirée', 'Attestation de succès', $attestationRetiree ? 'le '.$pvSoutenance->attestation_succes_date_retrait?->format('d/m/Y') : 'à remettre'],
    ];

    $jury = [
        ['bi-person-workspace', 'Président du jury', $pvSoutenance->president_jury],
        ['bi-person-video3', 'Directeur de mémoire', $pvSoutenance->directeur_memoire],
        ['bi-person-lines-fill', 'Rapporteur', $pvSoutenance->rapporteur],
        ['bi-person-badge', 'Maître de stage', $pvSoutenance->maitre_stage],
        ['bi-building', 'Structure de stage', $pvSoutenance->structure_stage],
    ];

    $erreursDiplome = $errors->has('diplome_retirant') || $errors->has('diplome_nom_retirant') || $errors->has('diplome_date_retrait');
    $erreursAttestation = $errors->has('attestation_succes_retirant') || $errors->has('attestation_succes_nom_retirant') || $errors->has('attestation_succes_date_retrait');
    $ongletForce = $erreursDiplome ? 'diplome' : ($erreursAttestation ? 'attestation' : null);
@endphp

<div class="fiche-pv">
    {{-- En-tête : qui, quel diplôme, quelle décision. --}}
    <div class="page-header-hero mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div class="d-flex align-items-center gap-3">
                @if ($pvSoutenance->photo)
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($pvSoutenance->photo) }}" alt="Photo de {{ $pvSoutenance->nomComplet() }}" class="avatar-pv">
                @else
                    <div class="avatar-pv">{{ $initiales }}</div>
                @endif
                <div>
                    <h1 class="h3 mb-1">{{ \Illuminate\Support\Str::upper($pvSoutenance->nom) }} {{ $pvSoutenance->prenoms }}</h1>
                    <div class="d-flex flex-wrap gap-1 align-items-center">
                        <span class="badge {{ $pvSoutenance->niveauBadgeClasse() }}">{{ $pvSoutenance->niveauLibelle() }}</span>
                        <span class="badge badge-entete" title="{{ $pvSoutenance->filiere?->libelle }}"><i class="bi bi-diagram-3"></i> {{ $pvSoutenance->filiere?->libelle }}</span>
                        <span class="badge badge-entete"><i class="bi bi-hash"></i> PV {{ $pvSoutenance->numero_pv }}</span>
                        <span class="badge badge-entete"><i class="bi bi-journal-bookmark"></i> Registre n° {{ $pvSoutenance->numero_ordre_registre }}</span>
                        <span class="badge {{ $admis ? 'text-bg-success' : 'text-bg-danger' }}">{{ $pvSoutenance->decisionLibelle() }}</span>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if ($peutModifier)
                    <a href="{{ route('gestion.pv-soutenances.edit', $pvSoutenance->id) }}" class="btn btn-primary">
                        <i class="bi bi-pencil"></i> Modifier
                    </a>
                @endif
                {{-- PDF récapitulatif — voir PvSoutenanceController::telechargerPdf(). --}}
                <a href="{{ route('gestion.pv-soutenances.pdf', $pvSoutenance->id) }}" class="btn btn-outline-light">
                    <i class="bi bi-file-earmark-pdf"></i> Télécharger PDF
                </a>
                <a href="{{ route('gestion.pv-soutenances.index') }}" class="btn btn-outline-light" title="Retour à la liste">
                    <i class="bi bi-arrow-left"></i>
                </a>
            </div>
        </div>
        <div class="infos-entete d-flex flex-wrap gap-3 mt-3 pt-3 border-top" style="border-color: rgba(255,255,255,.2) !important;">
            @foreach ($infos as [$icone, $texte])
                <span><i class="bi {{ $icone }}"></i> {{ $texte }}</span>
            @endforeach
            @if ($pvSoutenance->sessionSoutenance)
                <span><i class="bi bi-calendar2-range"></i> <a href="{{ route('gestion.sessions-soutenance.show', $pvSoutenance->sessionSoutenance) }}">{{ $pvSoutenance->sessionSoutenance->libelleAffiche() }}</a></span>
            @endif
            @if ($pvSoutenance->etudiant_id && \App\Support\ResourceAccess::can('etudiants', 'view'))
                <span><i class="bi bi-person-vcard"></i> <a href="{{ route('gestion.etudiants.show', $pvSoutenance->etudiant_id) }}">Voir le dossier de l'étudiant</a></span>
            @elseif (\App\Support\ResourceAccess::can('etudiants', 'view'))
                <span><i class="bi bi-person-vcard"></i> Pas encore rattaché à un dossier étudiant</span>
            @endif
        </div>
    </div>

    {{-- Chiffres clés : un clic ouvre l'onglet correspondant. --}}
    <div class="row g-3 mb-3">
        @foreach ($tuiles as [$onglet, $icone, $couleur, $valeur, $libelle, $detail])
            <div class="col-6 col-md-4 col-xl">
                @if ($onglet)
                    <a href="#{{ $onglet }}" class="card shadow-sm tuile-chiffre" data-ouvrir-onglet="{{ $onglet }}">
                @else
                    <div class="card shadow-sm tuile-chiffre">
                @endif
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="icone bg-{{ $couleur }}-subtle text-{{ $couleur }}-emphasis"><i class="bi {{ $icone }}"></i></div>
                        <div class="min-w-0">
                            <div class="valeur text-{{ $couleur }}-emphasis">{{ $valeur }}</div>
                            <div class="small fw-semibold">{{ $libelle }}</div>
                            <div class="small text-muted text-truncate">{{ $detail }}</div>
                        </div>
                    </div>
                @if ($onglet)
                    </a>
                @else
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    {{-- Le mémoire et le jury. --}}
    <div class="card shadow-sm mb-3">
        <div class="card-header header-primary d-flex align-items-center gap-2">
            <i class="bi bi-journal-text"></i> Mémoire et jury
        </div>
        <div class="card-body">
            <div class="theme-memoire mb-3">
                <div class="small text-muted mb-1"><i class="bi bi-quote"></i> Thème</div>
                <div class="fw-semibold">{{ $pvSoutenance->theme }}</div>
            </div>
            <div class="row g-2">
                @foreach ($jury as [$icone, $libelle, $valeur])
                    <div class="col-sm-6 col-lg">
                        <div class="jury-item">
                            <div class="etiquette"><i class="bi {{ $icone }}"></i> {{ $libelle }}</div>
                            <div class="{{ $valeur ? 'fw-semibold' : 'text-muted' }}">{{ $valeur ?: '—' }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Onglets : documents et retraits. --}}
    <ul class="nav nav-tabs onglets-pv" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#onglet-documents" data-onglet="documents" type="button" role="tab">
                <i class="bi bi-folder2-open"></i> Documents <span class="badge {{ $total > 0 && $deposes === $total ? 'text-bg-success' : 'text-bg-warning' }} ms-1">{{ $deposes }}/{{ $total }}</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#onglet-diplome" data-onglet="diplome" type="button" role="tab">
                <i class="bi bi-mortarboard"></i> Retrait du diplôme
                <i class="bi {{ $diplomeRetire ? 'bi-check-circle-fill text-success' : 'bi-circle text-muted' }} ms-1"></i>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#onglet-attestation" data-onglet="attestation" type="button" role="tab">
                <i class="bi bi-award"></i> Retrait de l'attestation de succès
                <i class="bi {{ $attestationRetiree ? 'bi-check-circle-fill text-success' : 'bi-circle text-muted' }} ms-1"></i>
            </button>
        </li>
    </ul>

    <div class="tab-content card shadow-sm border-top-0 rounded-top-0 mb-3">
        {{-- Documents : cases fixes, puis champs supplémentaires
             (Référentiels > Champs supplémentaires) s'il y en a. --}}
        <div class="tab-pane fade" id="onglet-documents" role="tabpanel">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 40%;">Pièce</th>
                            <th>Fichier</th>
                            <th style="width: 220px;">Verrouillage</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($fixes as $fichier)
                            <tr>
                                <td>
                                    <i class="bi {{ $fichier->document_id ? 'bi-check-circle-fill text-success' : 'bi-circle text-muted' }} me-1"></i>
                                    {{ $fichier->libelle() }}
                                </td>
                                <td>
                                    @include('gestion.pv-soutenances._case', ['fichier' => $fichier, 'peutModifier' => $peutModifier, 'peutSupprimer' => $peutSupprimer, 'pvSoutenance' => $pvSoutenance])
                                </td>
                                <td>
                                    @include('gestion.partials._verrou_document', ['document' => $fichier->document])
                                </td>
                            </tr>
                        @endforeach
                        @if ($supplementaires->isNotEmpty())
                            <tr class="table-light">
                                <td colspan="3" class="small fw-semibold text-muted"><i class="bi bi-file-earmark-plus"></i> Documents supplémentaires</td>
                            </tr>
                            @foreach ($supplementaires as $fichier)
                                <tr>
                                    <td>
                                        <i class="bi {{ $fichier->document_id ? 'bi-check-circle-fill text-success' : 'bi-circle text-muted' }} me-1"></i>
                                        {{ $fichier->libelle() }}
                                    </td>
                                    <td>
                                        @include('gestion.pv-soutenances._case', ['fichier' => $fichier, 'peutModifier' => $peutModifier, 'peutSupprimer' => $peutSupprimer, 'pvSoutenance' => $pvSoutenance])
                                    </td>
                                    <td>
                                        @include('gestion.partials._verrou_document', ['document' => $fichier->document])
                                    </td>
                                </tr>
                            @endforeach
                        @endif
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Retrait PHYSIQUE du diplôme — qui est venu le chercher (l'étudiant
             ou une autre personne, avec son nom) et à quelle date. Voir le
             docblock d'App\Models\PvSoutenance. --}}
        <div class="tab-pane fade" id="onglet-diplome" role="tabpanel">
            <div class="card-body">
        @if ($pvSoutenance->estDiplomeRetire())
            <div class="row g-3 align-items-start">
                <div class="col-md-3">
                    <div class="text-muted small">Statut</div>
                    <div><span class="badge text-bg-success">Retiré</span></div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Retiré par</div>
                    <div>{{ $pvSoutenance->diplomeRetirantLibelle() }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Date de retrait</div>
                    <div>{{ $pvSoutenance->diplome_date_retrait?->format('d/m/Y') }}</div>
                </div>
                {{-- Contact/champ libre/fichier — demande explicite du
                     client ("renseigner le contact de celui qui est venu
                     prendre... un champ (libellé à renseigner)... une
                     option pour importer le fichier (ex. procuration)"). --}}
                <div class="col-md-2">
                    <div class="text-muted small">Contact</div>
                    <div>{{ $pvSoutenance->diplome_contact_retirant ?: '—' }}</div>
                </div>
                @if ($pvSoutenance->diplome_champ_libre_libelle)
                    <div class="col-md-12">
                        <div class="text-muted small">{{ $pvSoutenance->diplome_champ_libre_libelle }}</div>
                        <div>{{ $pvSoutenance->diplome_champ_libre_valeur }}</div>
                    </div>
                @endif
                <div class="col-md-12">
                    <div class="text-muted small">Pièce jointe</div>
                    @if ($pvSoutenance->diplome_retrait_document_id)
                        <a href="{{ route('documents.telecharger', $pvSoutenance->diplome_retrait_document_id) }}" class="text-decoration-none">
                            <i class="bi bi-file-earmark-text"></i> {{ $pvSoutenance->diplomeRetraitDocument->nom_original }}
                        </a>
                    @else
                        <span class="text-muted">Aucune.</span>
                    @endif
                </div>
                <div class="col-md-12">
                    <span class="text-muted small">
                        Enregistré par {{ $pvSoutenance->diplomeRetraitEnregistrePar?->name ?? '—' }}
                        le {{ $pvSoutenance->diplome_retrait_enregistre_le?->format('d/m/Y à H:i') }}
                    </span>
                </div>
            </div>
            @if ($peutModifier)
                <div class="d-flex gap-2 mt-3">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#formRetraitDiplome">
                        <i class="bi bi-pencil"></i> Corriger
                    </button>
                    <form method="POST" action="{{ route('gestion.pv-soutenances.retrait-diplome.destroy', $pvSoutenance->id) }}"
                          onsubmit="return confirm('Annuler le retrait de ce diplôme ?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-arrow-counterclockwise"></i> Annuler le retrait
                        </button>
                    </form>
                </div>
            @endif
        @else
            <span class="badge text-bg-warning">Non retiré</span>
            @if ($peutModifier)
                <button type="button" class="btn btn-sm btn-primary ms-2" data-bs-toggle="collapse" data-bs-target="#formRetraitDiplome">
                    <i class="bi bi-check2-circle"></i> Enregistrer le retrait
                </button>
            @endif
        @endif

        @if ($peutModifier)
            <div class="collapse {{ $errors->has('diplome_retirant') || $errors->has('diplome_nom_retirant') || $errors->has('diplome_date_retrait') ? 'show' : '' }} mt-3" id="formRetraitDiplome">
                <form method="POST" action="{{ route('gestion.pv-soutenances.retrait-diplome.store', $pvSoutenance->id) }}" enctype="multipart/form-data" class="row g-3 border-top pt-3">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label">Qui est venu le chercher <span class="text-danger">*</span></label>
                        <select name="diplome_retirant" id="diplome_retirant" class="form-select" required>
                            <option value="">— Choisir —</option>
                            @foreach (\App\Models\PvSoutenance::RETIRANTS as $valeur => $libelle)
                                <option value="{{ $valeur }}" @selected(old('diplome_retirant', $pvSoutenance->diplome_retirant) === $valeur)>{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4" id="groupe-nom-retirant">
                        <label class="form-label">Préciser (nom) <span class="text-danger">*</span></label>
                        <input type="text" name="diplome_nom_retirant" class="form-control" maxlength="150"
                               value="{{ old('diplome_nom_retirant', $pvSoutenance->diplome_nom_retirant) }}">
                    </div>
                    <div class="col-md-4" id="groupe-contact-retirant">
                        <label class="form-label">Contact</label>
                        <input type="text" name="diplome_contact_retirant" class="form-control" maxlength="30"
                               value="{{ old('diplome_contact_retirant', $pvSoutenance->diplome_contact_retirant) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date de retrait <span class="text-danger">*</span></label>
                        {{-- min = date de soutenance (on ne retire pas un diplôme avant la
                             soutenance), max = aujourd'hui — demande explicite du client,
                             incohérence signalée sur les champs date/année. --}}
                        <input type="date" name="diplome_date_retrait" class="form-control"
                               min="{{ $pvSoutenance->date_soutenance?->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}"
                               value="{{ old('diplome_date_retrait', $pvSoutenance->diplome_date_retrait?->format('Y-m-d')) }}" required>
                    </div>
                    {{-- Champ libre (libellé ET valeur saisis par
                         l'utilisateur) — demande explicite du client, voir
                         le docblock d'App\Models\PvSoutenance. --}}
                    <div class="col-md-4">
                        <label class="form-label">Champ libre — libellé</label>
                        <input type="text" name="diplome_champ_libre_libelle" class="form-control" maxlength="150"
                               placeholder="Ex. Pièce d'identité présentée"
                               value="{{ old('diplome_champ_libre_libelle', $pvSoutenance->diplome_champ_libre_libelle) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Champ libre — valeur</label>
                        <input type="text" name="diplome_champ_libre_valeur" class="form-control" maxlength="500"
                               value="{{ old('diplome_champ_libre_valeur', $pvSoutenance->diplome_champ_libre_valeur) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Fichier joint (ex. procuration)</label>
                        <input type="file" name="fichier_retrait" class="form-control">
                        @if ($pvSoutenance->diplome_retrait_document_id)
                            <div class="form-text">Laissez vide pour garder le fichier déjà déposé.</div>
                        @endif
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                    </div>
                </form>
            </div>
            <script>
                (function () {
                    const select = document.getElementById('diplome_retirant');
                    const groupeNom = document.getElementById('groupe-nom-retirant');
                    const groupeContact = document.getElementById('groupe-contact-retirant');
                    if (!select || !groupeNom) return;

                    function actualiser() {
                        const affiche = select.value === '{{ \App\Models\PvSoutenance::RETIRANT_AUTRE }}' ? '' : 'none';
                        groupeNom.style.display = affiche;
                        if (groupeContact) groupeContact.style.display = affiche;
                    }

                    select.addEventListener('change', actualiser);
                    actualiser();
                })();
            </script>
        @endif
            </div>
        </div>

        {{-- Retrait PHYSIQUE de l'attestation de succès — même principe que
             le diplôme, sur ses propres colonnes attestation_succes_*. --}}
        <div class="tab-pane fade" id="onglet-attestation" role="tabpanel">
            <div class="card-body">
        @if ($pvSoutenance->estAttestationSuccesRetiree())
            <div class="row g-3 align-items-start">
                <div class="col-md-3">
                    <div class="text-muted small">Statut</div>
                    <div><span class="badge text-bg-success">Retirée</span></div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Retirée par</div>
                    <div>{{ $pvSoutenance->attestationSuccesRetirantLibelle() }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Date de retrait</div>
                    <div>{{ $pvSoutenance->attestation_succes_date_retrait?->format('d/m/Y') }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-muted small">Contact</div>
                    <div>{{ $pvSoutenance->attestation_succes_contact_retirant ?: '—' }}</div>
                </div>
                @if ($pvSoutenance->attestation_succes_champ_libre_libelle)
                    <div class="col-md-12">
                        <div class="text-muted small">{{ $pvSoutenance->attestation_succes_champ_libre_libelle }}</div>
                        <div>{{ $pvSoutenance->attestation_succes_champ_libre_valeur }}</div>
                    </div>
                @endif
                <div class="col-md-12">
                    <div class="text-muted small">Pièce jointe</div>
                    @if ($pvSoutenance->attestation_succes_retrait_document_id)
                        <a href="{{ route('documents.telecharger', $pvSoutenance->attestation_succes_retrait_document_id) }}" class="text-decoration-none">
                            <i class="bi bi-file-earmark-text"></i> {{ $pvSoutenance->attestationSuccesRetraitDocument->nom_original }}
                        </a>
                    @else
                        <span class="text-muted">Aucune.</span>
                    @endif
                </div>
                <div class="col-md-12">
                    <span class="text-muted small">
                        Enregistré par {{ $pvSoutenance->attestationSuccesRetraitEnregistrePar?->name ?? '—' }}
                        le {{ $pvSoutenance->attestation_succes_retrait_enregistre_le?->format('d/m/Y à H:i') }}
                    </span>
                </div>
            </div>
            @if ($peutModifier)
                <div class="d-flex gap-2 mt-3">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#formRetraitAttestationSucces">
                        <i class="bi bi-pencil"></i> Corriger
                    </button>
                    <form method="POST" action="{{ route('gestion.pv-soutenances.retrait-attestation-succes.destroy', $pvSoutenance->id) }}"
                          onsubmit="return confirm('Annuler le retrait de cette attestation de succès ?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-arrow-counterclockwise"></i> Annuler le retrait
                        </button>
                    </form>
                </div>
            @endif
        @else
            <span class="badge text-bg-warning">Non retirée</span>
            @if ($peutModifier)
                <button type="button" class="btn btn-sm btn-primary ms-2" data-bs-toggle="collapse" data-bs-target="#formRetraitAttestationSucces">
                    <i class="bi bi-check2-circle"></i> Enregistrer le retrait
                </button>
            @endif
        @endif

        @if ($peutModifier)
            <div class="collapse {{ $errors->has('attestation_succes_retirant') || $errors->has('attestation_succes_nom_retirant') || $errors->has('attestation_succes_date_retrait') ? 'show' : '' }} mt-3" id="formRetraitAttestationSucces">
                <form method="POST" action="{{ route('gestion.pv-soutenances.retrait-attestation-succes.store', $pvSoutenance->id) }}" enctype="multipart/form-data" class="row g-3 border-top pt-3">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label">Qui est venu la chercher <span class="text-danger">*</span></label>
                        <select name="attestation_succes_retirant" id="attestation_succes_retirant" class="form-select" required>
                            <option value="">— Choisir —</option>
                            @foreach (\App\Models\PvSoutenance::RETIRANTS as $valeur => $libelle)
                                <option value="{{ $valeur }}" @selected(old('attestation_succes_retirant', $pvSoutenance->attestation_succes_retirant) === $valeur)>{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4" id="groupe-nom-retirant-attestation">
                        <label class="form-label">Préciser (nom) <span class="text-danger">*</span></label>
                        <input type="text" name="attestation_succes_nom_retirant" class="form-control" maxlength="150"
                               value="{{ old('attestation_succes_nom_retirant', $pvSoutenance->attestation_succes_nom_retirant) }}">
                    </div>
                    <div class="col-md-4" id="groupe-contact-retirant-attestation">
                        <label class="form-label">Contact</label>
                        <input type="text" name="attestation_succes_contact_retirant" class="form-control" maxlength="30"
                               value="{{ old('attestation_succes_contact_retirant', $pvSoutenance->attestation_succes_contact_retirant) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date de retrait <span class="text-danger">*</span></label>
                        {{-- EXACT MIROIR du garde-fou diplome_date_retrait ci-dessus. --}}
                        <input type="date" name="attestation_succes_date_retrait" class="form-control"
                               min="{{ $pvSoutenance->date_soutenance?->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}"
                               value="{{ old('attestation_succes_date_retrait', $pvSoutenance->attestation_succes_date_retrait?->format('Y-m-d')) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Champ libre — libellé</label>
                        <input type="text" name="attestation_succes_champ_libre_libelle" class="form-control" maxlength="150"
                               placeholder="Ex. Pièce d'identité présentée"
                               value="{{ old('attestation_succes_champ_libre_libelle', $pvSoutenance->attestation_succes_champ_libre_libelle) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Champ libre — valeur</label>
                        <input type="text" name="attestation_succes_champ_libre_valeur" class="form-control" maxlength="500"
                               value="{{ old('attestation_succes_champ_libre_valeur', $pvSoutenance->attestation_succes_champ_libre_valeur) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Fichier joint (ex. procuration)</label>
                        <input type="file" name="fichier_retrait" class="form-control">
                        @if ($pvSoutenance->attestation_succes_retrait_document_id)
                            <div class="form-text">Laissez vide pour garder le fichier déjà déposé.</div>
                        @endif
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                    </div>
                </form>
            </div>
            <script>
                (function () {
                    const select = document.getElementById('attestation_succes_retirant');
                    const groupeNom = document.getElementById('groupe-nom-retirant-attestation');
                    const groupeContact = document.getElementById('groupe-contact-retirant-attestation');
                    if (!select || !groupeNom) return;

                    function actualiser() {
                        const affiche = select.value === '{{ \App\Models\PvSoutenance::RETIRANT_AUTRE }}' ? '' : 'none';
                        groupeNom.style.display = affiche;
                        if (groupeContact) groupeContact.style.display = affiche;
                    }

                    select.addEventListener('change', actualiser);
                    actualiser();
                })();
            </script>
        @endif
            </div>
        </div>
    </div>
</div>

<script>
    // Onglet ouvert : celui qui a une erreur de saisie, sinon celui de
    // l'adresse (#diplome...), sinon le dernier consulté pour ce PV.
    (function () {
        const cle = 'ingridd-onglet-pv-{{ $pvSoutenance->id }}';
        const valides = ['documents', 'diplome', 'attestation'];
        let voulu = @json($ongletForce) || location.hash.replace('#', '');
        if (! valides.includes(voulu)) {
            try { voulu = sessionStorage.getItem(cle); } catch (e) { voulu = null; }
        }
        if (! valides.includes(voulu)) voulu = 'documents';

        function ouvrir(onglet) {
            const bouton = document.querySelector('.onglets-pv [data-onglet="' + onglet + '"]');
            if (bouton) bootstrap.Tab.getOrCreateInstance(bouton).show();
        }

        document.querySelectorAll('.onglets-pv [data-onglet]').forEach(function (bouton) {
            bouton.addEventListener('shown.bs.tab', function () {
                try { sessionStorage.setItem(cle, bouton.dataset.onglet); } catch (e) {}
                history.replaceState(null, '', '#' + bouton.dataset.onglet);
            });
        });
        document.querySelectorAll('[data-ouvrir-onglet]').forEach(function (lien) {
            lien.addEventListener('click', function (e) {
                e.preventDefault();
                ouvrir(lien.dataset.ouvrirOnglet);
                document.querySelector('.onglets-pv').scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });

        // Le script Bootstrap est chargé en bas de la page.
        window.addEventListener('DOMContentLoaded', function () { ouvrir(voulu); });
    })();
</script>
@endsection
