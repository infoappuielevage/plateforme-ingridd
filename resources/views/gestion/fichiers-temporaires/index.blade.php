@extends('layouts.gestion')

@section('title', 'Cache & fichiers temporaires')

@section('content')
<div class="page-header-hero d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Cache &amp; fichiers temporaires</h1>
    <x-bouton-aide cible="aideFichiersTemporaires" />
</div>

<x-aide-ecran id="aideFichiersTemporaires">
    <p class="mb-2"><strong>Sans risque pour vos données :</strong> ces deux actions ne touchent jamais aux documents ni aux sauvegardes terminées.</p>
    <ul class="mb-0">
        <li><strong>Cache</strong> : configuration, routes, vues et certaines données sont gardées en mémoire pour accélérer la plateforme. Si un changement récent (réglage, mise à jour) ne semble pas pris en compte, videz-le : tout est reconstruit au prochain accès.</li>
        <li><strong>Fichiers temporaires</strong> : restes d'une sauvegarde ou d'une restauration interrompue (coupure, redémarrage du serveur). Normalement supprimés automatiquement ; ils ne peuvent pas être nettoyés pendant qu'une opération tourne.</li>
    </ul>
</x-aide-ecran>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-body d-flex flex-column">
                <h2 class="h6 d-flex align-items-center gap-2"><i class="bi bi-arrow-repeat text-primary"></i> Cache de la plateforme</h2>
                <ul class="list-unstyled small text-muted mb-3">
                    @foreach ($dossiersCache as $libelle => $taille)
                        <li class="d-flex justify-content-between border-bottom py-1"><span>{{ $libelle }}</span><span class="fw-semibold">{{ $taille }}</span></li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ route('gestion.fichiers-temporaires.vider-cache') }}" class="mt-auto"
                      onsubmit="return confirm('Vider le cache de la plateforme ? Tout est reconstruit automatiquement au prochain accès.');">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary"><i class="bi bi-arrow-repeat"></i> Vider le cache</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-body d-flex flex-column">
                <h2 class="h6 d-flex align-items-center gap-2"><i class="bi bi-file-earmark-x text-primary"></i> Fichiers temporaires</h2>
                <p class="small mb-3">
                    @if ($fichiersTemporaires['nombre'] === 0)
                        <span class="text-success"><i class="bi bi-check-circle"></i> Aucun fichier temporaire.</span>
                    @else
                        <strong>{{ $fichiersTemporaires['nombre'] }}</strong> élément(s) restant(s) d'opérations interrompues ({{ $fichiersTemporaires['taille'] }}).
                    @endif
                </p>
                <form method="POST" action="{{ route('gestion.fichiers-temporaires.nettoyer') }}" class="mt-auto"
                      onsubmit="return confirm('Supprimer ces fichiers temporaires ? Aucune sauvegarde terminée ni aucun document ne sera touché.');">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary" @disabled($fichiersTemporaires['nombre'] === 0)>
                        <i class="bi bi-file-earmark-x"></i> Nettoyer
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
