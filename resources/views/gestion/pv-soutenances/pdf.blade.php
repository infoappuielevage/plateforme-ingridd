{{--
    PDF récapitulatif d'un PV de soutenance — demande explicite du client
    ("pour le PV de soutenance... prepare un fichier qui puissent prendre en
    compte tout les informations de l'etudiant en pdf"), voir le docblock
    d'App\Http\Controllers\PvSoutenanceController::telechargerPdf().

    Design SOBRE (demande explicite du client, d'abord "rendre les pdf plus
    jolie et bien designé", PUIS précisé "pour les couleur je parlais de
    fichier pdf générer pour dossier etudiant et soutenance" — donc moins de
    couleur que la première version, qui reprenait 4 teintes de section +
    5 teintes de badge niveau) — EXACT MIROIR du traitement appliqué à
    resources/views/gestion/etudiants/pdf-dossier.blade.php : un SEUL accent
    (--bs-primary #1c4e80 de public/css/style.css), le reste du document en
    noir/gris. Les badges niveau (5 couleurs) disparaissent — le niveau est
    déjà écrit en toutes lettres dans le sous-titre, la couleur n'y ajoutait
    qu'une décoration. Seul le résultat (Admis/Ajourné) garde une couleur,
    volontairement : c'est une information de statut, pas une décoration, et
    elle ne mobilise que deux teintes (vert/rouge), en texte seul, sans fond.

    Vue AUTONOME (pas de @extends('layouts.gestion')) : rendue par dompdf
    (barryvdh/laravel-dompdf), pas par un navigateur — CSS volontairement
    limité au sous-ensemble que dompdf sait interpréter. `counter(pages)`
    dans le pied de page est une extension propre à dompdf.

    Variables attendues : $pvSoutenance (avec filiere/sessionSoutenance déjà
    chargées), $photoBase64 et $logoBase64 (chaînes "data:image/...;base64,..."
    ou null).
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 95px 36px 60px 36px; }

    body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #2b2f36; }

    /* ===== Entête / pied de page fixes (répétés sur chaque page, voir @page ci-dessus) ===== */
    header { position: fixed; top: -95px; left: 0; right: 0; height: 75px; }
    .bandeau { background-color: #ffffff; border-bottom: 1.5px solid #1c4e80; padding: 14px 0 10px; }
    .bandeau table { width: 100%; }
    .bandeau td { border: none; padding: 0; vertical-align: middle; }
    .bandeau img.logo { height: 34px; }
    .bandeau .etablissement { font-size: 14px; font-weight: 700; color: #212529; }
    .bandeau .document-type { font-size: 10px; text-align: right; color: #6b7280; text-transform: uppercase; letter-spacing: .5px; }

    footer { position: fixed; bottom: -60px; left: 0; right: 0; height: 50px; border-top: 1px solid #dde3ea; padding-top: 6px; font-size: 9px; color: #8a94a3; }
    footer table { width: 100%; }
    footer td { border: none; padding: 0; }
    .pagination:after { content: "Page " counter(page) " / " counter(pages); }

    /* ===== Carte d'identité (avec photo) ===== */
    .carte-identite { background-color: #f8f9fa; border: 1px solid #e4e9f0; border-radius: 4px; padding: 14px 18px; margin-bottom: 18px; }
    .carte-identite table { width: 100%; }
    .carte-identite td { border: none; padding: 0; vertical-align: middle; }
    .photo { width: 64px; height: 64px; object-fit: cover; border: 1px solid #dde3ea; border-radius: 4px; }
    .carte-identite h1 { font-size: 18px; color: #212529; margin: 0 0 4px; }
    .carte-identite .sous-titre { color: #6b7280; font-size: 11px; }

    /* Résultat uniquement (voir le docblock ci-dessus) : statut, pas décoration — texte seul, sans fond coloré. */
    .resultat-admis { color: #198754; font-weight: 700; }
    .resultat-ajourne { color: #c92a2a; font-weight: 700; }

    /* ===== En-têtes de section : texte + simple filet, un seul accent ===== */
    .section { font-size: 12px; font-weight: 700; color: #212529; text-transform: uppercase; letter-spacing: .3px; padding-bottom: 4px; margin: 18px 0 8px; border-bottom: 1.5px solid #1c4e80; }

    table.champs { width: 100%; border-collapse: collapse; }
    table.champs td { border: none; padding: 4px 9px; vertical-align: top; }
    table.champs tr:nth-child(even) td { background-color: #fafbfc; }
    table.champs td.libelle { color: #6b7280; width: 180px; font-weight: 700; }

    .pied-section { margin-top: 24px; font-size: 9px; color: #adb5bd; }
</style>
</head>
<body>
    <header>
        <div class="bandeau">
            <table>
                <tr>
                    @if ($logoBase64)
                        <td style="width: 44px;"><img src="{{ $logoBase64 }}" class="logo"></td>
                    @endif
                    <td class="etablissement">INGRIDD</td>
                    <td class="document-type">PV de soutenance</td>
                </tr>
            </table>
        </div>
    </header>

    <footer>
        <table>
            <tr>
                <td>Document généré automatiquement le {{ now()->format('d/m/Y à H:i') }} — plateforme INGRIDD.</td>
                <td class="pagination" style="width: 90px; text-align: right;"></td>
            </tr>
        </table>
    </footer>

    <div class="carte-identite">
        <table>
            <tr>
                @if ($photoBase64)
                    <td style="width: 80px;"><img src="{{ $photoBase64 }}" class="photo"></td>
                @endif
                <td>
                    <h1>{{ $pvSoutenance->nomComplet() }}</h1>
                    <div class="sous-titre">
                        {{ $pvSoutenance->niveauLibelle() }} — {{ $pvSoutenance->filiere?->libelle }} — N° PV {{ $pvSoutenance->numero_pv }}
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">Identité de l'étudiant</div>
    <table class="champs">
        <tr><td class="libelle">Nom</td><td>{{ $pvSoutenance->nom }}</td></tr>
        <tr><td class="libelle">Prénoms</td><td>{{ $pvSoutenance->prenoms }}</td></tr>
        <tr><td class="libelle">Date de naissance</td><td>{{ $pvSoutenance->date_naissance?->format('d/m/Y') ?? '—' }}</td></tr>
        <tr><td class="libelle">Lieu de naissance</td><td>{{ $pvSoutenance->lieu_naissance ?? '—' }}</td></tr>
        <tr><td class="libelle">Nationalité</td><td>{{ $pvSoutenance->nationalite ?? '—' }}</td></tr>
        <tr><td class="libelle">Contact</td><td>{{ $pvSoutenance->contact_etudiant ?? '—' }}</td></tr>
    </table>

    <div class="section">Soutenance</div>
    <table class="champs">
        <tr><td class="libelle">Niveau</td><td>{{ $pvSoutenance->niveauLibelle() }}</td></tr>
        <tr><td class="libelle">Filière</td><td>{{ $pvSoutenance->filiere?->libelle ?? '—' }}</td></tr>
        <tr><td class="libelle">Session de soutenance</td><td>{{ $pvSoutenance->sessionSoutenance?->libelle ?? '—' }}</td></tr>
        <tr><td class="libelle">Date de soutenance</td><td>{{ $pvSoutenance->date_soutenance?->format('d/m/Y') ?? '—' }}</td></tr>
        <tr><td class="libelle">N° d'ordre (registre)</td><td>{{ $pvSoutenance->numero_ordre_registre ?? '—' }}</td></tr>
        <tr><td class="libelle">N° PV</td><td>{{ $pvSoutenance->numero_pv }}</td></tr>
        <tr><td class="libelle">Thème</td><td>{{ $pvSoutenance->theme ?? '—' }}</td></tr>
        <tr><td class="libelle">Structure de stage</td><td>{{ $pvSoutenance->structure_stage ?? '—' }}</td></tr>
    </table>

    <div class="section">Jury</div>
    <table class="champs">
        <tr><td class="libelle">Président du jury</td><td>{{ $pvSoutenance->president_jury ?? '—' }}</td></tr>
        <tr><td class="libelle">Directeur de mémoire</td><td>{{ $pvSoutenance->directeur_memoire ?? '—' }}</td></tr>
        <tr><td class="libelle">Rapporteur</td><td>{{ $pvSoutenance->rapporteur ?? '—' }}</td></tr>
        <tr><td class="libelle">Maître de stage</td><td>{{ $pvSoutenance->maitre_stage ?? '—' }}</td></tr>
    </table>

    <div class="section">Résultat</div>
    <table class="champs">
        <tr>
            <td class="libelle">Décision</td>
            <td>
                <span class="{{ $pvSoutenance->decision_jury === \App\Models\PvSoutenance::DECISION_ADMIS ? 'resultat-admis' : 'resultat-ajourne' }}">
                    {{ $pvSoutenance->decisionLibelle() }}
                </span>
            </td>
        </tr>
        <tr><td class="libelle">Moyenne</td><td>{{ $pvSoutenance->moyenne ?? '—' }}</td></tr>
        <tr><td class="libelle">Mention</td><td>{{ $pvSoutenance->mention ? $pvSoutenance->mentionLibelle() : '—' }}</td></tr>
    </table>

    <div class="section">Retrait du diplôme</div>
    <table class="champs">
        <tr>
            <td class="libelle">Statut</td>
            <td>{{ $pvSoutenance->estDiplomeRetire() ? 'Retiré le '.$pvSoutenance->diplome_date_retrait->format('d/m/Y') : 'Non retiré' }}</td>
        </tr>
        @if ($pvSoutenance->estDiplomeRetire())
            <tr><td class="libelle">Retiré par</td><td>{{ $pvSoutenance->diplomeRetirantLibelle() }}</td></tr>
            @if ($pvSoutenance->diplome_contact_retirant)
                <tr><td class="libelle">Contact</td><td>{{ $pvSoutenance->diplome_contact_retirant }}</td></tr>
            @endif
        @endif
    </table>

    <div class="section">Retrait de l'attestation de succès</div>
    <table class="champs">
        <tr>
            <td class="libelle">Statut</td>
            <td>{{ $pvSoutenance->estAttestationSuccesRetiree() ? 'Retirée le '.$pvSoutenance->attestation_succes_date_retrait->format('d/m/Y') : 'Non retirée' }}</td>
        </tr>
        @if ($pvSoutenance->estAttestationSuccesRetiree())
            <tr><td class="libelle">Retirée par</td><td>{{ $pvSoutenance->attestationSuccesRetirantLibelle() }}</td></tr>
            @if ($pvSoutenance->attestation_succes_contact_retirant)
                <tr><td class="libelle">Contact</td><td>{{ $pvSoutenance->attestation_succes_contact_retirant }}</td></tr>
            @endif
        @endif
    </table>

    <p class="pied-section">Les pièces jointes (diplôme, image du registre...) ne sont pas incluses dans ce PDF ; elles restent disponibles depuis la fiche du PV sur la plateforme.</p>
</body>
</html>
