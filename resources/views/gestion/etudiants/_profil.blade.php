{{-- Profil de l'étudiant (suivi des étudiants, 07/12/2026) : identité
     complète, entrée à INGRIDD et devenir. Modifiable via « Modifier
     l'identité ». Variable : $etudiant. --}}
@php
    $infos = collect([
        'Sexe' => $etudiant->sexeLibelle(),
        'Né(e) le' => $etudiant->date_naissance ? $etudiant->date_naissance->format('d/m/Y').($etudiant->lieu_naissance ? ' à '.$etudiant->lieu_naissance : '') : $etudiant->lieu_naissance,
        'Nationalité' => $etudiant->nationalite,
        'Téléphone' => collect([$etudiant->telephone, $etudiant->telephone_secondaire])->filter()->implode(' / ') ?: null,
        'E-mail' => $etudiant->email,
        'N° bibliothèque' => $etudiant->matricule_bibliotheque,
        'Entrée à INGRIDD' => collect([$etudiant->annee_entree, $etudiant->statutEntreeLibelle()])->filter()->implode(' — ') ?: null,
    ])->filter();
@endphp
<div class="card shadow-sm mb-3">
    <div class="card-body py-2">
        <div class="row g-2 align-items-center">
            <div class="col-lg-8">
                @if ($infos->isEmpty())
                    <span class="text-muted small">Identité à compléter (sexe, date de naissance, contacts...) via « Modifier l'identité ».</span>
                @else
                    <div class="d-flex flex-wrap gap-3 small">
                        @foreach ($infos as $libelle => $valeur)
                            <span><span class="text-muted">{{ $libelle }} :</span> {{ $valeur }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="col-lg-4 text-lg-end small">
                <span class="text-muted">Devenir :</span>
                @if ($etudiant->situationLibelle() || $etudiant->employeur_actuel)
                    <span class="badge text-bg-light border">{{ $etudiant->situationLibelle() ?? '—' }}</span>
                    @if ($etudiant->employeur_actuel)
                        chez {{ $etudiant->employeur_actuel }}
                    @endif
                    @if ($etudiant->situation_mise_a_jour_le)
                        <span class="text-muted">(au {{ $etudiant->situation_mise_a_jour_le->format('d/m/Y') }})</span>
                    @endif
                @else
                    <span class="text-muted">non renseigné</span>
                @endif
            </div>
        </div>
    </div>
</div>
