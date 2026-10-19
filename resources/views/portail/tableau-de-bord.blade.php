{{--
    Tableau de bord — nouvelle page d'accueil de l'espace enseignant (demande
    explicite du client, "le tableau de bord enseignant n'est pas assez
    riche") : voir le docblock de
    App\Http\Controllers\Portail\PortailController::tableauDeBord(). Remplace
    l'ancienne redirection directe vers "Mon profil" (voir routes/web.php).

    Rendu plus "vivant" + pièces manquantes plus soignées (demande explicite
    du client, "le tableau d bord enseignant manque de vie et la partie
    piece manquante n'est pas jolie a voire") : réutilise le même système
    visuel déjà appliqué au tableau de bord administrateur suite à une
    demande similaire ("rends ça plus vivante [...] avec les couleurs et
    tout ce qu'il faut"), voir resources/views/gestion/dashboard.blade.php —
    cartes .stat-card animées (.count-up/.stagger, voir public/css/style.css
    et le script dans resources/views/layouts/portail.blade.php), en-têtes
    de carte colorés (.header-primary/.header-info/...). Les pièces
    manquantes, auparavant une simple <ul class="list-unstyled"> de liens à
    flèche, deviennent une grille de petites cartes avec icône — AUCUNE
    nouvelle règle CSS nécessaire : chaque élément est une ".card" normale,
    qui profite donc déjà de l'effet de survol (léger soulèvement + ombre)
    défini globalement sur ".card:hover" dans public/css/style.css.
--}}
@extends('layouts.portail')

@section('title', 'Tableau de bord')

@section('content')
@php
    $modulesEnseignes = $enseignant->modulesEnseignablesListe();
    $nombreModulesEnseignes = count($modulesEnseignes);

    // Même mapping de statut que l'alerte ci-dessous (validé/complet en
    // attente/incomplet), traduit en icône + variante de couleur pour les
    // cartes .stat-card / .header-* (voir public/css/style.css : seules les
    // variantes accent/success/info existent, "accent" — orange — fait donc
    // office de "warning" pour un dossier incomplet, même choix que partout
    // ailleurs dans la plateforme).
    if ($enseignant->estValide()) {
        $statutIcone = 'bi-patch-check-fill';
        $statutLibelle = 'Validé';
        $statutCouleurTexte = 'text-success';
        $statutVarianteCarte = 'success';
        $statutEnTeteCarte = 'header-success';
    } elseif ($enseignant->estComplet()) {
        $statutIcone = 'bi-check-circle-fill';
        $statutLibelle = 'Complet';
        $statutCouleurTexte = 'text-info';
        $statutVarianteCarte = 'info';
        $statutEnTeteCarte = 'header-info';
    } else {
        $statutIcone = 'bi-exclamation-diamond-fill';
        $statutLibelle = 'Incomplet';
        $statutCouleurTexte = 'text-warning';
        $statutVarianteCarte = 'accent';
        $statutEnTeteCarte = 'header-accent';
    }
@endphp

{{-- Bandeau de titre teinté — demande explicite du client ("la couleur de
     la partie titre... en bleu"), MÊME classe ".page-header-hero" déjà
     utilisée en haut de chaque écran de resources/views/gestion/*
     (ex. gestion/dashboard.blade.php, gestion/statistiques-ingridd/
     index.blade.php...), voir public/css/style.css — aucune nouvelle règle
     CSS, juste la même bannière appliquée ici. --}}
<div class="page-header-hero d-flex flex-wrap align-items-center gap-3 mb-4">
    @if ($enseignant->photo)
        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($enseignant->photo) }}" alt="" class="rounded-circle" style="width:72px;height:72px;object-fit:cover;">
    @else
        <div class="rounded-circle bg-white bg-opacity-25 d-flex align-items-center justify-content-center" style="width:72px;height:72px;">
            <i class="bi bi-person-fill fs-2 text-white"></i>
        </div>
    @endif
    <div>
        <h1 class="h4 mb-0">Bonjour, {{ $enseignant->nomComplet() }}</h1>
        <p class="text-muted small mb-0">
            {{ $enseignant->specialite ?? 'Spécialité non précisée' }}
            @if ($enseignant->gradeLibelle())
                <span class="badge bg-white bg-opacity-25 text-white ms-1">{{ $enseignant->gradeLibelle() }}</span>
            @endif
        </p>
    </div>
</div>

{{-- Statut de validation — EN LECTURE SEULE ici, MIROIR du bloc équivalent
     retiré de portail/profil.blade.php (voir son docblock) : seul un
     administrateur peut valider un dossier. --}}
@if ($enseignant->estValide())
    <div class="alert alert-success d-flex align-items-center gap-2">
        <i class="bi bi-patch-check-fill fs-5"></i>
        <div>Votre dossier a été vérifié et validé le {{ $enseignant->valide_le->format('d/m/Y à H:i') }}.</div>
    </div>
@elseif ($enseignant->estComplet())
    <div class="alert alert-info d-flex align-items-center gap-2">
        <i class="bi bi-check-circle-fill fs-5"></i>
        <div>Votre dossier est complet et en attente de validation par l'administration.</div>
    </div>
@else
    <div class="alert alert-warning d-flex align-items-center gap-2">
        <i class="bi bi-exclamation-diamond-fill fs-5"></i>
        <div>Votre dossier est incomplet — complétez les pièces manquantes ci-dessous.</div>
    </div>
@endif

{{-- Cartes-chiffres animées (.count-up/.stagger), même motif que le
     tableau de bord administrateur. --}}
<div class="row row-cols-2 row-cols-md-4 g-3 mb-4 stagger">
    <div class="col">
        <div class="card stat-card {{ $piecesManquantes->isEmpty() ? 'success' : '' }} h-100">
            <div class="card-body">
                <span class="stat-icon"><i class="bi bi-folder2-open"></i></span>
                <div class="fs-3 fw-bold text-primary count-up mt-2">{{ $piecesDeposees }}</div>
                <div class="small text-muted">Pièces déposées</div>
                <div class="small text-muted mt-1">sur {{ $piecesTotal }} attendue(s)</div>
            </div>
        </div>
    </div>
    <div class="col">
        @if ($piecesManquantes->count() > 0)<a href="#pieces-manquantes" class="text-decoration-none d-block h-100">@endif
            <div class="card stat-card {{ $piecesManquantes->isEmpty() ? 'success' : 'accent' }} h-100">
                <div class="card-body">
                    <span class="stat-icon"><i class="bi bi-exclamation-circle"></i></span>
                    <div class="fs-3 fw-bold {{ $piecesManquantes->isEmpty() ? 'text-success' : 'text-danger' }} count-up mt-2">{{ $piecesManquantes->count() }}</div>
                    <div class="small text-muted">Pièce(s) manquante(s)</div>
                </div>
            </div>
        @if ($piecesManquantes->count() > 0)</a>@endif
    </div>
    <div class="col">
        <div class="card stat-card info h-100">
            <div class="card-body">
                <span class="stat-icon"><i class="bi bi-mortarboard"></i></span>
                <div class="fs-3 fw-bold text-primary count-up mt-2">{{ $nombreModulesEnseignes }}</div>
                <div class="small text-muted">Module(s) enseigné(s)</div>
            </div>
        </div>
    </div>
    <div class="col">
        <div class="card stat-card {{ $statutVarianteCarte }} h-100">
            <div class="card-body">
                <span class="stat-icon"><i class="bi {{ $statutIcone }}"></i></span>
                <div class="fs-4 fw-bold {{ $statutCouleurTexte }} mt-2">{{ $statutLibelle }}</div>
                <div class="small text-muted">Statut du dossier</div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-3" id="pieces-manquantes">
    <div class="card-header {{ $statutEnTeteCarte }} d-flex align-items-center gap-2">
        <i class="bi bi-folder2-open"></i> État de mon dossier
    </div>
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1 small">
            <span>Pièces déposées</span>
            <span class="fw-semibold">{{ $piecesDeposees }} / {{ $piecesTotal }}</span>
        </div>
        <div class="progress" style="height: 10px;" role="progressbar" aria-valuenow="{{ $piecesDeposees }}" aria-valuemin="0" aria-valuemax="{{ $piecesTotal }}">
            <div class="progress-bar {{ $piecesManquantes->isEmpty() ? 'bg-success' : '' }}" style="width: {{ $piecesTotal > 0 ? round($piecesDeposees / $piecesTotal * 100) : 0 }}%;"></div>
        </div>

        @if ($piecesManquantes->isNotEmpty())
            <div class="mt-3">
                <span class="text-muted small d-block mb-2">Pièces manquantes :</span>
                <div class="row row-cols-1 row-cols-sm-2 g-2 stagger">
                    @foreach ($piecesManquantes as $fichier)
                        <div class="col">
                            <a href="{{ route('portail.documents.index') }}#fichier-{{ $fichier->id }}" class="card shadow-sm text-decoration-none h-100">
                                <div class="card-body d-flex align-items-center gap-2 py-2">
                                    <span class="rounded-circle bg-warning-subtle text-warning d-flex align-items-center justify-content-center flex-shrink-0" style="width:36px;height:36px;">
                                        <i class="bi bi-file-earmark-excel"></i>
                                    </span>
                                    <span class="flex-grow-1 small fw-semibold text-body">{{ $fichier->libelle() }}</span>
                                    <i class="bi bi-chevron-right text-muted small"></i>
                                </div>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        @elseif ($piecesTotal > 0)
            <div class="text-success small mt-3"><i class="bi bi-check2-all"></i> Toutes les pièces attendues ont été déposées.</div>
        @else
            <div class="text-muted small mt-3">Aucune pièce attendue pour l'instant.</div>
        @endif
    </div>
    <div class="card-footer bg-transparent">
        <a href="{{ route('portail.documents.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-folder2-open"></i> Gérer mes documents
        </a>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header header-info d-flex align-items-center gap-2">
        <i class="bi bi-mortarboard"></i> Modules que je peux enseigner
    </div>
    <div class="card-body">
        @if (! empty($modulesEnseignes))
            @foreach ($modulesEnseignes as $module)
                <span class="badge text-bg-light border me-1 mb-1"><i class="bi bi-book-half me-1"></i>{{ $module }}</span>
            @endforeach
        @else
            <p class="text-muted small mb-0">Vous n'avez renseigné aucun module pour l'instant.</p>
        @endif
    </div>
    <div class="card-footer bg-transparent">
        <a href="{{ route('portail.profil.edit') }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-pencil"></i> Mettre à jour mes modules
        </a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header header-primary d-flex align-items-center gap-2">
        <i class="bi bi-person-vcard"></i> Mon compte
    </div>
    <div class="card-body">
        <dl class="row mb-0 small">
            <dt class="col-5">Email</dt><dd class="col-7">{{ $enseignant->email }}</dd>
            <dt class="col-5">Dernière connexion</dt><dd class="col-7">{{ $enseignant->utilisateur?->derniere_connexion_at?->format('d/m/Y H:i') ?? 'Jamais' }}</dd>
        </dl>
    </div>
    <div class="card-footer bg-transparent">
        <a href="{{ route('portail.profil.edit') }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-pencil"></i> Modifier mon profil
        </a>
    </div>
</div>
@endsection
