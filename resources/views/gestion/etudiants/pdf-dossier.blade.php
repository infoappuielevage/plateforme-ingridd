{{--
    Fiche PDF du dossier étudiant (bouton « Télécharger > Fiche du dossier »
    et archive ZIP, voir EtudiantController::construireFichePdfDossier()).

    Revue le 08/12/2026 (« plus jolie et mieux disposée ») en gardant la
    sobriété demandée auparavant par le client : UN accent bleu (#1c4e80 de
    public/css/style.css) + l'orange du logo en filet, le reste en gris.
    Ordre de lecture : identité (carte avec initiales, situation) → chiffres
    clés → informations personnelles sur 2 colonnes → parcours → stages →
    soutenances & attestations → inscriptions → pièces.

    Vue AUTONOME rendue par dompdf : CSS limité (tables, pas de flex/grid).
    NB : counter(pages) n'est pas fiable dans dompdf (affichait « / 0 ») —
    le pied n'indique donc que le numéro de page.

    Variables : $etudiant (relations chargées), $inscriptions, $piecesIdentite, $logoBase64.
--}}
@php
    $initiales = \Illuminate\Support\Str::upper(mb_substr(trim((string) $etudiant->prenoms), 0, 1).mb_substr(trim((string) $etudiant->nom), 0, 1));
    $infos = [
        ['Sexe', $etudiant->sexeLibelle()],
        ['Nationalité', $etudiant->nationalite],
        ['Date de naissance', $etudiant->date_naissance?->format('d/m/Y')],
        ['Lieu de naissance', $etudiant->lieu_naissance],
        ['Téléphone', collect([$etudiant->telephone, $etudiant->telephone_secondaire])->filter()->implode(' / ') ?: null],
        ['E-mail', $etudiant->email],
        ['Entrée à INGRIDD', $etudiant->annee_entree],
        ["Statut à l'entrée", $etudiant->statutEntreeLibelle()],
        ['N° bibliothèque', $etudiant->matricule_bibliotheque],
        ['Situation connue au', $etudiant->situation_mise_a_jour_le?->format('d/m/Y')],
    ];
    $infos = array_values(array_filter($infos, fn ($i) => filled($i[1])));
    $piecesTotal = $etudiant->fichiers->count();
    $piecesDeposees = $etudiant->fichiers->whereNotNull('document_id')->count();
    $chiffres = [
        [$etudiant->parcours->count(), 'parcours'],
        [$etudiant->parcours->where('statut', \App\Models\EtudiantParcours::STATUT_ACHEVE)->count(), 'diplôme(s) achevé(s)'],
        [$etudiant->stages->count(), 'stage(s)'],
        [$piecesDeposees.' / '.$piecesTotal, 'pièces déposées'],
    ];
    $couleurStatut = fn ($statut) => match ($statut) {
        \App\Models\EtudiantParcours::STATUT_ACHEVE => '#198754',
        \App\Models\EtudiantParcours::STATUT_ABANDON => '#8a94a3',
        default => '#1c7ed6',
    };
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 92px 38px 58px 38px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5px; color: #2b2f36; line-height: 1.35; }

    header { position: fixed; top: -92px; left: 0; right: 0; height: 74px; }
    header table { width: 100%; border-collapse: collapse; }
    header td { padding: 0; vertical-align: middle; }
    header .logo { height: 38px; }
    header .etablissement { font-size: 15px; font-weight: 700; color: #1c4e80; letter-spacing: .5px; }
    header .sous-titre { font-size: 9px; color: #6b7280; }
    header .type { text-align: right; font-size: 9px; color: #6b7280; text-transform: uppercase; letter-spacing: .8px; }
    header .type strong { display: block; font-size: 12px; color: #1c4e80; letter-spacing: .3px; }
    .filet { height: 3px; background-color: #1c4e80; border-bottom: 2px solid #f0a04b; margin-top: 10px; }

    footer { position: fixed; bottom: -58px; left: 0; right: 0; height: 40px; border-top: 1px solid #dde3ea; padding-top: 6px; font-size: 8.5px; color: #8a94a3; }
    footer table { width: 100%; }
    footer td { padding: 0; }
    .numero-page:after { content: "Page " counter(page); }

    /* Carte d'identité */
    .identite { width: 100%; border-collapse: separate; background-color: #1c4e80; border-radius: 8px; margin-bottom: 12px; }
    .identite td { padding: 14px 16px; vertical-align: middle; color: #ffffff; }
    .initiales { width: 52px; height: 52px; border-radius: 26px; background-color: #f0a04b; color: #ffffff; font-size: 19px; font-weight: 700; text-align: center; line-height: 52px; }
    .identite .nom { font-size: 18px; font-weight: 700; }
    .identite .details { font-size: 10px; color: #d6e4f2; margin-top: 3px; }
    .etiquette { display: inline-block; background-color: #2f6aa3; color: #ffffff; border-radius: 3px; padding: 2px 7px; font-size: 9.5px; margin-right: 4px; }
    .situation { text-align: right; }
    .situation .titre { font-size: 8.5px; text-transform: uppercase; letter-spacing: .6px; color: #d6e4f2; }
    .situation .valeur { font-size: 12px; font-weight: 700; color: #ffffff; }
    .situation .employeur { font-size: 10px; color: #ffe0b8; }

    /* Chiffres clés */
    .chiffres { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 6px; }
    .chiffres td { background-color: #f4f7fb; border: 1px solid #e1e8f0; border-radius: 6px; padding: 8px 10px; text-align: center; width: 25%; }
    .chiffres .valeur { font-size: 16px; font-weight: 700; color: #1c4e80; }
    .chiffres .libelle { font-size: 9px; color: #6b7280; }

    /* Sections */
    .section { margin: 16px 0 7px; padding-bottom: 4px; border-bottom: 1.5px solid #1c4e80; font-size: 11px; font-weight: 700; color: #1c4e80; text-transform: uppercase; letter-spacing: .5px; }
    .section .compte { float: right; font-size: 9px; color: #8a94a3; font-weight: 400; text-transform: none; letter-spacing: 0; }

    /* Informations personnelles : 2 colonnes */
    table.infos { width: 100%; border-collapse: collapse; }
    table.infos td { padding: 5px 8px; border-bottom: 1px solid #eef1f5; width: 25%; vertical-align: top; }
    table.infos td.libelle { color: #6b7280; font-size: 9.5px; }
    table.infos td.valeur { font-weight: 700; color: #212529; }

    /* Tableaux */
    table.donnees { width: 100%; border-collapse: collapse; }
    table.donnees th { background-color: #1c4e80; color: #ffffff; font-size: 9px; text-transform: uppercase; letter-spacing: .4px; text-align: left; padding: 6px 8px; }
    table.donnees td { padding: 6px 8px; border-bottom: 1px solid #eef1f5; font-size: 10px; vertical-align: top; }
    table.donnees tr:nth-child(even) td { background-color: #f9fbfd; }
    .pastille { display: inline-block; border-radius: 3px; padding: 1px 6px; color: #ffffff; font-size: 9px; font-weight: 700; }
    .discret { color: #8a94a3; font-size: 9px; }
    .vide { color: #8a94a3; font-style: italic; margin: 4px 0; }
    .ok { color: #198754; font-weight: 700; }
    .manque { color: #c0392b; }
</style>
</head>
<body>
    <header>
        <table>
            <tr>
                @if ($logoBase64)
                    <td style="width: 48px;"><img src="{{ $logoBase64 }}" class="logo"></td>
                @endif
                <td>
                    <div class="etablissement">INGRIDD</div>
                    <div class="sous-titre">Archives &amp; Documents</div>
                </td>
                <td class="type">Fiche du dossier étudiant<strong>{{ $etudiant->matricule }}</strong></td>
            </tr>
        </table>
        <div class="filet"></div>
    </header>

    <footer>
        <table>
            <tr>
                <td>Fiche générée le {{ now()->format('d/m/Y à H:i') }} — plateforme INGRIDD. Document interne.</td>
                <td class="numero-page" style="width: 70px; text-align: right;"></td>
            </tr>
        </table>
    </footer>

    {{-- Identité --}}
    <table class="identite">
        <tr>
            <td style="width: 52px;"><div class="initiales">{{ $initiales }}</div></td>
            <td>
                <div class="nom">{{ \Illuminate\Support\Str::upper($etudiant->nom) }} {{ $etudiant->prenoms }}</div>
                <div class="details">
                    <span class="etiquette">Matricule {{ $etudiant->matricule }}</span>
                    @if ($etudiant->sexeLibelle())<span class="etiquette">{{ $etudiant->sexeLibelle() }}</span>@endif
                    @if ($etudiant->annee_entree)<span class="etiquette">Entré(e) en {{ $etudiant->annee_entree }}</span>@endif
                </div>
            </td>
            <td class="situation" style="width: 34%;">
                <div class="titre">Situation actuelle</div>
                <div class="valeur">{{ $etudiant->situationLibelle() ?? 'Non renseignée' }}</div>
                @if ($etudiant->employeur_actuel)
                    <div class="employeur">{{ $etudiant->employeur_actuel }}</div>
                @endif
            </td>
        </tr>
    </table>

    {{-- Chiffres clés --}}
    <table class="chiffres">
        <tr>
            @foreach ($chiffres as [$valeur, $libelle])
                <td><div class="valeur">{{ $valeur }}</div><div class="libelle">{{ $libelle }}</div></td>
            @endforeach
        </tr>
    </table>

    {{-- Informations personnelles --}}
    <div class="section">Informations personnelles</div>
    @if ($infos === [])
        <p class="vide">Aucune information complémentaire renseignée.</p>
    @else
        <table class="infos">
            @foreach (array_chunk($infos, 2) as $paire)
                <tr>
                    @foreach ($paire as [$libelle, $valeur])
                        <td class="libelle">{{ $libelle }}</td>
                        <td class="valeur">{{ $valeur }}</td>
                    @endforeach
                    @if (count($paire) === 1)
                        <td></td><td></td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endif

    {{-- Parcours --}}
    <div class="section">Parcours à INGRIDD <span class="compte">{{ $etudiant->parcours->count() }} parcours</span></div>
    @if ($etudiant->parcours->isEmpty())
        <p class="vide">Aucun parcours renseigné.</p>
    @else
        <table class="donnees">
            <thead>
                <tr><th>Diplôme</th><th>Filière</th><th>Années</th><th>Statut</th><th>Soutenance</th><th>Retrait du diplôme</th></tr>
            </thead>
            <tbody>
                @foreach ($etudiant->parcours as $parcours)
                    <tr>
                        <td><strong>{{ \App\Models\EtudiantParcours::DIPLOMES[$parcours->diplome] ?? $parcours->diplome }}</strong>
                            @if ($parcours->observation)<div class="discret">{{ \Illuminate\Support\Str::limit($parcours->observation, 80) }}</div>@endif
                        </td>
                        <td>{{ $parcours->filiere?->libelle ?? '—' }}</td>
                        <td>{{ $parcours->periode() }}</td>
                        <td><span class="pastille" style="background-color: {{ $couleurStatut($parcours->statut) }};">{{ $parcours->statutLibelle() }}</span></td>
                        <td>
                            {{ $parcours->dateSoutenanceEffective()?->format('d/m/Y') ?? '—' }}
                            @if ($parcours->pvSoutenance?->mention)<div class="discret">{{ $parcours->pvSoutenance->mentionLibelle() }}</div>@endif
                        </td>
                        <td>{{ $parcours->dateRetraitEffective()?->format('d/m/Y') ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Stages --}}
    @if ($etudiant->stages->isNotEmpty())
        <div class="section">Stages <span class="compte">{{ $etudiant->stages->count() }} stage(s)</span></div>
        <table class="donnees">
            <thead><tr><th>Structure d'accueil</th><th>Lieu</th><th>Période</th></tr></thead>
            <tbody>
                @foreach ($etudiant->stages as $stage)
                    <tr><td><strong>{{ $stage->structure }}</strong></td><td>{{ $stage->lieu ?? '—' }}</td><td>{{ $stage->periode() }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Soutenances & attestations --}}
    @if ($etudiant->pvSoutenances->isNotEmpty() || $etudiant->attestations->isNotEmpty())
        <div class="section">Soutenances &amp; attestations</div>
        <table class="donnees">
            <thead><tr><th>Document</th><th>Référence</th><th>Date</th></tr></thead>
            <tbody>
                @foreach ($etudiant->pvSoutenances as $pv)
                    <tr>
                        <td>PV de soutenance — {{ $pv->niveauLibelle() }}@if ($pv->mention) <span class="discret">({{ $pv->mentionLibelle() }})</span>@endif</td>
                        <td>{{ $pv->numero_pv ? 'PV n° '.$pv->numero_pv : '—' }}</td>
                        <td>{{ $pv->date_soutenance?->format('d/m/Y') ?? '—' }}</td>
                    </tr>
                @endforeach
                @foreach ($etudiant->attestations as $attestation)
                    <tr>
                        <td>{{ $attestation->sousTypeDocument?->libelle ?? 'Attestation' }}</td>
                        <td>{{ $attestation->numero ? 'n° '.$attestation->numero : '—' }}</td>
                        <td>{{ $attestation->date_delivrance?->format('d/m/Y') ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Inscriptions --}}
    <div class="section">Inscriptions par année académique <span class="compte">{{ $inscriptions->count() }} inscription(s)</span></div>
    @if ($inscriptions->isEmpty())
        <p class="vide">Aucune inscription enregistrée.</p>
    @else
        <table class="donnees">
            <thead><tr><th>Année académique</th><th>Niveau</th><th>Filière</th></tr></thead>
            <tbody>
                @foreach ($inscriptions as $inscription)
                    <tr>
                        <td><strong>{{ $inscription->anneeAcademique?->libelle ?? '—' }}</strong></td>
                        <td>{{ $inscription->niveau?->libelle ?? '—' }}</td>
                        <td>{{ $inscription->filiere?->libelle ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Pièces --}}
    <div class="section">Pièces du dossier <span class="compte">{{ $piecesDeposees }} déposée(s) sur {{ $piecesTotal }}</span></div>
    @if ($piecesTotal === 0)
        <p class="vide">Aucune pièce attendue.</p>
    @else
        @php
            $groupes = collect([['Pièces d\'identité', $piecesIdentite]]);
            foreach ($inscriptions as $inscription) {
                $pieces = $etudiant->fichiers->where('etudiant_inscription_id', $inscription->id)
                    ->sortBy(fn ($f) => $f->typePieceEtudiant?->ordre ?? PHP_INT_MAX);
                if ($pieces->isNotEmpty()) {
                    $groupes->push(['Pièces '.($inscription->anneeAcademique?->libelle ?? ''), $pieces]);
                }
            }
        @endphp
        <table class="donnees">
            <thead><tr><th style="width: 42%;">Pièce</th><th style="width: 16%;">Statut</th><th>Fichier</th></tr></thead>
            <tbody>
                @foreach ($groupes as [$titre, $pieces])
                    @if ($pieces->isNotEmpty())
                        <tr><td colspan="3" style="background-color: #eef3f9; font-weight: 700; color: #1c4e80; font-size: 9.5px;">{{ $titre }}</td></tr>
                        @foreach ($pieces as $fichier)
                            <tr>
                                <td>{{ $fichier->libelle() }}</td>
                                <td>@if ($fichier->estRemplie())<span class="ok">✓ Déposée</span>@else<span class="manque">✗ Manquante</span>@endif</td>
                                <td class="discret">{{ $fichier->document?->nom_original ?? '—' }}</td>
                            </tr>
                        @endforeach
                    @endif
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
