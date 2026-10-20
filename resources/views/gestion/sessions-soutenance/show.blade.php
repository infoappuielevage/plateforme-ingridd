@extends('layouts.gestion')

@section('title', 'Session de soutenance — '.$session->libelleAffiche())

@section('content')
@php
    $peutModifier = \App\Support\ResourceAccess::can('sessions_soutenance', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('sessions_soutenance', 'delete');
@endphp

<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">
            <span class="badge {{ $session->type === \App\Models\SessionSoutenance::TYPE_SPECIALE ? 'text-bg-warning' : 'text-bg-primary' }}">
                {{ $session->typeLibelle() }}
            </span>
            {{ $session->periodeLibelle() }}
        </h1>
        <p class="text-muted small mb-0">Session de soutenance générale.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('gestion.sessions-soutenance.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
        @if ($peutModifier)
            <a href="{{ route('gestion.sessions-soutenance.edit', $session->id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-pencil"></i> Modifier
            </a>
        @endif
    </div>
</div>

@if ($errors->any())
    <div class="alert alert-danger">
        @foreach ($errors->all() as $erreur)
            <div>{{ $erreur }}</div>
        @endforeach
    </div>
@endif

@if (session('succes'))
    <div class="alert alert-success">{{ session('succes') }}</div>
@endif

{{-- Les deux fichiers de la session — EXACT MIROIR de
     resources/views/gestion/rapports-ingridd/index.blade.php (deux colonnes
     document_id fixes). --}}
<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header header-primary d-flex align-items-center gap-2">
                <i class="bi bi-file-earmark-text"></i> Programme de soutenance
            </div>
            <div class="card-body">
                @include('gestion.partials._case_document', [
                    'document' => $session->programme,
                    'peutModifier' => $peutModifier,
                    'peutSupprimer' => $peutSupprimer,
                    'routeStore' => route('gestion.sessions-soutenance.programme.store', $session->id),
                    'routeDestroy' => route('gestion.sessions-soutenance.programme.destroy', $session->id),
                    'idSuffix' => 'ProgrammeSoutenance'.$session->id,
                ])
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header header-info d-flex align-items-center gap-2">
                <i class="bi bi-file-earmark-check"></i> Liste des attestations
            </div>
            <div class="card-body">
                @include('gestion.partials._case_document', [
                    'document' => $session->listeAttestations,
                    'peutModifier' => $peutModifier,
                    'peutSupprimer' => $peutSupprimer,
                    'routeStore' => route('gestion.sessions-soutenance.liste-attestations.store', $session->id),
                    'routeDestroy' => route('gestion.sessions-soutenance.liste-attestations.destroy', $session->id),
                    'idSuffix' => 'ListeAttestationsSoutenance'.$session->id,
                ])
            </div>
        </div>
    </div>
    <div class="col-12">
        <p class="text-muted small mb-0">Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</p>
    </div>
</div>

{{-- Second tableau filtrable des PV de soutenance rattachés à cette session
     — demande explicite du client ("pour que a travers la gestion de PV de
     soutenance general on puissent faire un filtre dans un second tableau
     pour acceder au PV de soutenance d'un etudiant ou savoir combien
     d'etudiant fonat partie de cette sesion de soutenance"). --}}
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h2 class="h5 mb-0">PV de soutenance de cette session</h2>
    <span class="badge text-bg-secondary fs-6">{{ $nombreEtudiants }} étudiant{{ $nombreEtudiants > 1 ? 's' : '' }}</span>
</div>

<div class="card shadow-sm p-3 mb-3">
    <form method="GET" action="{{ route('gestion.sessions-soutenance.show', $session->id) }}" class="row g-2 align-items-end" id="formFiltresPvSession">
        <div class="col-md-3">
            <label class="form-label small">Niveau</label>
            <select name="niveau" class="form-select filtre-auto">
                <option value="">Tous</option>
                @foreach ($niveaux as $valeur => $libelle)
                    <option value="{{ $valeur }}" @selected(request('niveau') === $valeur)>{{ $libelle }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small">Filière</label>
            <select name="filiere_id" class="form-select filtre-auto">
                <option value="">Toutes</option>
                @foreach ($filieres as $filiere)
                    <option value="{{ $filiere->id }}" @selected(request('filiere_id') == $filiere->id)>{{ $filiere->libelle }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small">Recherche (nom, prénoms)</label>
            <input type="text" name="recherche" id="rechercheFiltrePvSession" class="form-control" value="{{ request('recherche') }}">
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
            @if (request()->hasAny(['niveau', 'filiere_id', 'recherche']))
                <a href="{{ route('gestion.sessions-soutenance.show', $session->id) }}" class="btn btn-outline-secondary" title="Réinitialiser les filtres">
                    <i class="bi bi-arrow-clockwise"></i>
                </a>
            @endif
        </div>
    </form>
</div>

<script>
    document.querySelectorAll('#formFiltresPvSession .filtre-auto').forEach(function (champ) {
        champ.addEventListener('change', function () {
            document.getElementById('formFiltresPvSession').submit();
        });
    });

    (function () {
        var champ = document.getElementById('rechercheFiltrePvSession');
        if (!champ) return;
        var delai;
        champ.addEventListener('input', function () {
            clearTimeout(delai);
            delai = setTimeout(function () {
                document.getElementById('formFiltresPvSession').submit();
            }, 600);
        });
    })();
</script>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>N° PV</th>
                    <th>Étudiant</th>
                    <th>Niveau</th>
                    <th>Filière</th>
                    <th>Date de soutenance</th>
                    <th>Décision</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pvSoutenances as $pv)
                    <tr>
                        <td>{{ $pv->numero_pv }}</td>
                        <td>{{ $pv->nomComplet() }}</td>
                        <td><span class="badge {{ $pv->niveauBadgeClasse() }}">{{ $pv->niveauLibelle() }}</span></td>
                        <td>{{ $pv->filiere?->libelle }}</td>
                        <td>{{ $pv->date_soutenance?->format('d/m/Y') }}</td>
                        <td>
                            <span class="badge {{ $pv->decision_jury === \App\Models\PvSoutenance::DECISION_ADMIS ? 'text-bg-success' : 'text-bg-danger' }}">
                                {{ $pv->decisionLibelle() }}
                            </span>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('gestion.pv-soutenances.show', $pv->id) }}" class="btn btn-sm btn-outline-secondary" title="Ouvrir le PV de soutenance">
                                <i class="bi bi-folder2-open"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-mortarboard fs-1 text-muted"></i>
                                <p class="text-muted mb-0">Aucun PV de soutenance rattaché à cette session pour l'instant.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($pvSoutenances->hasPages())
        <div class="card-footer bg-transparent">
            {{ $pvSoutenances->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection
