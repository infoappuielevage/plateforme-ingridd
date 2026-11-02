@extends('layouts.gestion')

@section('title', 'Autres documents')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Autres documents</h1>
        <p class="text-muted small mb-0">Dépôt des documents divers, type par type — certains déclinés par filière.</p>
    </div>
    @if (\App\Support\ResourceAccess::can('types_autres_documents', 'view'))
        <a href="{{ route('gestion.types-autres-documents.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-gear"></i> Gérer les types
        </a>
    @endif
</div>

{{-- Filtre libre (type/filière) + statut déposé/à déposer, et tableau
     trié/paginé classiquement — demande explicite du client ("filtres
     facilement ou des recherche" + "pagination classique" pour que la liste
     reste repérable à mesure qu'elle grossit). --}}
<div class="card shadow-sm p-3 mb-3">
    <form method="GET" action="{{ route('gestion.autres-documents.index') }}" class="row g-2 align-items-end" id="formFiltresAutresDocuments">
        <div class="col-md-6">
            <label class="form-label small">Recherche (type, filière)</label>
            <input type="text" name="recherche" id="rechercheFiltreAutresDocuments" class="form-control" value="{{ request('recherche') }}">
        </div>
        <div class="col-md-3">
            <label class="form-label small">Statut</label>
            <select name="statut" class="form-select filtre-auto">
                <option value="">Tous</option>
                <option value="depose" @selected(request('statut') === 'depose')>Déposé</option>
                <option value="a_deposer" @selected(request('statut') === 'a_deposer')>À déposer</option>
            </select>
        </div>
        <div class="col-12 d-flex gap-2">
            <button type="submit" class="btn btn-primary" title="Filtrer"><i class="bi bi-search"></i> Filtrer</button>
            @if (request()->hasAny(['recherche', 'statut']))
                <a href="{{ route('gestion.autres-documents.index') }}" class="btn btn-outline-secondary" title="Réinitialiser les filtres">
                    <i class="bi bi-arrow-clockwise"></i>
                </a>
            @endif
        </div>
    </form>
</div>

<script>
    document.querySelectorAll('#formFiltresAutresDocuments .filtre-auto').forEach(function (select) {
        select.addEventListener('change', function () {
            document.getElementById('formFiltresAutresDocuments').submit();
        });
    });

    var rechercheFiltreAutresDocuments = document.getElementById('rechercheFiltreAutresDocuments');
    if (rechercheFiltreAutresDocuments) {
        var delaiFiltreAutresDocuments;
        rechercheFiltreAutresDocuments.addEventListener('input', function () {
            clearTimeout(delaiFiltreAutresDocuments);
            delaiFiltreAutresDocuments = setTimeout(function () {
                document.getElementById('formFiltresAutresDocuments').submit();
            }, 600);
        });
        if (rechercheFiltreAutresDocuments.value) {
            rechercheFiltreAutresDocuments.focus();
            var fin = rechercheFiltreAutresDocuments.value.length;
            rechercheFiltreAutresDocuments.setSelectionRange(fin, fin);
        }
    }
</script>

@php
    $peutModifier = \App\Support\ResourceAccess::can('autres_documents', 'edit');
    $peutSupprimer = \App\Support\ResourceAccess::can('autres_documents', 'delete');
@endphp

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <x-th-triable cle="type" libelle="Type" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.autres-documents.index" />
                    <x-th-triable cle="filiere" libelle="Filière" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.autres-documents.index" />
                    <x-th-triable cle="statut" libelle="Statut" :tri-actuel="$triActuel" :direction-actuelle="$directionActuelle" route="gestion.autres-documents.index" />
                    <th>Fichier</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($documents as $autreDocument)
                    <tr>
                        <td>
                            {{ $autreDocument->typeAutreDocument->libelle }}
                            @if ($autreDocument->typeAutreDocument->lie_a_filiere)
                                <span class="badge text-bg-info ms-1">Une par filière</span>
                            @endif
                        </td>
                        <td class="text-muted small">{{ $autreDocument->filiere?->libelle ?? '—' }}</td>
                        <td>
                            @if ($autreDocument->estRemplie())
                                <span class="badge text-bg-success">Déposé</span>
                            @else
                                <span class="badge text-bg-secondary">À déposer</span>
                            @endif
                        </td>
                        <td style="min-width: 260px;">
                            @include('gestion.partials._case_document', [
                                'document' => $autreDocument->document,
                                'peutModifier' => $peutModifier,
                                'peutSupprimer' => $peutSupprimer,
                                'routeStore' => route('gestion.autres-documents.fichier.store', $autreDocument->id),
                                'routeDestroy' => route('gestion.autres-documents.fichier.destroy', $autreDocument->id),
                                'idSuffix' => 'AutreDocument'.$autreDocument->id,
                            ])
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">
                            <div class="empty-state text-center py-5">
                                <i class="bi bi-files fs-1 text-muted"></i>
                                <p class="text-muted mb-0">
                                    Aucun document pour l'instant (voir
                                    <a href="{{ route('gestion.types-autres-documents.index') }}">Types de documents divers</a>).
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($documents->hasPages())
        <div class="card-footer bg-transparent">
            {{ $documents->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>

<p class="text-muted small mt-2">Taille maximale par fichier : {{ $tailleMaxMo }} Mo.</p>
@endsection
