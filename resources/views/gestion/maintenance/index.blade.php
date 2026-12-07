@extends('layouts.gestion')

@section('title', 'Mode maintenance')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0 d-flex align-items-center gap-2">
        Mode maintenance
        @if ($actif)
            <span class="badge text-bg-danger">Actif</span>
        @else
            <span class="badge text-bg-success">Inactif</span>
        @endif
    </h1>
</div>

<div class="alert alert-info">
    <i class="bi bi-info-circle"></i>
    Pendant que le mode maintenance est <strong>actif</strong>, toute personne qui tente d'ouvrir la plateforme (y compris en étant déjà connectée) voit une page d'attente au lieu de l'application.
    Activez-le avant une mise à jour (voir <a href="{{ route('gestion.mises-a-jour.index') }}">Administration &gt; Mises à jour</a>) ou toute autre intervention technique, puis désactivez-le une fois terminé.
</div>

@if ($actif)
    <div class="card shadow-sm mb-3">
        <div class="card-header header-danger d-flex align-items-center gap-2">
            <i class="bi bi-cone-striped"></i> Maintenance en cours
        </div>
        <div class="card-body">
            @if ($activeDepuis)
                <p class="text-muted small mb-3">
                    <i class="bi bi-clock-history"></i>
                    Activée {{ $activeDepuis->diffForHumans() }} ({{ $activeDepuis->format('d/m/Y H:i') }}).
                </p>
            @endif

            @if ($lienContournement)
                <label class="form-label fw-semibold">Lien de contournement</label>
                <p class="text-muted small">
                    Ce lien permet d'ouvrir la plateforme malgré la maintenance (c'est celui qui vous a automatiquement ramené ici tout à l'heure).
                    Gardez-le pour vous, et transmettez-le à un autre administrateur si besoin qu'il accède à la plateforme pendant que la maintenance est active.
                </p>
                <div class="input-group mb-3" style="max-width: 640px;">
                    <input type="text" class="form-control font-monospace small" value="{{ $lienContournement }}" readonly id="lienContournement">
                    <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('lienContournement').value)" title="Copier">
                        <i class="bi bi-clipboard"></i> Copier
                    </button>
                </div>
            @endif

            <form method="POST" action="{{ route('gestion.maintenance.desactiver') }}" onsubmit="return confirm('Désactiver le mode maintenance et rendre la plateforme de nouveau accessible à tous ?');">
                @csrf
                <button type="submit" class="btn btn-success">
                    <i class="bi bi-play-circle"></i> Désactiver la maintenance
                </button>
            </form>
        </div>
    </div>
@else
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <p class="text-muted">
                La plateforme est accessible normalement à toutes les personnes autorisées.
            </p>
            <form method="POST" action="{{ route('gestion.maintenance.activer') }}" onsubmit="return confirm('Activer le mode maintenance ? Plus personne (vous y compris) ne pourra utiliser la plateforme tant que vous ne l\'aurez pas désactivée depuis cet écran.');">
                @csrf
                <button type="submit" class="btn btn-danger">
                    <i class="bi bi-cone-striped"></i> Activer la maintenance
                </button>
            </form>
        </div>
    </div>
@endif

<div class="alert alert-secondary">
    <i class="bi bi-life-preserver"></i>
    <strong>En cas de blocage</strong> (lien de contournement perdu, page qui ne revient plus) : un administrateur ayant un accès direct à l'ordinateur qui héberge la plateforme peut supprimer le dossier <code>storage/framework/down</code> depuis l'explorateur de fichiers Windows, ou exécuter <code>php artisan up</code> dans une invite de commandes placée à la racine du projet — la plateforme redevient alors immédiatement accessible.
</div>
@endsection
