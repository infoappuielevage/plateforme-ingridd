{{-- Encadré d'aide replié, ouvert par <x-bouton-aide cible="..."> (voir ce composant). --}}
@props(['id', 'titre' => 'Comment ça marche'])
<div class="collapse mb-3" id="{{ $id }}">
    <div class="card card-body small">
        <h2 class="h6"><i class="bi bi-info-circle"></i> {{ $titre }}</h2>
        {{ $slot }}
    </div>
</div>
