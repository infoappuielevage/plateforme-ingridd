@extends('layouts.gestion')

@section('title', 'Fichiers temporaires & cache')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Fichiers temporaires &amp; cache</h1>
</div>

<div class="alert alert-info">
    <i class="bi bi-info-circle"></i>
    Les deux actions ci-dessous sont sans risque pour vos données : elles ne touchent jamais aux documents ni aux sauvegardes déjà terminées, seulement à des fichiers que la plateforme régénère ou reconstruit toute seule.
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header d-flex align-items-center gap-2">
        <i class="bi bi-arrow-repeat"></i> Cache de la plateforme
    </div>
    <div class="card-body">
        <p class="text-muted">
            La configuration, les routes, les vues et certaines données sont mises en cache pour accélérer la plateforme.
            Si un changement récent (configuration, mise à jour) ne semble pas pris en compte, vider ce cache force la plateforme à tout reconstruire au prochain accès.
        </p>

        <ul class="list-unstyled mb-3">
            @foreach ($dossiersCache as $libelle => $taille)
                <li class="text-muted small">
                    <i class="bi bi-folder2"></i> {{ $libelle }} : <span class="fw-semibold">{{ $taille }}</span>
                </li>
            @endforeach
        </ul>

        <form method="POST" action="{{ route('gestion.fichiers-temporaires.vider-cache') }}" onsubmit="return confirm('Vider le cache de la plateforme ? Rien n\'est supprimé de façon irréversible : tout est reconstruit automatiquement au prochain accès.');">
            @csrf
            <button type="submit" class="btn btn-outline-primary">
                <i class="bi bi-arrow-repeat"></i> Vider le cache
            </button>
        </form>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header d-flex align-items-center gap-2">
        <i class="bi bi-file-earmark-x"></i> Fichiers temporaires de sauvegarde
    </div>
    <div class="card-body">
        <p class="text-muted">
            Pendant la création d'une sauvegarde, des fichiers de travail intermédiaires (export de la base, archive en cours de constitution) transitent brièvement par un dossier technique.
            Ils sont normalement supprimés automatiquement une fois la sauvegarde terminée ; il peut arriver qu'il en reste si une sauvegarde a été interrompue (coupure de courant, redémarrage du serveur).
        </p>

        <p class="text-muted small">
            <i class="bi bi-folder2"></i> Fichiers actuellement présents :
            <span class="fw-semibold">{{ $fichiersTemporaires['nombre'] }}</span>
            ({{ $fichiersTemporaires['taille'] }})
        </p>

        <form method="POST" action="{{ route('gestion.fichiers-temporaires.nettoyer') }}" onsubmit="return confirm('Supprimer les fichiers temporaires de sauvegarde actuellement présents ? Aucune sauvegarde déjà terminée ni aucun document ne sera touché.');">
            @csrf
            <button type="submit" class="btn btn-outline-secondary" {{ $fichiersTemporaires['nombre'] === 0 ? 'disabled' : '' }}>
                <i class="bi bi-file-earmark-x"></i> Nettoyer les fichiers temporaires
            </button>
        </form>
    </div>
</div>
@endsection
