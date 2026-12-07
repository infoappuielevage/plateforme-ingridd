{{--
    Écran affiché à la place du contenu normal quand le menu demandé a été
    verrouillé par un administrateur (voir App\Support\VerrouillageMenu et
    App\Http\Middleware\VerifierMenuNonVerrouille) — demande explicite du
    client ("un menu verrouiller est visible mais innaccessible"). Étend le
    même layout que le reste de la gestion pour que la barre latérale reste
    visible (le lien du menu verrouillé continue d'apparaître normalement —
    seul son contenu est remplacé par cet écran), conformément à l'exigence
    "visible mais inaccessible".

    Variable attendue : $libelle (voir App\Support\ResourceAccess::RESSOURCES).
--}}
@extends('layouts.gestion')

@section('title', 'Menu verrouillé')

@section('content')
<div class="d-flex flex-column align-items-center justify-content-center text-center py-5">
    <i class="bi bi-lock-fill display-1 text-warning mb-3"></i>
    <h1 class="h3">Accès verrouillé</h1>
    <p class="text-muted" style="max-width: 480px;">
        L'écran « {{ $libelle }} » a été temporairement verrouillé par un administrateur.
        Il reste visible dans le menu, mais son contenu est inaccessible tant que ce verrou n'a pas été retiré.
    </p>
    @if (auth()->user()?->role === \App\Models\User::ROLE_ADMIN)
        <a href="{{ route('gestion.parametres.index', ['section' => 'verrouillages']) }}" class="btn btn-outline-primary mt-2">
            <i class="bi bi-unlock"></i> Gérer les verrouillages de menus
        </a>
    @endif
</div>
@endsection
