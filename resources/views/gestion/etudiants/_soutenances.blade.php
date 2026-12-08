{{-- Soutenances & attestations rattachées (suivi des étudiants, 07/12/2026) — voir _suivi.blade.php. --}}
<div class="card shadow-sm mb-3">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span><i class="bi bi-mortarboard"></i> Soutenances &amp; attestations</span>
        @if ($peutModifier)
            <form method="POST" action="{{ route('gestion.etudiants.rattacher', $etudiant->id) }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-primary" title="Rattache les PV et attestations portant exactement ce nom (homonymes exclus)">
                    <i class="bi bi-link-45deg"></i> Rechercher ses PV et attestations
                </button>
            </form>
        @endif
    </div>
    <ul class="list-group list-group-flush">
        @foreach ($etudiant->pvSoutenances as $pv)
            <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                <span>
                    <i class="bi bi-mortarboard-fill text-muted"></i>
                    PV de soutenance {{ $pv->niveauLibelle() }} — {{ $pv->date_soutenance?->format('d/m/Y') ?? 'date ?' }}
                    @if ($pv->mention) <span class="text-muted small">({{ $pv->mentionLibelle() }})</span> @endif
                    <a href="{{ route('gestion.pv-soutenances.show', $pv->id) }}" class="small ms-1">Voir</a>
                </span>
                @if ($peutModifier)
                    <form method="POST" action="{{ route('gestion.etudiants.pv.delier', [$etudiant->id, $pv->id]) }}" onsubmit="return confirm('Détacher ce PV du dossier ? Le PV lui-même n\'est pas supprimé.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-link text-danger p-0" title="Détacher"><i class="bi bi-x-lg"></i></button>
                    </form>
                @endif
            </li>
        @endforeach
        @foreach ($etudiant->attestations as $attestation)
            <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                <span>
                    <i class="bi bi-patch-check-fill text-muted"></i>
                    {{ $attestation->sousTypeDocument?->libelle ?? 'Attestation' }}
                    {{ $attestation->numero ? 'n° '.$attestation->numero : '' }}
                    — {{ $attestation->date_delivrance?->format('d/m/Y') ?? 'date ?' }}
                    <a href="{{ route('gestion.attestations.show', $attestation->id) }}" class="small ms-1">Voir</a>
                </span>
                @if ($peutModifier)
                    <form method="POST" action="{{ route('gestion.etudiants.attestations.delier', [$etudiant->id, $attestation->id]) }}" onsubmit="return confirm('Détacher cette attestation du dossier ?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-link text-danger p-0" title="Détacher"><i class="bi bi-x-lg"></i></button>
                    </form>
                @endif
            </li>
        @endforeach
        @if ($etudiant->pvSoutenances->isEmpty() && $etudiant->attestations->isEmpty())
            <li class="list-group-item text-muted small">Aucun PV ni attestation rattaché.</li>
        @endif
    </ul>
    @if ($peutModifier && ($pvPossibles->isNotEmpty() || $attestationsPossibles->isNotEmpty()))
        <div class="card-footer bg-transparent">
            <div class="small text-muted mb-2">
                <i class="bi bi-question-circle"></i> Correspondances possibles (même nom de famille, pas encore rattachées) — vérifiez avant de rattacher :
            </div>
            <ul class="list-unstyled small mb-0">
                @foreach ($pvPossibles as $pv)
                    <li class="d-flex justify-content-between align-items-center py-1 border-bottom">
                        <span>PV {{ $pv->niveauLibelle() }} — <strong>{{ $pv->nom }} {{ $pv->prenoms }}</strong>
                            {{ $pv->date_naissance ? '· né(e) le '.$pv->date_naissance->format('d/m/Y') : '' }}
                            · soutenu le {{ $pv->date_soutenance?->format('d/m/Y') ?? '?' }}
                            <a href="{{ route('gestion.pv-soutenances.show', $pv->id) }}" target="_blank">voir</a></span>
                        <form method="POST" action="{{ route('gestion.etudiants.pv.lier', [$etudiant->id, $pv->id]) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-success py-0">Rattacher</button>
                        </form>
                    </li>
                @endforeach
                @foreach ($attestationsPossibles as $attestation)
                    <li class="d-flex justify-content-between align-items-center py-1 border-bottom">
                        <span>Attestation — <strong>{{ $attestation->nom_titulaire }}</strong>
                            · délivrée le {{ $attestation->date_delivrance?->format('d/m/Y') ?? '?' }}
                            <a href="{{ route('gestion.attestations.show', $attestation->id) }}" target="_blank">voir</a></span>
                        <form method="POST" action="{{ route('gestion.etudiants.attestations.lier', [$etudiant->id, $attestation->id]) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-success py-0">Rattacher</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
