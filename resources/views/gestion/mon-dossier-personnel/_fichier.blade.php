{{--
    Partiel d'une case du dossier — MÊME PRINCIPE que
    gestion/personnel/_fichier.blade.php, adapté aux routes "mon-dossier-
    personnel" (toujours celles de la fiche du compte connecté, jamais un
    {personnel} dans l'URL — voir App\Http\Controllers\
    MonDossierPersonnelController). Variable attendue : $fichier
    (App\Models\PersonnelFichier, avec ses relations "document"/
    "typePiecePersonnel" déjà chargées).
--}}
@if ($fichier->estRemplie())
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span><i class="bi bi-file-earmark-text"></i> {{ $fichier->document->nom_original }}</span>
        <span class="text-muted small">({{ $fichier->document->tailleFormatee() }})</span>
        <a href="{{ route('gestion.mon-dossier-personnel.fichiers.telecharger', $fichier->id) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger">
            <i class="bi bi-download"></i>
        </a>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#remplacerMonFichier{{ $fichier->id }}">
            Remplacer
        </button>
        <form method="POST" action="{{ route('gestion.mon-dossier-personnel.fichiers.destroy', $fichier->id) }}"
              onsubmit="return confirm('Retirer ce fichier ? La case restera disponible pour un nouveau dépôt.');">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-sm btn-outline-danger" title="Retirer">
                <i class="bi bi-trash3"></i>
            </button>
        </form>
    </div>
    <div class="collapse mt-2" id="remplacerMonFichier{{ $fichier->id }}">
        <form method="POST" action="{{ route('gestion.mon-dossier-personnel.fichiers.store', $fichier->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
            @csrf
            <input type="file" name="fichier" class="form-control form-control-sm" required>
            <button type="submit" class="btn btn-sm btn-primary text-nowrap">Remplacer</button>
        </form>
    </div>
@else
    <form method="POST" action="{{ route('gestion.mon-dossier-personnel.fichiers.store', $fichier->id) }}" enctype="multipart/form-data" class="d-flex gap-2">
        @csrf
        <input type="file" name="fichier" class="form-control form-control-sm" required>
        <button type="submit" class="btn btn-sm btn-primary text-nowrap">
            <i class="bi bi-upload"></i> Déposer
        </button>
    </form>
@endif
