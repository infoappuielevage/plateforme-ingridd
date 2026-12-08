{{-- Champs d'un stage (ajout ou modification) — voir _suivi.blade.php.
     Variables : $stage (App\Models\EtudiantStage ou null), $etudiant (parcours chargés). --}}
<div class="col-md-4">
    <label class="form-label small">Structure d'accueil</label>
    <input type="text" name="structure" maxlength="150" class="form-control form-control-sm" value="{{ $stage?->structure }}" required>
</div>
<div class="col-md-3">
    <label class="form-label small">Lieu</label>
    <input type="text" name="lieu" maxlength="150" class="form-control form-control-sm" value="{{ $stage?->lieu }}">
</div>
<div class="col-md-2">
    <label class="form-label small">Durée</label>
    <input type="text" name="duree" maxlength="50" class="form-control form-control-sm" value="{{ $stage?->duree }}" placeholder="ex. 3 mois">
</div>
<div class="col-md-3">
    <label class="form-label small">Parcours concerné</label>
    <select name="etudiant_parcours_id" class="form-select form-select-sm">
        <option value="">—</option>
        @foreach ($etudiant->parcours as $p)
            <option value="{{ $p->id }}" @selected($stage?->etudiant_parcours_id === $p->id)>{{ $p->libelle() }} ({{ $p->periode() }})</option>
        @endforeach
    </select>
</div>
<div class="col-6 col-md-3">
    <label class="form-label small">Début</label>
    <input type="date" name="date_debut" class="form-control form-control-sm" value="{{ $stage?->date_debut?->format('Y-m-d') }}">
</div>
<div class="col-6 col-md-3">
    <label class="form-label small">Fin</label>
    <input type="date" name="date_fin" class="form-control form-control-sm" value="{{ $stage?->date_fin?->format('Y-m-d') }}">
</div>
