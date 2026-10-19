{{--
    Partiel générique d'une case à un seul document — EXACT MIROIR de
    gestion/pv-soutenances/_case.blade.php, mais paramétré par des URLs
    toutes faites plutôt qu'un couple ($pvSoutenance, $fichier) : réutilisé
    par les écrans "Document INGRIDD" (Statistiques/Rapports/Canevas des
    mémoires/Curricula/Syllabus), où le document est rattaché DIRECTEMENT à
    une colonne (`document_id`/`curriculum_document_id`/`syllabus_document_id`)
    plutôt qu'à une table de "cases" séparée — voir le docblock de
    App\Models\StatistiqueIngridd.

    Variables attendues :
    - $document : ?App\Models\Document (déjà chargé)
    - $peutModifier, $peutSupprimer : bool
    - $routeStore : URL du dépôt/remplacement (POST, enctype multipart)
    - $routeDestroy : URL du retrait (DELETE)
    - $idSuffix : identifiant unique (clé DOM du bloc "Remplacer")
--}}
@if ($document)
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="{{ route('documents.voir', $document->id) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
            <i class="bi bi-file-earmark-text"></i>
            {{ $document->nom_original }}
        </a>
        <span class="text-muted small">({{ $document->tailleFormatee() }})</span>
        <a href="{{ route('documents.telecharger', $document->id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
            <i class="bi bi-download"></i>
        </a>
        @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $document->id])
        @unless ($document->estVerrouille())
            @if ($peutModifier)
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacer{{ $idSuffix }}">
                    Remplacer
                </button>
            @endif
            @if ($peutSupprimer)
                <form method="POST" action="{{ $routeDestroy }}" class="d-inline"
                      onsubmit="return confirm('Retirer ce document ? La case restera disponible pour un nouveau dépôt.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Retirer">
                        <i class="bi bi-trash3"></i>
                    </button>
                </form>
            @endif
        @endunless
    </div>
    @if ($peutModifier && ! $document->estVerrouille())
        <div class="collapse mt-2" id="remplacer{{ $idSuffix }}">
            <form method="POST" action="{{ $routeStore }}" enctype="multipart/form-data" class="d-flex gap-2">
                @csrf
                <input type="file" name="fichier" class="form-control form-control-sm" required>
                <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
            </form>
        </div>
    @endif
@else
    @if ($peutModifier)
        <form method="POST" action="{{ $routeStore }}" enctype="multipart/form-data" class="d-flex gap-2">
            @csrf
            <input type="file" name="fichier" class="form-control form-control-sm" required>
            <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                <i class="bi bi-upload"></i> Déposer
            </button>
        </form>
    @else
        <span class="text-muted small">Aucun document déposé.</span>
    @endif
@endif
