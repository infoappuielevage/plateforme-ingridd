{{--
    Partiel d'une case du dossier (voir show.blade.php) — MÊME PRINCIPE que
    gestion/etudiants/_fichier.blade.php, simplifié (pas de verrouillage ici :
    hors périmètre exprimé par le client pour ce module). Variables
    attendues : $fichier (App\Models\PersonnelFichier, avec ses relations
    "document"/"typePiecePersonnel" déjà chargées), $personnel, $peutModifier,
    $peutSupprimer.
--}}
@if ($fichier->estRemplie())
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="{{ route('documents.voir', $fichier->document_id) }}" target="_blank" rel="noopener" class="text-decoration-none" title="Voir dans un nouvel onglet">
            <i class="bi bi-file-earmark-text"></i>
            {{ $fichier->document->nom_original }}
        </a>
        <span class="text-muted small">({{ $fichier->document->tailleFormatee() }})</span>
        <a href="{{ route('documents.telecharger', $fichier->document_id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
            <i class="bi bi-download"></i>
        </a>
        @include('gestion.partials._lien_historique', ['type' => \App\Models\Document::class, 'id' => $fichier->document_id])
        @if ($peutModifier)
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerFichierPersonnel{{ $fichier->id }}">
                Remplacer
            </button>
        @endif
        @if ($peutSupprimer)
            <form method="POST" action="{{ route('gestion.personnel.fichiers.destroy', ['personnel' => $personnel->id, 'fichier' => $fichier->id]) }}"
                  onsubmit="return confirm(@js($fichier->estPieceLibre() ? 'Retirer ce document du dossier ?' : 'Retirer ce fichier ? La case restera disponible pour un nouveau dépôt.'));">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger" title="Retirer">
                    <i class="bi bi-trash3"></i>
                </button>
            </form>
        @endif
    </div>
    @if ($peutModifier)
        <div class="collapse mt-2" id="remplacerFichierPersonnel{{ $fichier->id }}">
            <form method="POST" action="{{ route('gestion.personnel.fichiers.store', ['personnel' => $personnel->id, 'fichier' => $fichier->id]) }}" enctype="multipart/form-data" class="d-flex gap-2">
                @csrf
                <input type="file" name="fichier" class="form-control form-control-sm" required>
                <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
            </form>
        </div>
    @endif
@else
    @if ($peutModifier)
        <form method="POST" action="{{ route('gestion.personnel.fichiers.store', ['personnel' => $personnel->id, 'fichier' => $fichier->id]) }}" enctype="multipart/form-data" class="d-flex gap-2">
            @csrf
            <input type="file" name="fichier" class="form-control form-control-sm" required>
            <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                <i class="bi bi-upload"></i> Déposer
            </button>
        </form>
    @else
        <span class="text-muted small">Aucun fichier déposé.</span>
    @endif
@endif
