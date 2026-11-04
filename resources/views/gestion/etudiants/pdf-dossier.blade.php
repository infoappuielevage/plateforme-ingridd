{{--
    Fiche d'identité PDF incluse dans l'archive ZIP du dossier étudiant —
    demande explicite du client ("telecharger le dossier d'un etudiant avec
    tout ses information dans un fichier zip"), voir le docblock d'App\Http\
    Controllers\EtudiantController::telechargerZip().

    Design SOBRE (demande explicite du client, d'abord "rendre les pdf plus
    jolie et bien designé", PUIS précisé "pour les couleur je parlais de
    fichier pdf générer pour dossier etudiant et soutenance" — donc moins de
    couleur que la première version, qui reprenait les 4 teintes de section
    de l'application) : un SEUL accent (--bs-primary #1c4e80 de public/css/
    style.css), utilisé avec parcimonie (filet sous l'entête, titre, filet
    sous chaque intitulé de section) ; le reste du document reste en
    noir/gris (texte, tableaux à en-tête gris clair) plutôt que les blocs de
    section colorés et les 5 teintes de badge niveau de la version précédente.

    Vue AUTONOME (pas de @extends('layouts.gestion')) : rendue par dompdf
    (barryvdh/laravel-dompdf), pas par un navigateur — CSS volontairement
    limité au sous-ensemble que dompdf sait interpréter (tables/blocs
    simples, pas de flex/grid, pas de classes Bootstrap). `counter(pages)`
    dans le pied de page est une extension propre à dompdf (pas du CSS
    standard), documentée dans son wiki pour la pagination.

    Variables attendues : $etudiant, $inscriptions (triées de la plus
    récente à la plus ancienne), $piecesIdentite, $logoBase64 (chaîne
    "data:image/...;base64,..." ou null).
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

    /* ===== Carte d'identité ===== */
    .carte-identite { background-color: #f8f9fa; border: 1px solid #e4e9f0; border-radius: 4px; padding: 14px 18px; margin-bottom: 18px; }
    .carte-identite h1 { font-size: 18px; color: #212529; margin: 0 0 2px; }
    .carte-identite .matricule { color: #6b7280; font-size: 11px; }

    /* ===== En-têtes de section : texte + simple filet, un seul accent (voir le docblock ci-dessus) ===== */
    .section { font-size: 12px; font-weight: 700; color: #212529; text-transform: uppercase; letter-spacing: .3px; padding-bottom: 4px; margin: 18px 0 8px; border-bottom: 1.5px solid #1c4e80; }

    table.donnees { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    table.donnees th, table.donnees td { border: 1px solid #e4e9f0; padding: 6px 9px; text-align: left; font-size: 10.5px; }
    table.donnees th { background-color: #f1f3f5; color: #212529; font-weight: 700; }
    table.donnees tr:nth-child(even) td { background-color: #fafbfc; }

    .statut-deposee { color: #198754; font-weight: 700; }
    .statut-manquante { color: #adb5bd; }
    .vide { color: #adb5bd; font-style: italic; }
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
                    <td class="document-type">Dossier étudiant</td>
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
        <h1>{{ $etudiant->nomComplet() }}</h1>
        <div class="matricule">Matricule {{ $etudiant->matricule }}</div>
    </div>

    <div class="section">Historique des inscriptions</div>
    @if ($inscriptions->isEmpty())
        <p class="vide">Aucune inscription enregistrée.</p>
    @else
        <table class="donnees">
            <thead>
                <tr><th>Année académique</th><th>Niveau</th><th>Filière</th></tr>
            </thead>
            <tbody>
                @foreach ($inscriptions as $inscription)
                    <tr>
                        <td>{{ $inscription->anneeAcademique?->libelle ?? '—' }}</td>
                        <td>{{ $inscription->niveau?->libelle ?? '—' }}</td>
                        <td>{{ $inscription->filiere?->libelle ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="section">Pièces d'identité</div>
    @if ($piecesIdentite->isEmpty())
        <p class="vide">Aucune pièce attendue.</p>
    @else
        <table class="donnees">
            <thead>
                <tr><th>Pièce</th><th>Statut</th><th>Fichier</th></tr>
            </thead>
            <tbody>
                @foreach ($piecesIdentite as $fichier)
                    <tr>
                        <td>{{ $fichier->libelle() }}</td>
                        <td>
                            @if ($fichier->estRemplie())
                                <span class="statut-deposee">Déposée</span>
                            @else
                                <span class="statut-manquante">Manquante</span>
                            @endif
                        </td>
                        <td>{{ $fichier->document?->nom_original ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @foreach ($inscriptions as $inscription)
        @php
            $pieces = $etudiant->fichiers
                ->where('etudiant_inscription_id', $inscription->id)
                ->sortBy(fn ($f) => $f->typePieceEtudiant?->ordre ?? PHP_INT_MAX);
        @endphp
        @if ($pieces->isNotEmpty())
            <div class="section">Pièces — {{ $inscription->anneeAcademique?->libelle ?? 'Année inconnue' }}</div>
            <table class="donnees">
                <thead>
                    <tr><th>Pièce</th><th>Statut</th><th>Fichier</th></tr>
                </thead>
                <tbody>
                    @foreach ($pieces as $fichier)
                        <tr>
                            <td>{{ $fichier->libelle() }}</td>
                            <td>
                                @if ($fichier->estRemplie())
                                    <span class="statut-deposee">Déposée</span>
                                @else
                                    <span class="statut-manquante">Manquante</span>
                                @endif
                            </td>
                            <td>{{ $fichier->document?->nom_original ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach
</body>
</html>
