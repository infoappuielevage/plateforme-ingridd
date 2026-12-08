{{-- Champs d'un parcours (ajout ou modification) — voir _suivi.blade.php.
     Variables : $parcours (App\Models\EtudiantParcours ou null), $filieresToutes, $etudiant. --}}
<div class="col-md-3">
    <label class="form-label small">Diplôme préparé</label>
    <select name="diplome" class="form-select form-select-sm" required>
        @foreach (\App\Models\EtudiantParcours::DIPLOMES as $cle => $libelle)
            <option value="{{ $cle }}" @selected(($parcours?->diplome ?? '') === $cle)>{{ $libelle }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-3">
    <label class="form-label small">Filière</label>
    <select name="filiere_id" class="form-select form-select-sm">
        <option value="">—</option>
        @foreach ($filieresToutes as $filiere)
            <option value="{{ $filiere->id }}" @selected($parcours?->filiere_id === $filiere->id)>{{ $filiere->libelle }}</option>
        @endforeach
    </select>
</div>
<div class="col-6 col-md-2">
    <label class="form-label small">Année de début</label>
    <input type="number" name="annee_debut" min="1980" max="2100" class="form-control form-control-sm" value="{{ $parcours?->annee_debut }}" placeholder="ex. 2018">
</div>
<div class="col-6 col-md-2">
    <label class="form-label small">Année de fin</label>
    <input type="number" name="annee_fin" min="1980" max="2100" class="form-control form-control-sm" value="{{ $parcours?->annee_fin }}">
</div>
<div class="col-md-2">
    <label class="form-label small">Statut</label>
    <select name="statut" class="form-select form-select-sm" required>
        @foreach (\App\Models\EtudiantParcours::STATUTS as $cle => $libelle)
            <option value="{{ $cle }}" @selected(($parcours?->statut ?? \App\Models\EtudiantParcours::STATUT_EN_COURS) === $cle)>{{ $libelle }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-4">
    <label class="form-label small">PV de soutenance</label>
    <select name="pv_soutenance_id" class="form-select form-select-sm">
        <option value="">— Aucun —</option>
        @foreach ($etudiant->pvSoutenances as $pv)
            <option value="{{ $pv->id }}" @selected($parcours?->pv_soutenance_id === $pv->id)>
                {{ $pv->niveauLibelle() }} — {{ $pv->date_soutenance?->format('d/m/Y') ?? 'date ?' }}{{ $pv->numero_pv ? ' — PV '.$pv->numero_pv : '' }}
            </option>
        @endforeach
    </select>
    @if ($etudiant->pvSoutenances->isEmpty())
        <div class="form-text">Aucun PV rattaché à ce dossier (voir « Soutenances &amp; attestations »).</div>
    @endif
</div>
<div class="col-md-4">
    <label class="form-label small">Diplôme obtenu (intitulé)</label>
    <input type="text" name="diplome_obtenu" maxlength="150" class="form-control form-control-sm" value="{{ $parcours?->diplome_obtenu }}">
</div>
<div class="col-6 col-md-2">
    <label class="form-label small">Date de soutenance</label>
    <input type="date" name="date_soutenance" class="form-control form-control-sm" value="{{ $parcours?->date_soutenance?->format('Y-m-d') }}">
</div>
<div class="col-6 col-md-2">
    <label class="form-label small">Retrait du diplôme</label>
    <input type="date" name="date_retrait_diplome" class="form-control form-control-sm" value="{{ $parcours?->date_retrait_diplome?->format('Y-m-d') }}">
</div>
<div class="col-12">
    <label class="form-label small">Observation</label>
    <input type="text" name="observation" maxlength="2000" class="form-control form-control-sm" value="{{ $parcours?->observation }}">
    <div class="form-text">Si un PV est relié, sa date de soutenance et son retrait de diplôme sont utilisés en priorité.</div>
</div>
