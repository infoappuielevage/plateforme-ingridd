{{--
    Import Excel groupé des PV de soutenance — voir le docblock de
    App\Http\Controllers\PvSoutenanceController::import() pour le traitement
    (« N° PV » comme clé de création/mise à jour).

    Revu le 08/12/2026 : même présentation que l'import des étudiants, et
    l'envoi passe désormais par un APERÇU (PvSoutenanceController::
    apercuImport()) — chaque ligne montre ce qui sera créé, modifié ou
    refusé, rien n'est enregistré avant « Confirmer ».

    « Niveau » / « Décision du jury » / « Mention » sont des constantes
    fixes (pas un référentiel consultable ailleurs) : leurs codes sont
    rappelés à droite, avec les filières actives pour mémoire.
--}}
@extends('layouts.gestion')

@section('title', 'Importer des PV de soutenance')

@push('styles')
<style>
    .ecran-import-pv .carte-import { border: 0; border-radius: .9rem; }
    .ecran-import-pv .etapes { list-style: none; padding: 0; margin: 0; counter-reset: etape; }
    .ecran-import-pv .etapes > li { position: relative; padding-left: 2.4rem; margin-bottom: 1.1rem; counter-increment: etape; }
    .ecran-import-pv .etapes > li::before {
        content: counter(etape); position: absolute; left: 0; top: 0; width: 1.7rem; height: 1.7rem; border-radius: 50%;
        background: var(--bs-primary); color: #fff; font-weight: 700; font-size: .85rem; display: flex; align-items: center; justify-content: center;
    }
    .ecran-import-pv .code-ligne { display: flex; justify-content: space-between; gap: .5rem; padding: .3rem 0; border-bottom: 1px dashed var(--bs-border-color); }
    .ecran-import-pv .code-ligne:last-child { border-bottom: 0; }
    .ecran-import-pv .code-ligne code { font-size: .85rem; }
</style>
@endpush

@section('content')
<div class="ecran-import-pv">
    <div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-0">Importer des PV de soutenance</h1>
            <p class="small mb-0 opacity-75">Une ligne par étudiant. Vous voyez le résultat ligne par ligne avant que rien ne soit enregistré.</p>
        </div>
        <a href="{{ route('gestion.pv-soutenances.index') }}" class="btn btn-outline-light">
            <i class="bi bi-arrow-left"></i> Retour à la liste
        </a>
    </div>

    @if (session('resultatImport'))
        @php $resultat = session('resultatImport'); @endphp
        <div class="alert alert-{{ empty($resultat['erreurs']) ? 'success' : 'warning' }}">
            <strong>{{ $resultat['crees'] }}</strong> PV créé(s), <strong>{{ $resultat['mis_a_jour'] }}</strong> mis à jour.
            @if (! empty($resultat['erreurs']))
                <ul class="mb-0 small mt-1">
                    @foreach ($resultat['erreurs'] as $erreur)
                        <li>{{ $erreur }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="card shadow-sm carte-import h-100">
                <div class="card-body p-4">
                    <ol class="etapes">
                        <li>
                            <div class="fw-semibold">Télécharger le modèle</div>
                            <div class="small text-muted mb-1">Ou utilisez votre propre tableau : les colonnes sont reconnues par leur titre, dans n'importe quel ordre, même avec des colonnes en plus.</div>
                            <a href="{{ route('gestion.pv-soutenances.import.modele') }}" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-download"></i> Modèle des PV de soutenance
                            </a>
                        </li>
                        <li>
                            <div class="fw-semibold">Le remplir</div>
                            <div class="small text-muted">
                                Dates au format jj/mm/aaaa ; niveau, décision et mention avec les codes ci-contre.
                                Le <strong>N° PV</strong> sert de repère : un numéro déjà connu met à jour le PV
                                (ses documents déposés sont conservés), un numéro inconnu crée un nouveau PV.
                            </div>
                        </li>
                        <li class="mb-0">
                            <div class="fw-semibold mb-1">L'envoyer et vérifier l'aperçu</div>
                            <form method="POST" action="{{ route('gestion.pv-soutenances.import.envoyer') }}" enctype="multipart/form-data"
                                  onsubmit="const b = this.querySelector('button[type=submit]'); b.disabled = true; b.innerHTML = '<span class=&quot;spinner-border spinner-border-sm me-1&quot;></span> Lecture du fichier...';">
                                @csrf
                                <div class="input-group">
                                    <input type="file" name="fichier" class="form-control @error('fichier') is-invalid @enderror" accept=".xlsx,.xls,.xlsm,.ods" required>
                                    <button type="submit" class="btn btn-primary"><i class="bi bi-eye"></i> Voir l'aperçu</button>
                                </div>
                                @error('fichier')
                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            </form>
                            <div class="small text-muted mt-1">Rien n'est enregistré avant votre confirmation sur l'écran d'aperçu.</div>
                        </li>
                    </ol>

                    <hr>
                    <p class="small text-muted mb-0">
                        <i class="bi bi-info-circle"></i>
                        Une ligne invalide (code inconnu, n° d'ordre déjà pris pour ce niveau...) est signalée et ignorée,
                        sans bloquer les autres. Les PV créés sont rattachés automatiquement au dossier de l'étudiant
                        quand la correspondance est certaine. Les fichiers (diplôme, image du registre, photo...) se
                        déposent ensuite depuis la fiche de chaque PV.
                    </p>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="card shadow-sm carte-import h-100">
                <div class="card-header header-info d-flex align-items-center gap-2">
                    <i class="bi bi-info-circle"></i> Codes acceptés
                </div>
                <div class="card-body small">
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <div class="fw-semibold mb-1">Niveau</div>
                            @foreach (\App\Models\PvSoutenance::NIVEAUX as $code => $libelle)
                                <div class="code-ligne"><code>{{ $code }}</code><span>{{ $libelle }}</span></div>
                            @endforeach
                        </div>
                        <div class="col-sm-6">
                            <div class="fw-semibold mb-1">Décision du jury</div>
                            @foreach (\App\Models\PvSoutenance::DECISIONS as $code => $libelle)
                                <div class="code-ligne"><code>{{ $code }}</code><span>{{ $libelle }}</span></div>
                            @endforeach
                            <div class="fw-semibold mb-1 mt-3">Mention</div>
                            @foreach (\App\Models\PvSoutenance::MENTIONS as $code => $libelle)
                                <div class="code-ligne"><code>{{ $code }}</code><span>{{ $libelle }}</span></div>
                            @endforeach
                        </div>
                        <div class="col-12">
                            <div class="fw-semibold mb-1">Filière (code)</div>
                            @if ($filieres->isEmpty())
                                <p class="text-muted mb-0">Aucune filière active pour le moment (Référentiels &gt; Filières).</p>
                            @else
                                @foreach ($filieres as $filiere)
                                    <div class="code-ligne"><code>{{ $filiere->code }}</code><span class="text-end">{{ $filiere->libelle }}</span></div>
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
