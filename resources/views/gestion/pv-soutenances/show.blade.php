@extends('layouts.gestion')

@section('title', 'PV de soutenance')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex align-items-center gap-3">
        @if ($pvSoutenance->photo)
            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($pvSoutenance->photo) }}" alt="Photo de {{ $pvSoutenance->nomComplet() }}"
                 class="rounded-circle" style="width: 56px; height: 56px; object-fit: cover;">
        @else
            <div class="rounded-circle bg-secondary-subtle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 56px; height: 56px;">
                <i class="bi bi-person-fill fs-4 text-secondary"></i>
            </div>
        @endif
        <div>
            <h1 class="h3 mb-0">{{ $pvSoutenance->nomComplet() }}</h1>
            <p class="text-muted small mb-0 d-flex align-items-center gap-2">
                <span class="badge {{ $pvSoutenance->niveauBadgeClasse() }}">{{ $pvSoutenance->niveauLibelle() }}</span>
                {{ $pvSoutenance->filiere->libelle }} — N° PV {{ $pvSoutenance->numero_pv }}
            </p>
        </div>
    </div>
    <div class="d-flex gap-2">
        @if (\App\Support\ResourceAccess::can('pv_soutenances', 'edit'))
            <a href="{{ route('gestion.pv-soutenances.edit', $pvSoutenance->id) }}" class="btn btn-outline-primary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
        {{-- PDF récapitulant toutes les informations de l'étudiant pour ce
             PV — demande explicite du client, voir le docblock d'App\Http\
             Controllers\PvSoutenanceController::telechargerPdf(). --}}
        <a href="{{ route('gestion.pv-soutenances.pdf', $pvSoutenance->id) }}" class="btn btn-outline-secondary">
            <i class="bi bi-file-earmark-pdf"></i> Télécharger PDF
        </a>
        <a href="{{ route('gestion.pv-soutenances.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2">
        <i class="bi bi-info-circle"></i> Détails
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <div class="text-muted small">N° d'ordre du registre</div>
                <div>{{ $pvSoutenance->numero_ordre_registre }}</div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Date de soutenance</div>
                <div>{{ $pvSoutenance->date_soutenance?->format('d/m/Y') }}</div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Date et lieu de naissance</div>
                <div>{{ $pvSoutenance->date_naissance?->format('d/m/Y') }} — {{ $pvSoutenance->lieu_naissance }}</div>
            </div>
            {{-- Contact/nationalité — demande explicite du client. --}}
            <div class="col-md-3">
                <div class="text-muted small">Contact de l'étudiant</div>
                <div>{{ $pvSoutenance->contact_etudiant ?: '—' }}</div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Nationalité</div>
                <div>{{ $pvSoutenance->nationalite ?: '—' }}</div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Décision du jury</div>
                <div>
                    <span class="badge {{ $pvSoutenance->decision_jury === \App\Models\PvSoutenance::DECISION_ADMIS ? 'text-bg-success' : 'text-bg-danger' }}">
                        {{ $pvSoutenance->decisionLibelle() }}
                    </span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Moyenne</div>
                <div>{{ $pvSoutenance->moyenne }}/20</div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Mention</div>
                <div>{{ $pvSoutenance->mentionLibelle() }}</div>
            </div>
            <div class="col-md-6">
                <div class="text-muted small">Président du jury</div>
                <div>{{ $pvSoutenance->president_jury }}</div>
            </div>
            <div class="col-12">
                <div class="text-muted small">Thème</div>
                <div>{{ $pvSoutenance->theme }}</div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">Directeur de mémoire</div>
                <div>{{ $pvSoutenance->directeur_memoire ?: '—' }}</div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">Rapporteur</div>
                <div>{{ $pvSoutenance->rapporteur ?: '—' }}</div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">Maître de stage</div>
                <div>{{ $pvSoutenance->maitre_stage ?: '—' }}</div>
            </div>
            {{-- Demande explicite du client ("la structure de stage"). --}}
            <div class="col-md-4">
                <div class="text-muted small">Structure de stage</div>
                <div>{{ $pvSoutenance->structure_stage ?: '—' }}</div>
            </div>
        </div>
    </div>
</div>

@php
    $peutModifier = \App\Support\ResourceAccess::can('pv_soutenances', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('pv_soutenances', 'delete');
@endphp

<div class="card shadow-sm mb-3">
    <div class="card-header header-info d-flex align-items-center gap-2">
        <i class="bi bi-file-earmark-arrow-up"></i> Documents
    </div>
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
                        <td style="width: 40%;">{{ $fichier->libelle() }}</td>
                        <td>
                            @include('gestion.pv-soutenances._case', ['fichier' => $fichier, 'peutModifier' => $peutModifier, 'peutSupprimer' => $peutSupprimer, 'pvSoutenance' => $pvSoutenance])
                        </td>
                        <td>
                            @include('gestion.partials._verrou_document', ['document' => $fichier->document])
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- Retrait PHYSIQUE du diplôme — demande explicite du client : pas
     seulement "retiré ou non", mais QUI est venu le chercher (l'étudiant
     lui-même, ou une autre personne — avec son nom) et À QUELLE DATE. Voir
     le docblock d'App\Models\PvSoutenance pour la distinction entre la date
     de retrait (saisie à la main) et la date d'enregistrement (automatique,
     "qui/quand dans l'application"). Rattaché au PV lui-même, pas au fichier
     déposé : uniquement le diplôme est concerné, jamais l'image du registre
     ni les champs supplémentaires. --}}
<div class="card shadow-sm mb-3">
    <div class="card-header header-accent d-flex align-items-center gap-2">
        <i class="bi bi-person-check"></i> Retrait du diplôme
    </div>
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

{{-- Retrait PHYSIQUE de l'attestation de succès — EXACT MIROIR de la carte
     "Retrait du diplôme" ci-dessus (demande explicite du client, "comme pour
     le diplôme"), mêmes champs/même logique sur ses propres colonnes
     attestation_succes_* (voir le docblock d'App\Models\PvSoutenance). Les
     identifiants DOM (select/groupe/collapse) sont suffixés "-attestation"
     pour ne jamais entrer en conflit avec ceux de la carte "diplôme". --}}
<div class="card shadow-sm mb-3">
    <div class="card-header header-accent d-flex align-items-center gap-2">
        <i class="bi bi-patch-check"></i> Retrait de l'attestation de succès
    </div>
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

{{-- Champs ajoutés depuis Référentiels > Champs supplémentaires (voir
     App\Models\ChampSupplementaire) — n'apparaît que si au moins un champ
     s'applique à ce niveau. --}}
@if ($supplementaires->isNotEmpty())
    <div class="card shadow-sm mb-3">
        <div class="card-header header-success d-flex align-items-center gap-2">
            <i class="bi bi-file-earmark-plus"></i> Documents supplémentaires
        </div>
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
                    @foreach ($supplementaires as $fichier)
                        <tr>
                            <td style="width: 40%;">{{ $fichier->libelle() }}</td>
                            <td>
                                @include('gestion.pv-soutenances._case', ['fichier' => $fichier, 'peutModifier' => $peutModifier, 'peutSupprimer' => $peutSupprimer, 'pvSoutenance' => $pvSoutenance])
                            </td>
                            <td>
                                @include('gestion.partials._verrou_document', ['document' => $fichier->document])
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
