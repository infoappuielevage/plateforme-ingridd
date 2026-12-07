@extends('layouts.gestion')

@section('title', 'Mises à jour')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Mises à jour de l'application</h1>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge text-bg-light border fs-6 fw-normal">
            Version actuelle : <strong>{{ $version ?? 'non renseignée' }}</strong>
        </span>
        <x-bouton-aide cible="aideMisesAJour" />
    </div>
</div>

<x-aide-ecran id="aideMisesAJour">
    <p class="mb-2">Déposez le paquet <strong>.zip</strong> transmis par le développeur. La plateforme enchaîne alors automatiquement :</p>
    <ol class="mb-2">
        <li>une sauvegarde de sécurité du code actuel <strong>et de la base de données</strong> ;</li>
        <li>l'activation du mode maintenance ;</li>
        <li>l'installation du paquet et la mise à niveau de la base ;</li>
        <li>la désactivation de la maintenance.</li>
    </ol>
    <p class="mb-0">En cas d'échec, la maintenance reste activée et le détail apparaît dans le journal ci-dessous. Pour la désactiver une fois le problème résolu : <a href="{{ route('gestion.maintenance.index') }}">Mode maintenance</a>. Les sauvegardes de sécurité sont dans <a href="{{ route('gestion.sauvegardes.index') }}">Sauvegardes</a>.</p>
</x-aide-ecran>


@error('miseAJour')
    <div class="alert alert-danger">
        <i class="bi bi-exclamation-triangle-fill"></i> {{ $message }}
    </div>
@enderror

<div class="card shadow-sm mb-3">
    <div class="card-header header-primary d-flex align-items-center gap-2">
        <i class="bi bi-cloud-arrow-up"></i> Appliquer une mise à jour
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('gestion.mises-a-jour.appliquer') }}" enctype="multipart/form-data"
              onsubmit="return confirm('Appliquer cette mise à jour maintenant ? La plateforme sera inaccessible à tous pendant l\'opération (une sauvegarde de sécurité est créée automatiquement avant toute modification).');">
            @csrf
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label">Paquet de mise à jour (.zip)</label>
                    <input type="file" name="paquet" class="form-control @error('paquet') is-invalid @enderror" accept=".zip" required>
                    @error('paquet')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label">Version (facultatif)</label>
                    <input type="text" name="version" class="form-control @error('version') is-invalid @enderror" value="{{ old('version') }}" placeholder="ex. 1.4.0">
                    @error('version')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
            <button type="submit" class="btn btn-primary mt-3">
                <i class="bi bi-cloud-arrow-up"></i> Appliquer la mise à jour
            </button>
        </form>
    </div>
</div>

<div class="section-header">
    <span class="icon-chip"><i class="bi bi-journal-text"></i></span>
    <h2>Journal des mises à jour</h2>
</div>

@if (empty($journal))
    <div class="empty-state"><i class="bi bi-inbox"></i>Aucune mise à jour appliquée pour le moment.</div>
@else
    <div class="d-flex flex-column gap-2">
        @foreach ($journal as $entree)
            <div class="card shadow-sm">
                <div class="card-body py-2">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        @if ($entree['succes'] ?? false)
                            <span class="badge text-bg-success"><i class="bi bi-check-circle-fill"></i> Réussie</span>
                        @else
                            <span class="badge text-bg-danger"><i class="bi bi-x-circle-fill"></i> Échec</span>
                        @endif
                        <span class="text-muted small">
                            {{ \Illuminate\Support\Carbon::parse($entree['date'])->format('d/m/Y H:i') }}
                            @if (! empty($entree['par']))
                                — par {{ $entree['par'] }}
                            @endif
                        </span>
                    </div>
                    <details class="small" @if (! ($entree['succes'] ?? false)) open @endif>
                        <summary class="text-muted">Détail des étapes ({{ count($entree['etapes'] ?? []) }})</summary>
                        <ul class="text-muted mb-0 ps-3 mt-1">
                            @foreach ($entree['etapes'] ?? [] as $etape)
                                <li>{{ $etape }}</li>
                            @endforeach
                        </ul>
                    </details>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
