{{--
    Bouton « Aide » des en-têtes d'écran (07/12/2026, demande du client :
    « arranger les autres pages comme la page de sauvegarde ») : les longues
    explications ne s'affichent plus d'office, elles s'ouvrent à la demande
    dans un encadré <x-aide-ecran id="..."> placé sous l'en-tête.
--}}
@props(['cible'])
<button type="button" {{ $attributes->merge(['class' => 'btn btn-sm btn-light border']) }}
        data-bs-toggle="collapse" data-bs-target="#{{ $cible }}" aria-expanded="false" aria-controls="{{ $cible }}">
    <i class="bi bi-question-circle"></i> Aide
</button>
