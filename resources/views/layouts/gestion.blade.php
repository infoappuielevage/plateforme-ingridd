{{--
    Layout principal (sidebar + topbar) de l'espace de gestion — remplace le
    panneau Filament, sur demande explicite du client ("je ne veux plus
    utiliser Filament, trop complexe à modifier"), par du Blade + Bootstrap
    classique, plus simple à reprendre soi-même.

    Repris à l'identique (mêmes classes CSS, même style.css — voir
    public/css/style.css, copié tel quel) du projet "bibliothèque numérique"
    du client (ingridd-biblio), qu'il a désigné comme référence visuelle :
    même sidebar bleu marine/orange, même topbar, mêmes cartes statistiques.
    Seuls les liens du menu changent, pour refléter les écrans propres à
    cette plateforme (documents d'archives, pas un catalogue de bibliothèque).

    La visibilité de chaque lien suit exactement les mêmes droits que
    l'ancien panneau Filament (voir App\Support\ResourceAccess) : rien ne
    change côté permissions, seul l'habillage change.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    {{-- Nécessaire pour les requêtes fetch() JS de resources/views/partials/notifications-push.blade.php (abonnement/désabonnement Web Push) — absent jusqu'ici, aucun script JS "maison" n'en avait besoin avant. --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if (config('webpush.public_key'))
        <meta name="vapid-public-key" content="{{ config('webpush.public_key') }}">
    @endif
    <title>@yield('title', 'Tableau de bord') - {{ $parametresGlobaux->nom_application }}</title>
    <script>
        (function () {
            const theme = localStorage.getItem('ingridd-theme') || 'light';
            document.documentElement.setAttribute('data-bs-theme', theme);
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    {{-- ?v= : force le navigateur à recharger la feuille de style après chaque mise à jour. --}}
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ is_file(public_path('css/style.css')) ? filemtime(public_path('css/style.css')) : 1 }}">
    @stack('styles')
</head>
<body>

@php
    $utilisateurConnecte = auth()->user();

    // Cloche de notifications (voir App\Http\Controllers\NotificationController
    // et resources/views/gestion/notifications/index.blade.php) — demande
    // explicite du client. Les 8 plus récentes seulement ici (même limite
    // que "Documents récemment ajoutés" sur le tableau de bord) : la liste
    // complète, paginée, reste à "Voir toutes mes notifications" plus bas
    // dans le menu déroulant.
    $notificationsRecentes = $utilisateurConnecte->notifications()->latest()->limit(8)->get();
    $nombreNotificationsNonLues = $utilisateurConnecte->unreadNotifications()->count();

    // Menu "Secrétariat" : une entrée par type de document "épinglé" (voir
    // App\Models\TypeDocument::$epingle_secretariat) — remplace l'ancien
    // menu Filament construit dans AdminPanelProvider, désormais piloté
    // entièrement par ce référentiel plutôt que par du code. Recalculé à
    // chaque requête (pas de cache), même choix que l'ancienne version : ce
    // menu change rarement, et un administrateur qui épingle un nouveau
    // type doit le voir apparaître immédiatement, sans redéploiement.
    //
    // Un type qui a des sous-types actifs ET les champs "Diplôme" (Attestation,
    // aujourd'hui) reçoit une entrée PAR sous-type plutôt qu'une entrée
    // globale — mêmes raisons que l'ancien menu Filament ("il y'a plusieurs
    // types d'attestation").
    $elementsSecretariat = collect();

    if (\App\Support\ResourceAccess::can('documents', 'view')) {
        // `actif` en plus de `epingle_secretariat` (même filtre que
        // App\Support\MenuDocuments pour le sous-menu "Types de documents")
        // : désactiver un type depuis Administration > Référentiels > Types
        // de documents doit aussi faire disparaître son raccourci
        // Secrétariat, pas seulement l'empêcher d'apparaître pour un NOUVEAU
        // document — sinon le raccourci resterait affiché pour un type que
        // le client a justement dit ne plus vouloir voir "pour le moment".
        foreach (\App\Models\TypeDocument::query()->where('epingle_secretariat', true)->where('actif', true)->orderBy('ordre')->get() as $typeEpingle) {
            $sousTypesActifs = $typeEpingle->champs_diplome_actifs
                ? $typeEpingle->sousTypes()->where('actif', true)->get()
                : collect();

            if ($sousTypesActifs->isNotEmpty()) {
                foreach ($sousTypesActifs as $sousType) {
                    $elementsSecretariat->push([
                        'libelle' => "{$typeEpingle->libelle} — {$sousType->libelle}",
                        'url' => route('gestion.secretariat', ['code' => $typeEpingle->code, 'sousType' => $sousType->id]),
                        'actif' => request()->routeIs('gestion.secretariat')
                            && request()->route('code') === $typeEpingle->code
                            && (int) request()->route('sousType') === $sousType->id,
                    ]);
                }

                continue;
            }

            $elementsSecretariat->push([
                'libelle' => $typeEpingle->libelle,
                'url' => route('gestion.secretariat', ['code' => $typeEpingle->code]),
                'actif' => request()->routeIs('gestion.secretariat')
                    && request()->route('code') === $typeEpingle->code
                    && request()->route('sousType') === null,
            ]);
        }
    }

    // Référentiels : "Types de documents" a son propre contrôleur/ses propres
    // routes (voir App\Http\Controllers\TypeDocumentController), les trois
    // autres partagent App\Http\Controllers\ReferentielController — d'où le
    // slug de route ("referentiel") parfois différent de la clé
    // ResourceAccess ("annees-academiques" vs "annees_academiques").
    // Sous-menu "Types de documents" (sous "Documents" ci-dessous) : voir
    // App\Support\MenuDocuments pour la construction complète (regroupements
    // visuels type "PV", seau "Autres types"...). Différent du menu
    // "Secrétariat" ci-dessus (qui ne montre que les types épinglés, et ne
    // déplie que ceux ayant les champs "Diplôme" actifs) : ici, TOUS les
    // types actifs apparaissent — deux usages différents (accès rapide
    // "guichet" vs navigation complète du référentiel), pas une duplication.
    $menuTypesDocuments = \App\Support\ResourceAccess::can('documents', 'view')
        ? \App\Support\MenuDocuments::elements()
        : collect();

    $elementsReferentiels = collect([
        ['cle' => 'types_documents', 'icone' => 'bi-tags-fill', 'label' => 'Types de documents', 'url' => route('gestion.types-documents.index'), 'actif' => request()->routeIs('gestion.types-documents.*')],
        ['cle' => 'filieres', 'icone' => 'bi-diagram-3-fill', 'label' => 'Filières', 'url' => route('gestion.referentiels.index', ['referentiel' => 'filieres']), 'actif' => request()->routeIs('gestion.referentiels.*') && request()->route('referentiel') === 'filieres'],
        ['cle' => 'niveaux', 'icone' => 'bi-bar-chart-steps', 'label' => 'Niveaux', 'url' => route('gestion.referentiels.index', ['referentiel' => 'niveaux']), 'actif' => request()->routeIs('gestion.referentiels.*') && request()->route('referentiel') === 'niveaux'],
        ['cle' => 'annees_academiques', 'icone' => 'bi-calendar-range-fill', 'label' => 'Années académiques', 'url' => route('gestion.referentiels.index', ['referentiel' => 'annees-academiques']), 'actif' => request()->routeIs('gestion.referentiels.*') && request()->route('referentiel') === 'annees-academiques'],
        ['cle' => 'grades', 'icone' => 'bi-award-fill', 'label' => 'Grades (enseignants)', 'url' => route('gestion.referentiels.index', ['referentiel' => 'grades']), 'actif' => request()->routeIs('gestion.referentiels.*') && request()->route('referentiel') === 'grades'],
        ['cle' => 'champs_supplementaires', 'icone' => 'bi-file-earmark-plus-fill', 'label' => 'Champs supplémentaires', 'url' => route('gestion.champs-supplementaires.index'), 'actif' => request()->routeIs('gestion.champs-supplementaires.*')],
        ['cle' => 'types_pieces_etudiants', 'icone' => 'bi-folder2-open', 'label' => 'Types de pièces (étudiant)', 'url' => route('gestion.types-pieces-etudiants.index'), 'actif' => request()->routeIs('gestion.types-pieces-etudiants.*')],
        ['cle' => 'types_pieces_personnel', 'icone' => 'bi-folder2-open', 'label' => 'Types de pièces (personnel)', 'url' => route('gestion.types-pieces-personnel.index'), 'actif' => request()->routeIs('gestion.types-pieces-personnel.*')],
        ['cle' => 'types_pieces_enseignant', 'icone' => 'bi-folder2-open', 'label' => 'Types de pièces (enseignant)', 'url' => route('gestion.types-pieces-enseignant.index'), 'actif' => request()->routeIs('gestion.types-pieces-enseignant.*')],
        // Référentiel des types de fiche de renseignement (voir le docblock
        // du groupe "Document INGRIDD" plus bas pour "Fiches de
        // renseignement" elle-même) — même emplacement que les trois
        // "Types de pièces" ci-dessus (un référentiel administrable).
        ['cle' => 'types_fiches_renseignement', 'icone' => 'bi-folder2-open', 'label' => 'Types de fiches de renseignement', 'url' => route('gestion.types-fiche-renseignement.index'), 'actif' => request()->routeIs('gestion.types-fiche-renseignement.*')],
        // Référentiel des types de document divers (voir le docblock du
        // groupe "Document INGRIDD" plus bas pour "Autres documents"
        // elle-même) — même emplacement/principe que "Types de fiches de
        // renseignement" ci-dessus.
        ['cle' => 'types_autres_documents', 'icone' => 'bi-folder2-open', 'label' => 'Types de documents divers', 'url' => route('gestion.types-autres-documents.index'), 'actif' => request()->routeIs('gestion.types-autres-documents.*')],
        ['cle' => 'types_depenses', 'icone' => 'bi-credit-card-2-front-fill', 'label' => 'Catégories de dépenses', 'url' => route('gestion.types-depenses.index'), 'actif' => request()->routeIs('gestion.types-depenses.*')],
        ['cle' => 'types_contrats', 'icone' => 'bi-vector-pen', 'label' => 'Catégories de contrats', 'url' => route('gestion.types-contrats.index'), 'actif' => request()->routeIs('gestion.types-contrats.*')],
        // Référentiel des catégories de congés (voir le docblock du groupe
        // "Ressources humaines" plus bas pour "Gestion des congés" elle-même)
        // — même emplacement/principe que "Catégories de dépenses" ci-dessus.
        ['cle' => 'types_conges', 'icone' => 'bi-calendar2-x', 'label' => 'Catégories de congés', 'url' => route('gestion.types-conges.index'), 'actif' => request()->routeIs('gestion.types-conges.*')],
    ])->filter(fn (array $ref) => \App\Support\ResourceAccess::can($ref['cle'], 'view'));

    // Lien direct de la sidebar vers "Gestion des dépenses" (voir plus bas) :
    // mène directement à la première catégorie active plutôt qu'à la route
    // d'accueil "/depenses" (simple redirection) — même raison que le lien
    // "Gestion des recettes" ci-dessous (évite un aller-retour HTTP inutile).
    // null si aucune catégorie active n'existe encore (base pas encore
    // seedée) : le lien est alors simplement masqué (voir plus bas).
    $premiereCategorieDepense = \App\Support\ResourceAccess::can('depenses', 'view')
        ? \App\Models\TypeDepense::query()->where('actif', true)->orderBy('ordre')->first()
        : null;

    // Lien direct de la sidebar vers "Gestion des congés" (voir plus bas) —
    // EXACT MIROIR de $premiereCategorieDepense ci-dessus, même raison (évite
    // un aller-retour HTTP inutile vers la route d'accueil "/conges").
    $premiereCategorieConge = \App\Support\ResourceAccess::can('conges', 'view')
        ? \App\Models\TypeConge::query()->where('actif', true)->orderBy('ordre')->first()
        : null;

    // Lien direct de la sidebar vers "Gestion des contrats" — contrairement
    // à $premiereCategorieDepense ci-dessus, pointe maintenant vers "Tous
    // les contrats" (gestion.contrats.tous, voir
    // App\Http\Controllers\ContratController::tous()) plutôt que vers une
    // catégorie arbitraire : un utilisateur qui vient de créer un contrat
    // dans une catégorie donnée, puis reclique sur "Gestion des contrats"
    // dans le menu, atterrissait sur la PREMIÈRE catégorie par `ordre` —
    // pas forcément la sienne — et pouvait croire que son contrat avait
    // disparu si cette première catégorie était vide (signalé par le
    // client). Simple booléen désormais (pas besoin de charger une
    // catégorie particulière) : masqué seulement si l'utilisateur n'a pas
    // le droit de voir les contrats du tout.
    $peutVoirContrats = \App\Support\ResourceAccess::can('contrats', 'view');

    // Vers quel écran la sidebar doit pointer quand on est sur
    // `documents.voir` (aperçu d'un document, route hors du préfixe
    // "gestion." — voir le commentaire juste avant le lien "Tous les
    // documents" ci-dessous) — demande explicite du client ("on clique sur
    // un fichier excel dans les recettes pour voir, ça renvoie au niveau
    // des documents") : avant, CE lien restait le seul repère actif pour
    // N'IMPORTE QUEL document prévisualisé, y compris un document d'un
    // écran dédié (Recettes, Contrats, PV de soutenance...), ce qui donnait
    // l'impression trompeuse d'avoir quitté ce module pour "Documents".
    // Résolu ici via App\Support\TypesEcranDedie::ressourcePourCode() (déjà
    // utilisée ailleurs pour la même distinction, voir
    // DocumentController::abortSiEcranDedie()) : null pour un document
    // réellement générique, auquel cas "Tous les documents" reste le repli
    // (comportement inchangé pour ce cas-là).
    $ressourceDocumentPrevisualise = null;
    if (request()->routeIs('documents.voir')) {
        $documentPrevisualise = \App\Models\Document::withTrashed()->with('typeDocument')->find(request()->route('document'));
        $ressourceDocumentPrevisualise = \App\Support\TypesEcranDedie::ressourcePourCode($documentPrevisualise?->typeDocument?->code);
    }

@endphp

<div class="app-shell">

    {{-- ============ SIDEBAR ============ --}}
    <aside class="app-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="appSidebar">
        <div class="sidebar-brand">
            <span class="brand-badge"><i class="bi bi-archive-fill"></i></span>
            <span class="sidebar-brand-text">Gestion<span style="color:var(--ingridd-accent)">INGRIDD</span></span>
            <button type="button" class="btn-close d-lg-none ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar"></button>
        </div>

        <nav class="sidebar-nav" id="sidebarNav">
            {{--
                Menu réorganisé par MÉTIER (07/12/2026, demande explicite du
                client : « réorganise le menu », après la maquette « avant /
                après »). Chaque groupe se replie ; seul celui de la page
                ouverte est déplié. Un groupe n'apparaît que s'il contient au
                moins un écran autorisé (ResourceAccess) — mêmes droits, mêmes
                liens et mêmes conditions « actif » qu'avant, seule la
                disposition et quelques libellés changent :
                  « Liste des étudiants » (Document INGRIDD) → « Listes de classe »,
                  « Liste des étudiants (finances) » → « Situation financière des étudiants »,
                  « Dossier étudiant » → « Dossiers étudiants ».
            --}}
            @php
                $peut = fn (string $ressource) => \App\Support\ResourceAccess::can($ressource, 'view');
                $actifSur = fn (string $routes, ?string $ressource = null) => request()->routeIs(...explode('|', $routes))
                    || ($ressource !== null && $ressourceDocumentPrevisualise === $ressource);
                $lien = fn (bool $visible, \Closure $url, bool $actif, string $icone, string $libelle) => $visible
                    ? ['url' => $url(), 'actif' => $actif, 'icone' => $icone, 'libelle' => $libelle]
                    : null;

                $groupesMetiers = [
                    ['cle' => 'etudiants', 'libelle' => 'Étudiants', 'icone' => 'bi-mortarboard-fill', 'liens' => [
                        $lien($peut('etudiants'), fn () => route('gestion.etudiants.index'), $actifSur('gestion.etudiants.*', 'etudiants'), 'bi-person-vcard-fill', 'Dossiers étudiants'),
                        $lien($peut('etudiants'), fn () => route('gestion.statistiques-etudiants.index'), $actifSur('gestion.statistiques-etudiants.*'), 'bi-bar-chart-line-fill', 'Statistiques étudiants'),
                        $lien($peut('listes_etudiants'), fn () => route('gestion.listes-etudiants.index'), $actifSur('gestion.listes-etudiants.*', 'listes_etudiants'), 'bi-people-fill', 'Listes de classe'),
                        $lien($peut('sessions_deliberation'), fn () => route('gestion.sessions-deliberation.index'), $actifSur('gestion.sessions-deliberation.*', 'sessions_deliberation'), 'bi-clipboard2-check-fill', 'PV de délibération'),
                        $lien($peut('sessions_releves'), fn () => route('gestion.sessions-releves.index'), $actifSur('gestion.sessions-releves.*', 'sessions_releves'), 'bi-journal-text', 'Relevés de notes'),
                        $lien($peut('sessions_soutenance'), fn () => route('gestion.sessions-soutenance.index'), $actifSur('gestion.sessions-soutenance.*', 'sessions_soutenance'), 'bi-calendar2-range-fill', 'Sessions de soutenance'),
                        $lien($peut('pv_soutenances'), fn () => route('gestion.pv-soutenances.index'), $actifSur('gestion.pv-soutenances.*', 'pv_soutenances'), 'bi-mortarboard', 'PV de soutenance'),
                        $lien($peut('attestations'), fn () => route('gestion.attestations.index'), $actifSur('gestion.attestations.*', 'attestations'), 'bi-patch-check-fill', 'Attestations'),
                        $lien($peut('sorties_etude'), fn () => route('gestion.sortie-etude.index'), $actifSur('gestion.sortie-etude.*', 'sorties_etude'), 'bi-signpost-2-fill', "Sorties d'étude"),
                        $lien($peut('candidats_bts'), fn () => route('gestion.candidats-bts.index'), $actifSur('gestion.candidats-bts.*', 'candidats_bts'), 'bi-person-badge', 'Candidats BTS'),
                    ]],
                    ['cle' => 'pedagogie', 'libelle' => 'Pédagogie', 'icone' => 'bi-book-half', 'liens' => [
                        $lien($peut('curricula'), fn () => route('gestion.curricula.index'), $actifSur('gestion.curricula.*', 'curricula'), 'bi-signpost-split-fill', 'Curricula'),
                        $lien($peut('syllabus'), fn () => route('gestion.syllabus.index'), $actifSur('gestion.syllabus.*', 'syllabus'), 'bi-book', 'Syllabus'),
                        $lien($peut('cahiers_pedagogiques'), fn () => route('gestion.cahiers-pedagogiques.index'), $actifSur('gestion.cahiers-pedagogiques.*', 'cahiers_pedagogiques'), 'bi-journal-bookmark-fill', 'Cahier pédagogique'),
                        $lien($peut('canevas_memoires'), fn () => route('gestion.canevas-memoire.show'), $actifSur('gestion.canevas-memoire.*', 'canevas_memoires'), 'bi-journal-richtext', 'Canevas des mémoires'),
                        $lien($peut('bilans_cours_soir'), fn () => route('gestion.bilan-cours-soir.index'), $actifSur('gestion.bilan-cours-soir.*', 'bilans_cours_soir'), 'bi-moon-stars-fill', 'Bilan des cours du soir'),
                        $lien($peut('conseil_scientifique'), fn () => route('gestion.conseils.index', ['typeConseil' => 'scientifique']), (request()->routeIs('gestion.conseils.*') && request()->route('typeConseil') === 'scientifique') || $ressourceDocumentPrevisualise === 'conseil_scientifique', 'bi-flask-fill', 'Conseil scientifique'),
                    ]],
                    ['cle' => 'secretariat', 'libelle' => 'Secrétariat & courrier', 'icone' => 'bi-envelope-paper-fill', 'liens' => array_merge([
                        $lien($peut('courriers_arrivee'), fn () => route('gestion.courriers-arrivee.index'), $actifSur('gestion.courriers-arrivee.*'), 'bi-inbox-fill', 'Courrier — Arrivée'),
                        $lien($peut('courriers_depart'), fn () => route('gestion.courriers-depart.index'), $actifSur('gestion.courriers-depart.*'), 'bi-send-fill', 'Courrier — Départ'),
                        $lien($peut('notes_information'), fn () => route('gestion.notes-information.index'), $actifSur('gestion.notes-information.*'), 'bi-info-circle-fill', "Notes d'information"),
                        $lien($peut('reunions'), fn () => route('gestion.reunions.index'), $actifSur('gestion.reunions.*', 'reunions'), 'bi-people-fill', 'PV de réunion'),
                        $lien($peut('conseil_etablissement'), fn () => route('gestion.conseils.index', ['typeConseil' => 'etablissement']), (request()->routeIs('gestion.conseils.*') && request()->route('typeConseil') === 'etablissement') || $ressourceDocumentPrevisualise === 'conseil_etablissement', 'bi-bank2', "Conseil d'établissement"),
                        $lien($peut('fiches_renseignement'), fn () => route('gestion.fiches-renseignement.index'), $actifSur('gestion.fiches-renseignement.*', 'fiches_renseignement'), 'bi-file-earmark-text', 'Fiches de renseignement'),
                    ], $elementsSecretariat->map(fn (array $element) => [
                        'url' => $element['url'], 'actif' => $element['actif'], 'icone' => 'bi-journal-bookmark', 'libelle' => $element['libelle'],
                    ])->all())],
                    ['cle' => 'finances', 'libelle' => 'Finances & comptabilité', 'icone' => 'bi-cash-stack', 'liens' => [
                        $lien($peut('etats_financiers'), fn () => route('gestion.etats-financiers.index'), $actifSur('gestion.etats-financiers.*', 'etats_financiers'), 'bi-bar-chart-line-fill', 'États financiers'),
                        $lien($peut('recettes'), fn () => route('gestion.recettes.scolarite.index'), $actifSur('gestion.recettes.*', 'recettes'), 'bi-cash-coin', 'Recettes'),
                        $lien((bool) $premiereCategorieDepense, fn () => route('gestion.depenses.index', ['typeDepense' => $premiereCategorieDepense->code]), $actifSur('gestion.depenses.*', 'depenses'), 'bi-credit-card-2-front-fill', 'Dépenses'),
                        $lien($peut('listes_finances_etudiants'), fn () => route('gestion.listes-finances-etudiants.index'), $actifSur('gestion.listes-finances-etudiants.*', 'listes_finances_etudiants'), 'bi-person-lines-fill', 'Situation financière des étudiants'),
                        $lien($peut('releves_bancaires'), fn () => route('gestion.releves-bancaires.index'), $actifSur('gestion.releves-bancaires.*', 'releves_bancaires'), 'bi-bank', 'Relevés bancaires'),
                        $lien($peut('dossier_impots'), fn () => route('gestion.impots.index', ['volet' => 'attestations']), $actifSur('gestion.impots|gestion.impots.*', 'dossier_impots'), 'bi-receipt', 'Dossier impôts'),
                        $lien($peutVoirContrats, fn () => route('gestion.contrats.tous'), $actifSur('gestion.contrats.*', 'contrats'), 'bi-vector-pen', 'Contrats'),
                    ]],
                    ['cle' => 'conformite', 'libelle' => 'Conformité', 'icone' => 'bi-shield-check', 'liens' => [
                        $lien($peut('classement_mesri'), fn () => route('gestion.classement-mesri.index'), $actifSur('gestion.classement-mesri.*', 'classement_mesri'), 'bi-list-ol', 'Classement du MESRI'),
                        $lien($peut('certificats_salubrite'), fn () => route('gestion.certificats-salubrite.index'), $actifSur('gestion.certificats-salubrite.*', 'certificats_salubrite'), 'bi-droplet-fill', 'Certificat de salubrité'),
                        $lien($peut('visas_publicite'), fn () => route('gestion.visas-publicite.index'), $actifSur('gestion.visas-publicite.*', 'visas_publicite'), 'bi-megaphone-fill', 'Visa de publicité'),
                        $lien($peut('assurances'), fn () => route('gestion.assurances.index'), $actifSur('gestion.assurances.*', 'assurances'), 'bi-umbrella-fill', 'Assurances'),
                        $lien($peut('ost'), fn () => route('gestion.ost.index'), $actifSur('gestion.ost.*', 'ost'), 'bi-heart-pulse-fill', 'OST'),
                    ]],
                    ['cle' => 'rh', 'libelle' => 'Ressources humaines', 'icone' => 'bi-person-workspace', 'liens' => [
                        $lien($peut('personnel'), fn () => route('gestion.personnel.index'), $actifSur('gestion.personnel.*', 'personnel'), 'bi-person-badge-fill', 'Personnel'),
                        $lien($peut('enseignants'), fn () => route('gestion.enseignants.index'), $actifSur('gestion.enseignants.*', 'enseignants'), 'bi-easel2-fill', 'Enseignants'),
                        $lien((bool) $premiereCategorieConge, fn () => route('gestion.conges.index', ['typeConge' => $premiereCategorieConge->code]), $actifSur('gestion.conges.*', 'conges'), 'bi-calendar2-x', 'Congés'),
                    ]],
                    ['cle' => 'institution', 'libelle' => 'Institution INGRIDD', 'icone' => 'bi-building-fill', 'liens' => [
                        $lien($peut('dossier_ingridd'), fn () => route('gestion.dossier-ingridd.index'), $actifSur('gestion.dossier-ingridd.*', 'dossier_ingridd'), 'bi-archive-fill', 'Dossier INGRIDD'),
                        $lien($peut('statistiques_ingridd'), fn () => route('gestion.statistiques-ingridd.index'), $actifSur('gestion.statistiques-ingridd.*', 'statistiques_ingridd'), 'bi-graph-up-arrow', 'Statistiques INGRIDD'),
                        $lien($peut('rapports_ingridd'), fn () => route('gestion.rapports-ingridd.index'), $actifSur('gestion.rapports-ingridd.*', 'rapports_ingridd'), 'bi-file-earmark-bar-graph-fill', "Rapports de rentrée/fin d'année"),
                        $lien($peut('autres_documents'), fn () => route('gestion.autres-documents.index'), $actifSur('gestion.autres-documents.*', 'autres_documents'), 'bi-files', 'Autres documents'),
                    ]],
                ];

                // Groupes vides (aucun droit) retirés ; chaque groupe sait s'il contient la page ouverte.
                $groupesMetiers = collect($groupesMetiers)
                    ->map(function (array $groupe) {
                        $groupe['liens'] = array_values(array_filter($groupe['liens']));
                        $groupe['actif'] = collect($groupe['liens'])->contains('actif', true);

                        return $groupe;
                    })
                    ->filter(fn (array $groupe) => $groupe['liens'] !== [])
                    ->values();

                $estAdmin = $utilisateurConnecte->role === \App\Models\User::ROLE_ADMIN;
                $peutHistorique = \App\Support\ResourceAccess::can('audit_logs', 'view');
                $sectionComptesActive = request()->routeIs('gestion.utilisateurs.*', 'gestion.roles.*', 'gestion.historique.*');
                $sectionReferentielsActive = $elementsReferentiels->contains('actif', true);
            @endphp

            <a href="{{ route('gestion.dashboard') }}" class="sidebar-link {{ request()->routeIs('gestion.dashboard') ? 'active' : '' }}" title="Tableau de bord">
                <i class="bi bi-grid-1x2-fill"></i><span class="sidebar-label">Tableau de bord</span>
            </a>

            <div class="sidebar-filtre">
                <label for="filtreMenu" class="visually-hidden">Filtrer le menu</label>
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" id="filtreMenu" class="form-control form-control-sm" placeholder="Filtrer le menu..." autocomplete="off">
            </div>

            @if ($groupesMetiers->isNotEmpty())
                <div class="sidebar-group-label">Métiers</div>

                @foreach ($groupesMetiers as $groupe)
                    <a href="#sidebarMenu{{ $groupe['cle'] }}" class="sidebar-link sidebar-link-toggle {{ $groupe['actif'] ? 'active' : '' }}"
                       data-bs-toggle="collapse" role="button" data-groupe-menu
                       aria-expanded="{{ $groupe['actif'] ? 'true' : 'false' }}" aria-controls="sidebarMenu{{ $groupe['cle'] }}"
                       title="{{ $groupe['libelle'] }}">
                        <i class="bi {{ $groupe['icone'] }}"></i>
                        <span class="sidebar-label">{{ $groupe['libelle'] }}</span>
                        <i class="bi bi-chevron-down sidebar-chevron"></i>
                    </a>
                    <div class="collapse {{ $groupe['actif'] ? 'show' : '' }}" id="sidebarMenu{{ $groupe['cle'] }}" data-bs-parent="#sidebarNav">
                        @foreach ($groupe['liens'] as $lienMenu)
                            <a href="{{ $lienMenu['url'] }}" class="sidebar-link sidebar-sublink sidebar-sublink-icone {{ $lienMenu['actif'] ? 'active' : '' }}" title="{{ $lienMenu['libelle'] }}">
                                <i class="bi {{ $lienMenu['icone'] }}"></i><span class="sidebar-label">{{ $lienMenu['libelle'] }}</span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            @endif

            @if (\App\Support\ResourceAccess::can('documents', 'view'))
                <div class="sidebar-group-label">Documents</div>
                <a href="{{ route('gestion.documents.index') }}" class="sidebar-link {{ (request()->routeIs('gestion.documents.*') && ! request()->boolean('corbeille')) || (request()->routeIs('documents.voir') && ! $ressourceDocumentPrevisualise) ? 'active' : '' }}" title="Tous les documents">
                    <i class="bi bi-file-earmark-text-fill"></i><span class="sidebar-label">Tous les documents</span>
                </a>

                @if (\App\Support\ResourceAccess::can('documents', 'delete'))
                    <a href="{{ route('gestion.documents.index', ['corbeille' => 1]) }}" class="sidebar-link {{ request()->routeIs('gestion.documents.*') && request()->boolean('corbeille') ? 'active' : '' }}" title="Corbeille des documents">
                        <i class="bi bi-trash3-fill"></i><span class="sidebar-label">Corbeille des documents</span>
                    </a>
                @endif

                @foreach ($menuTypesDocuments as $groupe)
                    <a href="#sidebarMenu{{ $groupe['cle'] }}" class="sidebar-link sidebar-link-toggle {{ $groupe['actifType'] ? 'active' : '' }}"
                       data-bs-toggle="collapse" role="button" data-groupe-menu
                       aria-expanded="{{ $groupe['actifType'] ? 'true' : 'false' }}" aria-controls="sidebarMenu{{ $groupe['cle'] }}"
                       title="{{ $groupe['libelle'] }}">
                        <i class="bi {{ $groupe['icone'] }}"></i>
                        <span class="sidebar-label">{{ $groupe['libelle'] }}</span>
                        <i class="bi bi-chevron-down sidebar-chevron"></i>
                    </a>
                    <div class="collapse {{ $groupe['actifType'] ? 'show' : '' }}" id="sidebarMenu{{ $groupe['cle'] }}" data-bs-parent="#sidebarNav">
                        @if ($groupe['urlType'])
                            <a href="{{ $groupe['urlType'] }}" class="sidebar-link sidebar-sublink {{ $groupe['actifType'] && ! request()->filled('sous_type_document_id') ? 'active' : '' }}" title="Tous — {{ $groupe['libelle'] }}">
                                <span class="sidebar-label">Tous</span>
                            </a>
                        @endif
                        @foreach ($groupe['enfants'] as $enfant)
                            <a href="{{ $enfant['url'] }}" class="sidebar-link sidebar-sublink {{ $enfant['actif'] ? 'active' : '' }}" title="{{ $enfant['libelle'] }}">
                                <span class="sidebar-label">{{ $enfant['libelle'] }}</span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            @endif

            @if ($estAdmin || $peutHistorique || $elementsReferentiels->isNotEmpty())
                <div class="sidebar-group-label">Administration</div>

                @if ($estAdmin || $peutHistorique)
                    <a href="#sidebarMenuComptes" class="sidebar-link sidebar-link-toggle {{ $sectionComptesActive ? 'active' : '' }}"
                       data-bs-toggle="collapse" role="button" data-groupe-menu
                       aria-expanded="{{ $sectionComptesActive ? 'true' : 'false' }}" aria-controls="sidebarMenuComptes"
                       title="Utilisateurs &amp; droits">
                        <i class="bi bi-people-fill"></i>
                        <span class="sidebar-label">Utilisateurs &amp; droits</span>
                        <i class="bi bi-chevron-down sidebar-chevron"></i>
                    </a>
                    <div class="collapse {{ $sectionComptesActive ? 'show' : '' }}" id="sidebarMenuComptes" data-bs-parent="#sidebarNav">
                        @if ($estAdmin)
                            <a href="{{ route('gestion.utilisateurs.index') }}" class="sidebar-link sidebar-sublink sidebar-sublink-icone {{ request()->routeIs('gestion.utilisateurs.*') ? 'active' : '' }}" title="Utilisateurs">
                                <i class="bi bi-person-fill"></i><span class="sidebar-label">Utilisateurs</span>
                            </a>
                            <a href="{{ route('gestion.roles.index') }}" class="sidebar-link sidebar-sublink sidebar-sublink-icone {{ request()->routeIs('gestion.roles.*') ? 'active' : '' }}" title="Rôles et permissions">
                                <i class="bi bi-person-badge-fill"></i><span class="sidebar-label">Rôles &amp; permissions</span>
                            </a>
                        @endif
                        @if ($peutHistorique)
                            <a href="{{ route('gestion.historique.index') }}" class="sidebar-link sidebar-sublink sidebar-sublink-icone {{ request()->routeIs('gestion.historique.*') ? 'active' : '' }}" title="Historique">
                                <i class="bi bi-journal-text"></i><span class="sidebar-label">Historique</span>
                            </a>
                        @endif
                    </div>
                @endif

                @if ($elementsReferentiels->isNotEmpty())
                    <a href="#sidebarMenuReferentiels" class="sidebar-link sidebar-link-toggle {{ $sectionReferentielsActive ? 'active' : '' }}"
                       data-bs-toggle="collapse" role="button" data-groupe-menu
                       aria-expanded="{{ $sectionReferentielsActive ? 'true' : 'false' }}" aria-controls="sidebarMenuReferentiels"
                       title="Référentiels">
                        <i class="bi bi-sliders"></i>
                        <span class="sidebar-label">Référentiels</span>
                        <i class="bi bi-chevron-down sidebar-chevron"></i>
                    </a>
                    <div class="collapse {{ $sectionReferentielsActive ? 'show' : '' }}" id="sidebarMenuReferentiels" data-bs-parent="#sidebarNav">
                        @foreach ($elementsReferentiels as $ref)
                            <a href="{{ $ref['url'] }}" class="sidebar-link sidebar-sublink sidebar-sublink-icone {{ $ref['actif'] ? 'active' : '' }}" title="{{ $ref['label'] }}">
                                <i class="bi {{ $ref['icone'] }}"></i><span class="sidebar-label">{{ $ref['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif

                @if ($estAdmin)
                    @php
                        $sectionSystemeActive = request()->routeIs('gestion.sauvegardes.*')
                            || request()->routeIs('gestion.corbeilles.*')
                            || request()->routeIs('gestion.maintenance.*')
                            || request()->routeIs('gestion.mises-a-jour.*')
                            || request()->routeIs('gestion.fichiers-temporaires.*')
                            || request()->routeIs('gestion.donnees-demo.*');
                    @endphp
                    <a href="#sidebarMenuSysteme" class="sidebar-link sidebar-link-toggle {{ $sectionSystemeActive ? 'active' : '' }}"
                       data-bs-toggle="collapse" role="button"
                       data-groupe-menu aria-expanded="{{ $sectionSystemeActive ? 'true' : 'false' }}" aria-controls="sidebarMenuSysteme"
                       title="Système">
                        <i class="bi bi-hdd-stack-fill"></i>
                        <span class="sidebar-label">Système</span>
                        <i class="bi bi-chevron-down sidebar-chevron"></i>
                    </a>
                    <div class="collapse {{ $sectionSystemeActive ? 'show' : '' }}" id="sidebarMenuSysteme" data-bs-parent="#sidebarNav">
                        <a href="{{ route('gestion.sauvegardes.index') }}" class="sidebar-link sidebar-sublink {{ request()->routeIs('gestion.sauvegardes.*') ? 'active' : '' }}" title="Sauvegardes">
                            <span class="sidebar-label">Sauvegardes</span>
                        </a>
                        <a href="{{ route('gestion.mises-a-jour.index') }}" class="sidebar-link sidebar-sublink {{ request()->routeIs('gestion.mises-a-jour.*') ? 'active' : '' }}" title="Mises à jour">
                            <span class="sidebar-label">Mises à jour</span>
                        </a>
                        <a href="{{ route('gestion.maintenance.index') }}" class="sidebar-link sidebar-sublink {{ request()->routeIs('gestion.maintenance.*') ? 'active' : '' }}" title="Mode maintenance">
                            <span class="sidebar-label">Mode maintenance</span>
                        </a>
                        <a href="{{ route('gestion.corbeilles.index') }}" class="sidebar-link sidebar-sublink {{ request()->routeIs('gestion.corbeilles.*') ? 'active' : '' }}" title="Corbeilles">
                            <span class="sidebar-label">Corbeilles</span>
                        </a>
                        <a href="{{ route('gestion.fichiers-temporaires.index') }}" class="sidebar-link sidebar-sublink {{ request()->routeIs('gestion.fichiers-temporaires.*') ? 'active' : '' }}" title="Cache &amp; fichiers temporaires">
                            <span class="sidebar-label">Cache &amp; fichiers temporaires</span>
                        </a>
                        <a href="{{ route('gestion.donnees-demo.index') }}" class="sidebar-link sidebar-sublink {{ request()->routeIs('gestion.donnees-demo.*') ? 'active' : '' }}" title="Données de démonstration">
                            <span class="sidebar-label">Données de démonstration</span>
                        </a>
                    </div>

                    {{--
                        Sous-menu "Paramètres" — demande explicite du client
                        ("créer des sous-menu directement sur le menu")
                        plutôt que de passer par la page Paramètres pour
                        choisir une section : même principe de collapse que
                        $menuTypesDocuments ci-dessus (sidebar-link-toggle +
                        sidebar-sublink), une entrée par section de
                        App\Http\Controllers\ParametresController::SECTIONS.
                    --}}
                    @php
                        $sectionParametresActive = request()->routeIs('gestion.parametres.*');
                        $sectionParametresActuelle = request()->route('section') ?? array_key_first(\App\Http\Controllers\ParametresController::SECTIONS);
                    @endphp
                    <a href="#sidebarMenuParametres" class="sidebar-link sidebar-link-toggle {{ $sectionParametresActive ? 'active' : '' }}"
                       data-bs-toggle="collapse" role="button"
                       data-groupe-menu aria-expanded="{{ $sectionParametresActive ? 'true' : 'false' }}" aria-controls="sidebarMenuParametres"
                       title="Paramètres">
                        <i class="bi bi-gear-fill"></i>
                        <span class="sidebar-label">Paramètres</span>
                        <i class="bi bi-chevron-down sidebar-chevron"></i>
                    </a>
                    <div class="collapse {{ $sectionParametresActive ? 'show' : '' }}" id="sidebarMenuParametres" data-bs-parent="#sidebarNav">
                        @foreach (\App\Http\Controllers\ParametresController::SECTIONS as $cle => $libelle)
                            <a href="{{ route('gestion.parametres.index', ['section' => $cle]) }}" class="sidebar-link sidebar-sublink {{ $sectionParametresActive && $sectionParametresActuelle === $cle ? 'active' : '' }}" title="{{ $libelle }}">
                                <span class="sidebar-label">{{ $libelle }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            @endif

            <p class="sidebar-filtre-vide small text-muted px-3 d-none" id="filtreMenuVide">Aucun menu ne correspond.</p>
        </nav>

        <div class="sidebar-footer d-none d-lg-block">
            <button type="button" id="sidebarCollapseBtn" class="sidebar-collapse-btn">
                <i class="bi bi-layout-sidebar-inset" id="sidebarCollapseIcon"></i>
                <span id="sidebarCollapseLabel">Réduire</span>
            </button>
        </div>
    </aside>

    {{-- ============ ZONE PRINCIPALE ============ --}}
    <div class="app-main">
        <header class="app-topbar">
            <button type="button" class="topbar-icon-btn d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#appSidebar">
                <i class="bi bi-list"></i>
            </button>

            <button type="button" class="topbar-icon-btn d-none d-lg-inline-flex" id="sidebarCollapseBtnTop" title="Réduire/agrandir le menu">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>

            <form action="{{ route('gestion.documents.index') }}" method="GET" class="topbar-search">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" name="recherche" class="form-control" placeholder="Rechercher un document...">
                </div>
            </form>

            <div class="ms-auto d-flex align-items-center gap-2">
                <button type="button" id="themeToggle" class="topbar-icon-btn" title="Changer de thème">
                    <i class="bi bi-moon-stars-fill" id="themeIcon"></i>
                </button>

                {{-- Son des notifications (demande explicite du client) — préférence
                     mémorisée par appareil/navigateur (localStorage, voir le script en
                     bas de ce fichier), pas en base : chacun active/coupe le son sur
                     SON poste sans affecter les autres. --}}
                <button type="button" id="sonNotifToggle" class="topbar-icon-btn" title="Désactiver le son des notifications">
                    <i class="bi bi-volume-up-fill" id="sonNotifIcone"></i>
                </button>

                @include('partials.notifications-push')

                <div class="dropdown">
                    <button type="button" class="topbar-icon-btn" data-bs-toggle="dropdown" data-bs-auto-close="outside" title="Notifications">
                        <i class="bi bi-bell-fill"></i>
                        {{-- Toujours présent dans le DOM, même à 0 (juste masqué) : le script de
                             sondage sitewide en bas de ce fichier doit pouvoir la faire réapparaître
                             sans recharger la page. --}}
                        <span class="notif-dot {{ $nombreNotificationsNonLues > 0 ? '' : 'd-none' }}" id="notifications-badge-nonlues">{{ $nombreNotificationsNonLues > 9 ? '9+' : $nombreNotificationsNonLues }}</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shadow-sm p-0" style="width: 340px; max-width: 90vw;">
                        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                            <span class="fw-semibold small">Notifications</span>
                            @if ($nombreNotificationsNonLues > 0)
                                <form method="POST" action="{{ route('gestion.notifications.tout-marquer-comme-lu') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-link btn-sm p-0 small">Tout marquer comme lu</button>
                                </form>
                            @endif
                        </div>
                        <div style="max-height: 360px; overflow-y: auto;">
                            @forelse ($notificationsRecentes as $notification)
                                <form method="POST" action="{{ route('gestion.notifications.marquer-comme-lue', $notification->id) }}"
                                      class="border-bottom {{ $notification->read_at ? '' : 'bg-primary-subtle bg-opacity-25' }}">
                                    @csrf
                                    <button type="submit" class="btn w-100 text-start px-3 py-2 rounded-0 d-flex gap-2 align-items-start">
                                        <i class="bi {{ $notification->data['icone'] ?? 'bi-bell-fill' }} mt-1"></i>
                                        <span class="flex-grow-1">
                                            <span class="d-block small fw-semibold">{{ $notification->data['titre'] ?? 'Notification' }}</span>
                                            <span class="d-block small text-muted text-wrap">{{ \Illuminate\Support\Str::limit($notification->data['message'] ?? '', 80) }}</span>
                                            <span class="d-block text-muted" style="font-size: .72rem;">{{ $notification->created_at->diffForHumans() }}</span>
                                        </span>
                                    </button>
                                </form>
                            @empty
                                <div class="text-center text-muted small py-4">
                                    <i class="bi bi-bell"></i><br>Aucune notification pour le moment.
                                </div>
                            @endforelse
                        </div>
                        <a href="{{ route('gestion.notifications.index') }}" class="dropdown-item text-center small border-top py-2">Voir toutes mes notifications</a>
                    </div>
                </div>

                <div class="dropdown">
                    <button type="button" class="btn btn-sm d-flex align-items-center gap-2 border" data-bs-toggle="dropdown">
                        <span class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold" style="width:28px;height:28px;font-size:.75rem;">
                            {{ \Illuminate\Support\Str::of($utilisateurConnecte->name)->substr(0, 1) }}
                        </span>
                        <span class="d-none d-md-inline">{{ $utilisateurConnecte->name }}</span>
                        <i class="bi bi-chevron-down small"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shadow-sm">
                        <span class="dropdown-item-text small text-muted">{{ \App\Models\User::libellesRoles()[$utilisateurConnecte->role] ?? $utilisateurConnecte->role }}</span>
                        <div class="dropdown-divider"></div>
                        <a href="{{ route('gestion.profil.edit') }}" class="dropdown-item"><i class="bi bi-person-circle me-2"></i>Mon profil</a>
                        <div class="dropdown-divider"></div>
                        <form action="{{ route('gestion.deconnexion') }}" method="POST">
                            @csrf
                            <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Déconnexion</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="app-content fade-in-up">
            @if (session('succes'))
                <div class="alert alert-success alert-dismissible fade show d-flex align-items-center" role="alert">
                    <i class="bi bi-check-circle-fill me-2 fs-5"></i>
                    <div>{{ session('succes') }}</div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            {{-- Avertissement : l'action a réussi mais un point mérite attention
                 (ex. e-mail d'invitation non parti, 08/12/2026). --}}
            @if (session('avertissement'))
                <div class="alert alert-warning alert-dismissible fade show d-flex align-items-center" role="alert">
                    <i class="bi bi-exclamation-circle-fill me-2 fs-5"></i>
                    <div>{{ session('avertissement') }}</div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show d-flex align-items-start" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                    <div>
                        @foreach ($errors->all() as $erreur)
                            {{ $erreur }}<br>
                        @endforeach
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="text-center text-muted small py-3">
            &copy; {{ date('Y') }} {{ $parametresGlobaux->nom_application }}.
        </footer>
    </div>
</div>

{{--
    Fenêtre modale PARTAGÉE pour "Voir l'historique" — une seule instance
    pour toute l'application, réutilisée par CHAQUE bouton
    resources/views/gestion/partials/_lien_historique.blade.php (document,
    dépense, dossier de recette, PV...) plutôt qu'une modale par ligne —
    demande explicite du client ("rester sur la même page pour voir
    l'historique du fichier") : avant cette modale, ce raccourci naviguait
    vers l'écran Historique complet, perdant le contexte de la page
    d'origine. Le contenu (juste le tableau, voir
    gestion.historique._tableau) est chargé en arrière-plan au moment de
    l'ouverture (voir le script plus bas), à partir de l'URL indiquée par le
    bouton qui a déclenché l'ouverture (`data-historique-url`).
--}}
<div class="modal fade" id="modalHistorique" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-clock-history"></i> Historique
                    <span class="text-muted fs-6" id="modalHistoriqueSousTitre"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body" id="modalHistoriqueCorps">
                <div class="d-flex align-items-center gap-2 text-muted py-4 justify-content-center">
                    <div class="spinner-border spinner-border-sm" role="status"></div>
                    Chargement…
                </div>
            </div>
            <div class="modal-footer">
                <a href="#" id="modalHistoriqueLienComplet" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-list-ul"></i> Voir tout l'historique
                </a>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Fermer</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener('submit', function (e) {
        // e.defaultPrevented : un formulaire avec onsubmit="return confirm(...)"
        // (voir "Créer une sauvegarde"/"Supprimer" un peu partout) déclenche
        // quand même cet événement "submit" même quand l'utilisateur clique sur
        // "Annuler" — seule la soumission réelle est bloquée (return false),
        // pas l'événement lui-même, qui continue de remonter jusqu'ici. Sans
        // cette vérification, le bouton passait en "Veuillez patienter..." et
        // y restait indéfiniment (aucune navigation ne survient jamais pour le
        // réinitialiser) alors que rien n'avait été envoyé au serveur.
        if (e.defaultPrevented) return;

        const form = e.target;
        if (form.method && form.method.toLowerCase() === 'get') return;
        const btn = form.querySelector('button[type="submit"]');
        if (btn && !btn.classList.contains('is-loading')) {
            btn.dataset.originalHtml = btn.innerHTML;
            btn.classList.add('is-loading');
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Veuillez patienter...';
        }
    });

    document.querySelectorAll('.count-up').forEach(function (el) {
        const cible = parseInt(el.textContent.replace(/\D/g, ''), 10) || 0;
        if (cible === 0) return;
        const duree = 700;
        const t0 = performance.now();
        function pas(t) {
            const progression = Math.min((t - t0) / duree, 1);
            el.textContent = Math.floor(progression * cible);
            if (progression < 1) requestAnimationFrame(pas);
            else el.textContent = cible;
        }
        requestAnimationFrame(pas);
    });

    (function () {
        const html = document.documentElement;
        const btn = document.getElementById('themeToggle');
        const icon = document.getElementById('themeIcon');
        function actualiserIcone() {
            const sombre = html.getAttribute('data-bs-theme') === 'dark';
            icon.className = sombre ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill';
        }
        actualiserIcone();
        btn.addEventListener('click', function () {
            const nouveauTheme = html.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
            html.setAttribute('data-bs-theme', nouveauTheme);
            localStorage.setItem('ingridd-theme', nouveauTheme);
            actualiserIcone();
        });
    })();

    (function () {
        const sidebar = document.getElementById('appSidebar');
        const btns = [document.getElementById('sidebarCollapseBtn'), document.getElementById('sidebarCollapseBtnTop')];
        const label = document.getElementById('sidebarCollapseLabel');

        function appliquer(etat) {
            sidebar.classList.toggle('is-collapsed', etat);
            if (label) label.textContent = etat ? 'Agrandir' : 'Réduire';
        }

        appliquer(localStorage.getItem('ingridd-sidebar-collapsed') === '1');

        btns.forEach(function (btn) {
            if (!btn) return;
            btn.addEventListener('click', function () {
                const nouvelEtat = !sidebar.classList.contains('is-collapsed');
                appliquer(nouvelEtat);
                localStorage.setItem('ingridd-sidebar-collapsed', nouvelEtat ? '1' : '0');
            });
        });
    })();

    (function () {
        const lienActif = document.querySelector('.sidebar-nav .sidebar-link.active:not(.sidebar-link-toggle)')
            || document.querySelector('.sidebar-nav .sidebar-link.active');
        if (lienActif) {
            lienActif.scrollIntoView({ block: 'center' });
        }
    })();

    // Menu par métier (07/12/2026) : filtre du menu + groupes en mode réduit.
    (function () {
        const nav = document.getElementById('sidebarNav');
        const champ = document.getElementById('filtreMenu');
        const vide = document.getElementById('filtreMenuVide');
        const sidebar = document.getElementById('appSidebar');
        if (!nav) return;

        // Menu réduit (icônes seules) : cliquer sur un groupe ré-agrandit le
        // menu, sinon ses sous-liens resteraient invisibles.
        nav.querySelectorAll('[data-groupe-menu]').forEach(function (bouton) {
            bouton.addEventListener('click', function () {
                if (sidebar && sidebar.classList.contains('is-collapsed')) {
                    (document.getElementById('sidebarCollapseBtn') || document.getElementById('sidebarCollapseBtnTop'))?.click();
                }
            });
        });

        if (!champ) return;

        const normaliser = (texte) => (texte || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        const etatInitial = new Map();
        nav.querySelectorAll(':scope > .collapse').forEach((bloc) => etatInitial.set(bloc, bloc.classList.contains('show')));

        champ.addEventListener('input', function () {
            const recherche = normaliser(champ.value.trim());
            let trouves = 0;

            nav.querySelectorAll(':scope > .sidebar-link:not(.sidebar-link-toggle), :scope > .sidebar-group-label').forEach((el) => {
                el.classList.toggle('filtre-cache', recherche !== '' && !(el.classList.contains('sidebar-link') && normaliser(el.textContent).includes(recherche)));
                if (recherche !== '' && el.classList.contains('sidebar-link') && !el.classList.contains('filtre-cache')) trouves++;
            });

            nav.querySelectorAll(':scope > .sidebar-link-toggle').forEach((bouton) => {
                const bloc = document.getElementById(bouton.getAttribute('aria-controls'));
                if (!bloc) return;
                const groupeCorrespond = normaliser(bouton.textContent).includes(recherche);
                let sousTrouves = 0;

                bloc.querySelectorAll('.sidebar-sublink').forEach((lien) => {
                    const garde = recherche === '' || groupeCorrespond || normaliser(lien.textContent).includes(recherche);
                    lien.classList.toggle('filtre-cache', !garde);
                    if (garde) sousTrouves++;
                });

                const visible = recherche === '' || sousTrouves > 0;
                bouton.classList.toggle('filtre-cache', !visible);
                bloc.classList.toggle('filtre-cache', !visible);
                // Pendant une recherche, les groupes trouvés sont dépliés ;
                // une fois le champ vidé, chacun reprend son état d'origine.
                bloc.classList.toggle('show', recherche === '' ? etatInitial.get(bloc) : visible);
                bouton.setAttribute('aria-expanded', bloc.classList.contains('show') ? 'true' : 'false');
                if (recherche !== '' && visible) trouves += sousTrouves;
            });

            if (vide) vide.classList.toggle('d-none', recherche === '' || trouves > 0);
        });

        champ.addEventListener('keydown', function (evenement) {
            if (evenement.key === 'Escape') { champ.value = ''; champ.dispatchEvent(new Event('input')); }
            if (evenement.key === 'Enter') {
                evenement.preventDefault();
                const premier = nav.querySelector('.sidebar-sublink:not(.filtre-cache), :scope > .sidebar-link:not(.sidebar-link-toggle):not(.filtre-cache)');
                if (premier && champ.value.trim() !== '') window.location.href = premier.href;
            }
        });
    })();

    {{--
        Script DÉLÉGUÉ unique pour TOUTES les instances de
        resources/views/components/repeteur-texte.blade.php sur cette page
        (modules enseignés, adresses mail/contacts secondaires...) — demande
        explicite du client, "propose autre chose que la virgule pour
        séparer" (voir le docblock du composant pour le détail). Un seul
        écouteur sur `document` plutôt qu'un script par instance : fonctionne
        pour n'importe quel nombre de répéteurs sur la page, sans rien à
        répéter côté JS à chaque nouvel usage du composant.
    --}}
    (function () {
        document.addEventListener('click', function (evenement) {
            const boutonAjouter = evenement.target.closest('.repeteur-ajouter');
            if (boutonAjouter) {
                const conteneur = boutonAjouter.closest('[data-repeteur]');
                const modele = conteneur.querySelector('.repeteur-modele');
                conteneur.querySelector('.repeteur-lignes').insertAdjacentHTML('beforeend', modele.innerHTML);
                return;
            }

            const boutonRetirer = evenement.target.closest('.repeteur-retirer');
            if (boutonRetirer) {
                boutonRetirer.closest('.repeteur-ligne').remove();
            }
        });
    })();

    {{--
        Script DÉLÉGUÉ unique pour TOUTES les instances de
        resources/views/gestion/partials/_lignes-repliees-pied.blade.php sur
        cette page (Statistiques INGRIDD, Rapports de rentrée/fin d'année...)
        — demande explicite du client ("si les années académiques
        s'accumulent ça sera difficile de se repérer"). Même principe de
        délégation que le répéteur ci-dessus : un seul écouteur, scope par
        ".card" le plus proche pour fonctionner avec n'importe quel nombre de
        tableaux "repliables" sur une même page.
    --}}
    (function () {
        document.addEventListener('click', function (evenement) {
            const bouton = evenement.target.closest('.lignes-repliees-basculer');
            if (! bouton) return;

            const carte = bouton.closest('.card');
            const lignes = carte ? carte.querySelector('.lignes-repliees') : null;
            if (! lignes) return;

            const estRepliees = lignes.classList.toggle('d-none');
            bouton.querySelector('.texte-plus')?.classList.toggle('d-none', ! estRepliees);
            bouton.querySelector('.texte-moins')?.classList.toggle('d-none', estRepliees);
        });
    })();

    {{--
        Script DÉLÉGUÉ unique pour TOUTES les instances de
        resources/views/gestion/partials/_recherche-annees.blade.php sur
        cette page — voir son docblock (retour du client, "si l'année
        académique augmente... difficile de se repérer"). Même principe de
        délégation que les deux scripts ci-dessus : un seul écouteur, scope
        par ".card" le plus proche pour fonctionner avec n'importe quel
        nombre de tableaux "recherchables" sur une même page.

        Généralisé pour fonctionner aussi bien sur un tableau classique
        (une ligne = <tr>, clé de recherche = 1ère <td>) que sur une grille
        de cartes façon "Dossier INGRIDD" (une ligne = tout élément portant
        [data-ligne-recherche], clé de recherche = [data-recherche-cle]) —
        voir resources/views/gestion/statistiques-ingridd/index.blade.php,
        qui utilise désormais ce second cas ; resources/views/gestion/
        rapports-ingridd/index.blade.php reste un tableau classique et
        continue de fonctionner sans modification.
    --}}
    (function () {
        document.addEventListener('input', function (evenement) {
            const champ = evenement.target.closest('[data-recherche-annees]');
            if (! champ) return;

            const carte = champ.closest('.card');
            if (! carte) return;

            const terme = champ.value.trim().toLowerCase();
            const lignesRepliees = carte.querySelector('.lignes-repliees');
            const piedRepliees = carte.querySelector('.lignes-repliees-basculer')?.closest('.card-footer');
            const aucunResultat = carte.querySelector('[data-recherche-aucun-resultat]');

            // Le temps d'une recherche, le bloc replié est déplié de force
            // (pour rester cherchable) et son pied "Voir plus" — sans objet
            // pendant une recherche — est masqué ; les deux reviennent à
            // leur état par défaut dès que le champ est vidé.
            if (lignesRepliees) {
                lignesRepliees.classList.toggle('d-none', ! terme);
            }
            if (piedRepliees) {
                piedRepliees.classList.toggle('d-none', !! terme);
            }

            let resultatsVisibles = 0;
            carte.querySelectorAll('tbody:not([data-recherche-aucun-resultat]) > tr, [data-ligne-recherche]').forEach(function (ligne) {
                const cleBrute = ligne.hasAttribute('data-recherche-cle')
                    ? ligne.getAttribute('data-recherche-cle')
                    : ligne.querySelector('td')?.textContent;
                if (cleBrute === null || cleBrute === undefined) return;

                const correspond = ! terme || cleBrute.toLowerCase().includes(terme);
                ligne.style.display = correspond ? '' : 'none';
                if (correspond) resultatsVisibles++;
            });

            if (aucunResultat) {
                aucunResultat.classList.toggle('d-none', ! terme || resultatsVisibles > 0);
            }
        });
    })();

    // Fenêtre modale partagée "Voir l'historique" (voir l'élément #modalHistorique
    // plus haut et resources/views/gestion/partials/_lien_historique.blade.php) :
    // charge le fragment (juste le tableau, `fragment=1`) par fetch à chaque
    // ouverture, à partir du bouton qui l'a déclenchée (`event.relatedTarget`,
    // fourni nativement par l'évènement "show.bs.modal" de Bootstrap).
    (function () {
        const modale = document.getElementById('modalHistorique');
        if (!modale) return;

        const corps = document.getElementById('modalHistoriqueCorps');
        const sousTitre = document.getElementById('modalHistoriqueSousTitre');
        const lienComplet = document.getElementById('modalHistoriqueLienComplet');
        const contenuChargement = corps.innerHTML;

        modale.addEventListener('show.bs.modal', function (evenement) {
            const bouton = evenement.relatedTarget;
            if (!bouton) return;

            const url = bouton.getAttribute('data-historique-url');
            sousTitre.textContent = bouton.getAttribute('data-historique-titre') ? '— ' + bouton.getAttribute('data-historique-titre') : '';
            lienComplet.href = bouton.getAttribute('data-historique-url-complet') || '#';
            corps.innerHTML = contenuChargement;

            if (!url) return;

            fetch(url, { credentials: 'same-origin' })
                .then(function (reponse) {
                    if (!reponse.ok) throw new Error('Échec du chargement (' + reponse.status + ')');
                    return reponse.text();
                })
                .then(function (html) {
                    corps.innerHTML = html;
                })
                .catch(function (erreur) {
                    console.error(erreur);
                    corps.innerHTML = '<div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle"></i> Impossible de charger l\'historique.</div>';
                });
        });
    })();

    // Bouton "afficher/masquer" sur les champs mot de passe (voir
    // resources/views/components/champ-mot-de-passe.blade.php) — demande
    // explicite du client, pour tous les mots de passe de la plateforme
    // (connexion, création/modification d'un compte, "Mon profil",
    // configuration mail SMTP...). Délégué sur `document` plutôt qu'un
    // addEventListener par bouton : fonctionne pour tous les champs,
    // présents dès le chargement de la page comme ajoutés dynamiquement
    // ensuite, sans rien à répéter sur chaque écran.
    document.addEventListener('click', function (evenement) {
        const bouton = evenement.target.closest('.toggle-mot-de-passe');
        if (!bouton) return;

        const champ = bouton.closest('.input-group')?.querySelector('input');
        if (!champ) return;

        const futureVisible = champ.type === 'password';
        champ.type = futureVisible ? 'text' : 'password';

        const icone = bouton.querySelector('i');
        if (icone) {
            icone.classList.toggle('bi-eye', !futureVisible);
            icone.classList.toggle('bi-eye-slash', futureVisible);
        }
        bouton.setAttribute('aria-label', futureVisible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
    });

    // Badge "non lus" de la cloche de notifications + son de notification
    // (demande explicite du client) — sondage périodique, toutes les 30
    // secondes, sur TOUTE page de l'application (pas seulement l'écran
    // Notifications lui-même), pour que la pastille se tienne à jour et que
    // le son se joue même si on reste sur le tableau de bord ou un autre
    // écran pendant qu'une notification arrive. Pas d'infrastructure
    // websocket sur l'hébergement du client, d'où ce sondage plutôt qu'un
    // push temps réel.
    //
    // Le son ne se joue que lorsque le compteur AUGMENTE par rapport à sa
    // valeur précédente (jamais simplement parce qu'il est positif) : sinon
    // il se déclencherait à chaque sondage tant qu'il reste au moins une
    // notification non lue, au lieu d'une seule fois à son arrivée.
    (function () {
        const badgeNotifications = document.getElementById('notifications-badge-nonlues');
        const boutonSon = document.getElementById('sonNotifToggle');
        const iconeSon = document.getElementById('sonNotifIcone');

        const CLE_PREFERENCE_SON = 'ingridd-son-notifications';

        function sonActif() {
            return localStorage.getItem(CLE_PREFERENCE_SON) !== '0';
        }

        function actualiserIconeSon() {
            if (!boutonSon || !iconeSon) return;
            const actif = sonActif();
            iconeSon.className = actif ? 'bi bi-volume-up-fill' : 'bi bi-volume-mute-fill';
            boutonSon.title = actif ? 'Désactiver le son des notifications' : 'Activer le son des notifications';
        }

        actualiserIconeSon();

        if (boutonSon) {
            boutonSon.addEventListener('click', function () {
                localStorage.setItem(CLE_PREFERENCE_SON, sonActif() ? '0' : '1');
                actualiserIconeSon();
            });
        }

        // Deux notes brèves générées via la Web Audio API plutôt qu'un
        // fichier audio importé : pas de fichier à héberger/livrer (ni
        // question de licence), et ça reste un simple "ding" léger.
        function jouerSon() {
            if (!sonActif()) return;

            try {
                const Contexte = window.AudioContext || window.webkitAudioContext;
                if (!Contexte) return;
                const contexte = new Contexte();
                const maintenant = contexte.currentTime;

                [660, 880].forEach(function (frequence, index) {
                    const oscillateur = contexte.createOscillator();
                    const volume = contexte.createGain();
                    oscillateur.type = 'sine';
                    oscillateur.frequency.value = frequence;
                    const depart = maintenant + index * 0.11;
                    volume.gain.setValueAtTime(0.0001, depart);
                    volume.gain.exponentialRampToValueAtTime(0.18, depart + 0.015);
                    volume.gain.exponentialRampToValueAtTime(0.0001, depart + 0.22);
                    oscillateur.connect(volume);
                    volume.connect(contexte.destination);
                    oscillateur.start(depart);
                    oscillateur.stop(depart + 0.24);
                });

                setTimeout(function () { contexte.close(); }, 600);
            } catch (erreur) {
                console.error(erreur);
            }
        }

        function majBadge(element, nombre) {
            if (!element) return;
            element.classList.toggle('d-none', nombre === 0);
            element.textContent = nombre > 9 ? '9+' : String(nombre);
        }

        // Valeur de départ = celle déjà affichée au chargement de la page
        // (voir le bloc PHP tout en haut du fichier) : le son ne doit JAMAIS
        // se jouer juste parce qu'il y avait déjà des non-lus en arrivant
        // sur la page, seulement quand ça augmente pendant qu'on y est.
        let dernierNotifications = {{ (int) $nombreNotificationsNonLues }};

        const urlNotifications = {{ \Illuminate\Support\Js::from(route('gestion.notifications.nombre-non-lues')) }};

        function sonder(url) {
            return fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (reponse) { return reponse.ok ? reponse.json() : null; })
                .catch(function (erreur) { console.error(erreur); return null; });
        }

        function actualiser() {
            sonder(urlNotifications).then(function (resultat) {
                const nombreNotifications = resultat ? (resultat.nombre || 0) : dernierNotifications;
                const nouveauteNotifications = nombreNotifications > dernierNotifications;

                majBadge(badgeNotifications, nombreNotifications);

                if (nouveauteNotifications) jouerSon();

                dernierNotifications = nombreNotifications;
            });
        }

        setInterval(actualiser, 30000);
    })();

    // Formulaires de filtre "automatiques" — demande explicite du client
    // ("les filtres ne sont pas automatique, genre en même temps quand on
    // saisie") : tout formulaire marqué .form-filtres-auto (voir d'abord
    // resources/views/gestion/documents/index.blade.php) se soumet lui-même
    // dès qu'un <select> change (immédiat), et dès qu'un champ texte est
    // modifié mais seulement après un court délai sans frappe (pour ne pas
    // soumettre à CHAQUE lettre tapée, ce qui rechargerait la page en
    // continu). Délégué une seule fois ici plutôt que répété sur chaque
    // écran filtrable — un écran l'adopte simplement en ajoutant la classe à
    // son <form>, sans rien écrire en JS de son côté.
    //
    // Reste un vrai rechargement de page à chaque soumission (cette
    // application ne fait du filtrage "en direct" par AJAX nulle part
    // ailleurs non plus) : le champ Recherche reprend donc le focus ET
    // la position du curseur au chargement quand il contient déjà une
    // valeur, pour ne pas avoir à recliquer dedans à chaque pause de frappe.
    document.querySelectorAll('.form-filtres-auto').forEach(function (formulaire) {
        let delaiRecherche = null;

        formulaire.querySelectorAll('select').forEach(function (champ) {
            champ.addEventListener('change', function () { formulaire.requestSubmit(); });
        });

        formulaire.querySelectorAll('input[type="text"], input[type="search"]').forEach(function (champ) {
            champ.addEventListener('input', function () {
                clearTimeout(delaiRecherche);
                delaiRecherche = setTimeout(function () { formulaire.requestSubmit(); }, 600);
            });

            if (champ.value) {
                champ.focus();
                const position = champ.value.length;
                champ.setSelectionRange(position, position);
            }
        });
    });
</script>
@yield('scripts')
</body>
</html>
