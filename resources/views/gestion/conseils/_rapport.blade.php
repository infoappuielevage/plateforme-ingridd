{{--
    Partiel de la case fixe "rapport" (voir show.blade.php) — MIROIR EXACT de
    resources/views/gestion/reunions/_rapport.blade.php (voir son docblock
    pour le détail). Variables attendues : $rapport (App\Models\ConseilFichier,
    avec sa relation "document" déjà chargée), $typeConseil, $conseil,
    $peutModifier, $peutSupprimer, $tailleMaxMo.
--}}
@if ($rapport?->estRemplie())
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="{{ route('documents.voir', $rapport->document_id) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
            <i class="bi bi-file-earmark-text"></i>
            {{ $rapport->document->nom_original }}
        </a>
        <span class="text-muted small">({{ $rapport->document->tailleFormatee() }})</span>
        <a href="{{ route('documents.telecharger', $rapport->document_id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
            <i class="bi bi-download"></i>
        </a>
        @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $rapport->document_id])
        @include('gestion.partials._verrou_document', ['document' => $rapport->document])
        @unless ($rapport->document->estVerrouille())
            @if ($peutModifier)
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerRapport{{ $conseil->id }}">
                    Remplacer
                </button>
            @endif
            @if ($peutSupprimer)
                <form method="POST" action="{{ route('gestion.conseils.rapport.destroy', ['typeConseil' => $typeConseil, 'conseil' => $conseil->id]) }}"
                      onsubmit="return confirm('Retirer le rapport ? La case restera disponible pour un nouveau dépôt.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Retirer">
                        <i class="bi bi-trash3"></i>
                    </button>
                </form>
            @endif
        @endunless
    </div>
    @if ($peutModifier && ! $rapport->document->estVerrouille())
        <div class="collapse mt-2" id="remplacerRapport{{ $conseil->id }}">
            <form method="POST" action="{{ route('gestion.conseils.rapport.store', ['typeConseil' => $typeConseil, 'conseil' => $conseil->id]) }}" enctype="multipart/form-data" class="d-flex gap-2">
                @csrf
                <input type="file" name="fichier" class="form-control form-control-sm" required>
                <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
            </form>
        </div>
    @endif
@else
    @if ($peutModifier)
        <form method="POST" action="{{ route('gestion.conseils.rapport.store', ['typeConseil' => $typeConseil, 'conseil' => $conseil->id]) }}" enctype="multipart/form-data" class="d-flex gap-2">
            @csrf
            <input type="file" name="fichier" class="form-control form-control-sm" required>
            <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                <i class="bi bi-upload"></i> Déposer
            </button>
        </form>
        <div class="form-text">Taille maximale : {{ $tailleMaxMo }} Mo.</div>
    @else
        <span class="text-muted small">Aucun rapport déposé.</span>
    @endif
@endif
