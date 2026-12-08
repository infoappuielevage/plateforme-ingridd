{{--
    PDF récapitulatif d'un PV de soutenance (bouton « Télécharger PDF » de
    la fiche, voir PvSoutenanceController::telechargerPdf()).

    Revu le 08/12/2026 pour suivre la nouvelle fiche à l'écran et la fiche
    PDF du dossier étudiant : même sobriété (UN accent bleu #1c4e80 + filet
    orange du logo, le reste en gris ; seul le résultat Admis/Ajourné garde
    une couleur, c'est un statut). Ordre de lecture : carte d'identité avec
    la décision → chiffres clés → informations → mémoire → jury → remise
    du diplôme et de l'attestation → pièces du dossier. Tient sur une page
    dans le cas courant.

    Vue AUTONOME rendue par dompdf : CSS limité (tables, pas de flex/grid).
    counter(pages) n'est pas fiable dans dompdf (affichait « Page 1 / 0 ») :
    le pied n'indique que le numéro de page.

    Variables : $pvSoutenance (filiere, sessionSoutenance, etudiant,
    fichiers chargés), $photoBase64 et $logoBase64 (data URI ou null).
--}}
@php
    $pv = $pvSoutenance;
    $initiales = \Illuminate\Support\Str::upper(mb_substr(trim((string) $pv->prenoms), 0, 1).mb_substr(trim((string) $pv->nom), 0, 1));
    $admis = $pv->decision_jury === \App\Models\PvSoutenance::DECISION_ADMIS;
    $fichiers = $pv->fichiers
        ->sortBy(fn ($f) => $f->role === \App\Models\PvSoutenanceFichier::ROLE_SUPPLEMENTAIRE
            ? 100 + ($f->champSupplementaire?->ordre ?? 0)
            : array_search($f->role, array_keys(\App\Models\PvSoutenanceFichier::ROLES_FIXES), true))
        ->values();
    $deposes = $fichiers->whereNotNull('document_id')->count();
    $infos = array_values(array_filter([
        ['Date de naissance', $pv->date_naissance?->format('d/m/Y')],
        ['Lieu de naissance', $pv->lieu_naissance],
        ['Nationalité', $pv->nationalite],
        ['Contact', $pv->contact_etudiant],
        ['Date de soutenance', $pv->date_soutenance?->format('d/m/Y')],
        ['Session de soutenance', $pv->sessionSoutenance?->libelleAffiche()],
        ["N° d'ordre au registre", $pv->numero_ordre_registre],
        ['Dossier étudiant', $pv->etudiant ? $pv->etudiant->matricule : null],
    ], fn ($i) => filled($i[1])));
    $jury = [
        ['Président du jury', $pv->president_jury],
        ['Directeur de mémoire', $pv->directeur_memoire],
        ['Rapporteur', $pv->rapporteur],
        ['Maître de stage', $pv->maitre_stage],
    ];
    $remises = [
        ['Diplôme', $pv->estDiplomeRetire(), $pv->diplomeRetirantLibelle(), $pv->diplome_date_retrait, $pv->diplome_contact_retirant],
        ['Attestation de succès', $pv->estAttestationSuccesRetiree(), $pv->attestationSuccesRetirantLibelle(), $pv->attestation_succes_date_retrait, $pv->attestation_succes_contact_retirant],
    ];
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
    .initiales { width: 56px; height: 56px; border-radius: 28px; background-color: #f0a04b; color: #ffffff; font-size: 20px; font-weight: 700; text-align: center; line-height: 56px; }
    .photo { width: 56px; height: 56px; border-radius: 6px; border: 2px solid #ffffff; }
    .identite .nom { font-size: 18px; font-weight: 700; }
    .identite .details { font-size: 10px; color: #d6e4f2; margin-top: 4px; }
    .etiquette { display: inline-block; background-color: #2f6aa3; color: #ffffff; border-radius: 3px; padding: 2px 7px; font-size: 9.5px; margin-right: 4px; }
    .decision { text-align: right; }
    .decision .titre { font-size: 8.5px; text-transform: uppercase; letter-spacing: .6px; color: #d6e4f2; }
    .decision .valeur { display: inline-block; margin-top: 3px; border-radius: 4px; padding: 3px 10px; font-size: 13px; font-weight: 700; color: #ffffff; }
    .decision .admis { background-color: #198754; }
    .decision .ajourne { background-color: #c0392b; }

    /* Chiffres clés */
    .chiffres { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 6px; }
    .chiffres td { background-color: #f4f7fb; border: 1px solid #e1e8f0; border-radius: 6px; padding: 8px 10px; text-align: center; width: 25%; }
    .chiffres .valeur { font-size: 16px; font-weight: 700; color: #1c4e80; }
    .chiffres .libelle { font-size: 9px; color: #6b7280; }

    .section { margin: 16px 0 7px; padding-bottom: 4px; border-bottom: 1.5px solid #1c4e80; font-size: 11px; font-weight: 700; color: #1c4e80; text-transform: uppercase; letter-spacing: .5px; }
    .section .compte { float: right; font-size: 9px; color: #8a94a3; font-weight: 400; text-transform: none; letter-spacing: 0; }

    table.infos { width: 100%; border-collapse: collapse; }
    table.infos td { padding: 5px 8px; border-bottom: 1px solid #eef1f5; width: 25%; vertical-align: top; }
    table.infos td.libelle { color: #6b7280; font-size: 9.5px; }
    table.infos td.valeur { font-weight: 700; color: #212529; }

    .theme { background-color: #f4f7fb; border-left: 4px solid #f0a04b; border-radius: 4px; padding: 10px 12px; font-size: 11.5px; font-weight: 700; color: #212529; }
    .theme .complement { margin-top: 5px; font-size: 9.5px; font-weight: 400; color: #6b7280; }

    table.donnees { width: 100%; border-collapse: collapse; }
    table.donnees th { background-color: #1c4e80; color: #ffffff; font-size: 9px; text-transform: uppercase; letter-spacing: .4px; text-align: left; padding: 6px 8px; }
    table.donnees td { padding: 6px 8px; border-bottom: 1px solid #eef1f5; font-size: 10px; vertical-align: top; }
    table.donnees tr:nth-child(even) td { background-color: #f9fbfd; }
    .ok { color: #198754; font-weight: 700; }
    .attente { color: #b7791f; font-weight: 700; }
    .manque { color: #c0392b; }
    .discret { color: #8a94a3; font-size: 9px; }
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
                <td class="type">PV de soutenance<strong>N° {{ $pv->numero_pv }}</strong></td>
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

    {{-- Identité et décision --}}
    <table class="identite">
        <tr>
            <td style="width: 56px;">
                @if ($photoBase64)
                    <img src="{{ $photoBase64 }}" class="photo">
                @else
                    <div class="initiales">{{ $initiales }}</div>
                @endif
            </td>
            <td>
                <div class="nom">{{ \Illuminate\Support\Str::upper($pv->nom) }} {{ $pv->prenoms }}</div>
                <div class="details">
                    <span class="etiquette">{{ $pv->niveauLibelle() }}</span>
                    <span class="etiquette">{{ $pv->filiere?->code ?? '—' }}</span>
                    <span class="etiquette">Registre n° {{ $pv->numero_ordre_registre }}</span>
                </div>
                <div class="details">{{ $pv->filiere?->libelle }}</div>
            </td>
            <td class="decision" style="width: 130px;">
                <div class="titre">Décision du jury</div>
                <div class="valeur {{ $admis ? 'admis' : 'ajourne' }}">{{ $pv->decisionLibelle() }}</div>
            </td>
        </tr>
    </table>

    {{-- Chiffres clés --}}
    <table class="chiffres">
        <tr>
            <td><div class="valeur">{{ $pv->moyenne !== null ? number_format((float) $pv->moyenne, 2, ',', ' ') : '—' }}<span style="font-size: 10px;">/20</span></div><div class="libelle">moyenne</div></td>
            <td><div class="valeur">{{ $pv->mention ? $pv->mentionLibelle() : '—' }}</div><div class="libelle">mention</div></td>
            <td><div class="valeur">{{ $pv->date_soutenance?->format('d/m/Y') ?? '—' }}</div><div class="libelle">date de soutenance</div></td>
            <td><div class="valeur">{{ $deposes }} / {{ $fichiers->count() }}</div><div class="libelle">pièces déposées</div></td>
        </tr>
    </table>

    {{-- Informations --}}
    <div class="section">Informations</div>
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

    {{-- Mémoire --}}
    <div class="section">Mémoire</div>
    <div class="theme">
        {{ $pv->theme ?: '—' }}
        @if ($pv->structure_stage)
            <div class="complement">Structure de stage : <strong>{{ $pv->structure_stage }}</strong></div>
        @endif
    </div>

    {{-- Jury --}}
    <div class="section">Jury</div>
    <table class="infos">
        @foreach (array_chunk($jury, 2) as $paire)
            <tr>
                @foreach ($paire as [$libelle, $valeur])
                    <td class="libelle">{{ $libelle }}</td>
                    <td class="valeur">{!! $valeur ? e($valeur) : '<span class="discret">—</span>' !!}</td>
                @endforeach
            </tr>
        @endforeach
    </table>

    {{-- Remise du diplôme et de l'attestation --}}
    <div class="section">Remise des documents</div>
    <table class="donnees">
        <tr>
            <th style="width: 28%;">Document</th>
            <th style="width: 18%;">Statut</th>
            <th>Retiré par</th>
            <th style="width: 15%;">Date</th>
            <th style="width: 17%;">Contact</th>
        </tr>
        @foreach ($remises as [$libelle, $retire, $par, $date, $contact])
            <tr>
                <td><strong>{{ $libelle }}</strong></td>
                <td>{!! $retire ? '<span class="ok">Retiré</span>' : '<span class="attente">À remettre</span>' !!}</td>
                <td>{{ $retire ? $par : '—' }}</td>
                <td>{{ $retire ? $date?->format('d/m/Y') : '—' }}</td>
                <td>{{ $retire && $contact ? $contact : '—' }}</td>
            </tr>
        @endforeach
    </table>

    {{-- Pièces --}}
    <div class="section">Pièces du dossier <span class="compte">{{ $deposes }} déposée(s) sur {{ $fichiers->count() }}</span></div>
    @if ($fichiers->isEmpty())
        <p class="discret">Aucune pièce prévue pour ce PV.</p>
    @else
        <table class="donnees">
            <tr>
                <th>Pièce</th>
                <th style="width: 18%;">Statut</th>
                <th style="width: 34%;">Fichier</th>
            </tr>
            @foreach ($fichiers as $fichier)
                <tr>
                    <td>{{ $fichier->libelle() }}</td>
                    <td>{!! $fichier->document_id ? '<span class="ok">Déposée</span>' : '<span class="manque">Manquante</span>' !!}</td>
                    <td class="discret">{{ $fichier->document?->nom_original ?? '—' }}</td>
                </tr>
            @endforeach
        </table>
        <p class="discret" style="margin-top: 6px;">Les fichiers eux-mêmes (diplôme, image du registre...) restent consultables depuis la fiche du PV sur la plateforme.</p>
    @endif
</body>
</html>
