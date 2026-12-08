{{--
    Suivi de l'étudiant (07/12/2026) — Parcours (cursus suivis) et Stages
    (Soutenances & attestations : _soutenances.blade.php). Voir
    App\Http\Controllers\SuiviEtudiantController. Variables : $etudiant
    (parcours, stages, pvSoutenances, attestations chargés), $filieresToutes,
    $pvPossibles, $attestationsPossibles, $peutModifier, $peutSupprimer.
--}}
<div class="card shadow-sm mb-3">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span><i class="bi bi-signpost-split"></i> Parcours à INGRIDD</span>
        @if ($peutModifier)
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#ajouterParcours">
                <i class="bi bi-plus-lg"></i> Ajouter un parcours
            </button>
        @endif
    </div>
    @if ($peutModifier)
        <div class="collapse" id="ajouterParcours">
            <form method="POST" action="{{ route('gestion.etudiants.parcours.store', $etudiant->id) }}" class="row g-2 align-items-end p-3 border-bottom bg-body-tertiary">
                @csrf
                @include('gestion.etudiants._form-parcours', ['parcours' => null])
                <div class="col-12 text-end">
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg"></i> Enregistrer</button>
                </div>
            </form>
        </div>
    @endif
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Diplôme</th>
                    <th>Années</th>
                    <th>Statut</th>
                    <th>Soutenance</th>
                    <th>Retrait du diplôme</th>
                    @if ($peutModifier || $peutSupprimer)
                        <th class="text-end">Actions</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($etudiant->parcours as $parcours)
                    @php
                        $couleur = match ($parcours->statut) {
                            \App\Models\EtudiantParcours::STATUT_ACHEVE => 'success',
                            \App\Models\EtudiantParcours::STATUT_ABANDON => 'secondary',
                            default => 'primary',
                        };
                    @endphp
                    <tr>
                        <td>
                            <strong>{{ \App\Models\EtudiantParcours::DIPLOMES[$parcours->diplome] ?? $parcours->diplome }}</strong>
                            <span class="text-muted">{{ $parcours->filiere?->libelle }}</span>
                            @if ($parcours->diplome_obtenu)
                                <div class="small text-muted">{{ $parcours->diplome_obtenu }}</div>
                            @endif
                            @if ($parcours->observation)
                                <div class="small text-muted fst-italic">{{ $parcours->observation }}</div>
                            @endif
                        </td>
                        <td>{{ $parcours->periode() }}</td>
                        <td><span class="badge text-bg-{{ $couleur }}">{{ $parcours->statutLibelle() }}</span></td>
                        <td>
                            {{ $parcours->dateSoutenanceEffective()?->format('d/m/Y') ?? '—' }}
                            @if ($parcours->pvSoutenance)
                                <a href="{{ route('gestion.pv-soutenances.show', $parcours->pvSoutenance->id) }}" class="small ms-1" title="Voir le PV"><i class="bi bi-box-arrow-up-right"></i> PV</a>
                                @if ($parcours->pvSoutenance->mention)
                                    <div class="small text-muted">{{ $parcours->pvSoutenance->mentionLibelle() }}</div>
                                @endif
                            @endif
                        </td>
                        <td>{{ $parcours->dateRetraitEffective()?->format('d/m/Y') ?? '—' }}</td>
                        @if ($peutModifier || $peutSupprimer)
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    @if ($peutModifier)
                                        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#modifierParcours{{ $parcours->id }}" title="Modifier"><i class="bi bi-pencil"></i></button>
                                    @endif
                                    @if ($peutSupprimer)
                                        <form method="POST" action="{{ route('gestion.etudiants.parcours.destroy', [$etudiant->id, $parcours->id]) }}" class="d-inline" onsubmit="return confirm('Retirer ce parcours ? Les stages rattachés sont conservés.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Retirer"><i class="bi bi-trash3"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        @endif
                    </tr>
                    @if ($peutModifier)
                        <tr>
                            <td colspan="6" class="p-0 border-0">
                                <div class="collapse" id="modifierParcours{{ $parcours->id }}">
                                    <form method="POST" action="{{ route('gestion.etudiants.parcours.update', [$etudiant->id, $parcours->id]) }}" class="row g-2 align-items-end p-3 bg-body-tertiary">
                                        @csrf
                                        @method('PUT')
                                        @include('gestion.etudiants._form-parcours', ['parcours' => $parcours])
                                        <div class="col-12 text-end">
                                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg"></i> Enregistrer</button>
                                        </div>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="6" class="text-muted small py-3">Aucun parcours renseigné (BTS, DTS, Licence, Master, Doctorat).</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span><i class="bi bi-briefcase"></i> Stages</span>
        @if ($peutModifier)
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#ajouterStage">
                <i class="bi bi-plus-lg"></i> Ajouter un stage
            </button>
        @endif
    </div>
    @if ($peutModifier)
        <div class="collapse" id="ajouterStage">
            <form method="POST" action="{{ route('gestion.etudiants.stages.store', $etudiant->id) }}" class="row g-2 align-items-end p-3 border-bottom bg-body-tertiary">
                @csrf
                @include('gestion.etudiants._form-stage', ['stage' => null])
                <div class="col-md-6 text-end">
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg"></i> Enregistrer</button>
                </div>
            </form>
        </div>
    @endif
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Structure</th>
                    <th>Lieu</th>
                    <th>Période</th>
                    <th>Parcours</th>
                    @if ($peutModifier || $peutSupprimer)
                        <th class="text-end">Actions</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($etudiant->stages as $stage)
                    <tr>
                        <td>{{ $stage->structure }}</td>
                        <td>{{ $stage->lieu ?? '—' }}</td>
                        <td>{{ $stage->periode() }}</td>
                        <td>{{ $stage->parcours?->libelle() ?? '—' }}</td>
                        @if ($peutModifier || $peutSupprimer)
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    @if ($peutModifier)
                                        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#modifierStage{{ $stage->id }}" title="Modifier"><i class="bi bi-pencil"></i></button>
                                    @endif
                                    @if ($peutSupprimer)
                                        <form method="POST" action="{{ route('gestion.etudiants.stages.destroy', [$etudiant->id, $stage->id]) }}" class="d-inline" onsubmit="return confirm('Retirer ce stage ?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Retirer"><i class="bi bi-trash3"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        @endif
                    </tr>
                    @if ($peutModifier)
                        <tr>
                            <td colspan="5" class="p-0 border-0">
                                <div class="collapse" id="modifierStage{{ $stage->id }}">
                                    <form method="POST" action="{{ route('gestion.etudiants.stages.update', [$etudiant->id, $stage->id]) }}" class="row g-2 align-items-end p-3 bg-body-tertiary">
                                        @csrf
                                        @method('PUT')
                                        @include('gestion.etudiants._form-stage', ['stage' => $stage])
                                        <div class="col-md-6 text-end">
                                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg"></i> Enregistrer</button>
                                        </div>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="5" class="text-muted small py-3">Aucun stage renseigné.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
