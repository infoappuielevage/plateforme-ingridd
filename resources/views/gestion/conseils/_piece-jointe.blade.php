{{--
    Partiel d'une pièce jointe (voir show.blade.php) — MIROIR EXACT de
    resources/views/gestion/reunions/_piece-jointe.blade.php (voir son
    docblock pour le détail). Variables attendues : $fichier
    (App\Models\ConseilFichier, rôle "piece_jointe", avec sa relation
    "document" déjà chargée), $typeConseil, $conseil, $peutSupprimer.
--}}
<div class="d-flex flex-wrap align-items-center gap-2">
    <a href="{{ route('documents.voir', $fichier->document_id) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
        <i class="bi bi-file-earmark-text"></i>
        {{ $fichier->libelle() }}
    </a>
    <span class="text-muted small">({{ $fichier->document->nom_original }} — {{ $fichier->document->tailleFormatee() }})</span>
    <a href="{{ route('documents.telecharger', $fichier->document_id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
        <i class="bi bi-download"></i>
    </a>
    @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $fichier->document_id])
    @if ($peutSupprimer && ! $fichier->document->estVerrouille())
        <form method="POST" action="{{ route('gestion.conseils.pieces-jointes.destroy', ['typeConseil' => $typeConseil, 'conseil' => $conseil->id, 'fichier' => $fichier->id]) }}"
              onsubmit="return confirm('Retirer cette pièce jointe ? Cette action est définitive.');">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-sm btn-outline-danger" title="Retirer">
                <i class="bi bi-trash3"></i>
            </button>
        </form>
    @endif
</div>
