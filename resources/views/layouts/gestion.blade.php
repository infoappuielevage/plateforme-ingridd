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
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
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

        <nav class="sidebar-nav">
            <div class="sidebar-group-label">Général</div>
            <a href="{{ route('gestion.dashboard') }}" class="sidebar-link {{ request()->routeIs('gestion.dashboard') ? 'active' : '' }}" title="Tableau de bord">
                <i class="bi bi-grid-1x2-fill"></i><span class="sidebar-label">Tableau de bord</span>
            </a>

            @if (\App\Support\ResourceAccess::can('documents', 'view'))
                <div class="sidebar-group-label">Documents</div>
                {{--
                    `documents.voir`/`documents.telecharger` (voir routes/web.php)
                    vivent HORS du préfixe "gestion." (accessibles depuis
                    n'importe quel module) — sans ce `orWhere`, ouvrir l'aperçu
                    d'un fichier ne laissait plus AUCUNE entrée active dans ce
                    menu, perte de repère signalée par le client ("on ne sait
                    plus sur quel menu on se trouve"). "Tous les documents" ne
                    sert de repère QUE pour un document réellement générique
                    (voir $ressourceDocumentPrevisualise ci-dessus) — un
                    document d'un écran dédié (Recettes, Contrats...) active
                    plutôt SON propre lien ci-dessous.
                --}}
                <a href="{{ route('gestion.documents.index') }}" class="sidebar-link {{ (request()->routeIs('gestion.documents.*') && ! request()->boolean('corbeille')) || (request()->routeIs('documents.voir') && ! $ressourceDocumentPrevisualise) ? 'active' : '' }}" title="Tous les documents">
                    <i class="bi bi-file-earmark-text-fill"></i><span class="sidebar-label">Tous les documents</span>
                </a>
            @endif

            @if (\App\Support\ResourceAccess::can('documents', 'delete'))
                <a href="{{ route('gestion.documents.index', ['corbeille' => 1]) }}" class="sidebar-link {{ request()->routeIs('gestion.documents.*') && request()->boolean('corbeille') ? 'active' : '' }}" title="Corbeille">
                    <i class="bi bi-trash3-fill"></i><span class="sidebar-label">Corbeille</span>
                </a>
            @endif

            @if (\App\Support\ResourceAccess::can('sessions_deliberation', 'view'))
                <a href="{{ route('gestion.sessions-deliberation.index') }}" class="sidebar-link {{ request()->routeIs('gestion.sessions-deliberation.*') || $ressourceDocumentPrevisualise === 'sessions_deliberation' ? 'active' : '' }}" title="PV de délibération">
                    <i class="bi bi-clipboard2-check-fill"></i><span class="sidebar-label">PV de délibération</span>
                </a>
            @endif

            @if (\App\Support\ResourceAccess::can('sessions_releves', 'view'))
                <a href="{{ route('gestion.sessions-releves.index') }}" class="sidebar-link {{ request()->routeIs('gestion.sessions-releves.*') || $ressourceDocumentPrevisualise === 'sessions_releves' ? 'active' : '' }}" title="Relevés de notes">
                    <i class="bi bi-journal-text"></i><span class="sidebar-label">Relevés de notes</span>
                </a>
            @endif

            @if (\App\Support\ResourceAccess::can('pv_soutenances', 'view'))
                <a href="{{ route('gestion.pv-soutenances.index') }}" class="sidebar-link {{ request()->routeIs('gestion.pv-soutenances.*') || $ressourceDocumentPrevisualise === 'pv_soutenances' ? 'active' : '' }}" title="PV de soutenance">
                    <i class="bi bi-mortarboard-fill"></i><span class="sidebar-label">PV de soutenance</span>
                </a>
            @endif

            {{-- "Sessions de soutenance" — demande explicite du client, lien
                 SÉPARÉ juste après "PV de soutenance" (question posée avant
                 implémentation, réponse explicite du client : "Nouveau
                 lien, juste après 'PV de soutenance' (Recommandé)"), voir le
                 docblock de App\Http\Controllers\SessionSoutenanceController. --}}
            @if (\App\Support\ResourceAccess::can('sessions_soutenance', 'view'))
                <a href="{{ route('gestion.sessions-soutenance.index') }}" class="sidebar-link {{ request()->routeIs('gestion.sessions-soutenance.*') || $ressourceDocumentPrevisualise === 'sessions_soutenance' ? 'active' : '' }}" title="Sessions de soutenance">
                    <i class="bi bi-calendar2-range-fill"></i><span class="sidebar-label">Sessions de soutenance</span>
                </a>
            @endif

            @if (\App\Support\ResourceAccess::can('reunions', 'view'))
                <a href="{{ route('gestion.reunions.index') }}" class="sidebar-link {{ request()->routeIs('gestion.reunions.*') || $ressourceDocumentPrevisualise === 'reunions' ? 'active' : '' }}" title="PV de réunion">
                    <i class="bi bi-people-fill"></i><span class="sidebar-label">PV de réunion</span>
                </a>
            @endif

            @if (\App\Support\ResourceAccess::can('etudiants', 'view'))
                <a href="{{ route('gestion.etudiants.index') }}" class="sidebar-link {{ request()->routeIs('gestion.etudiants.*') || $ressourceDocumentPrevisualise === 'etudiants' ? 'active' : '' }}" title="Dossier étudiant">
                    <i class="bi bi-person-vcard-fill"></i><span class="sidebar-label">Dossier étudiant</span>
                </a>
            @endif

            {{-- Gestion des contrats — demande explicite du client
                 ("intègre à présent la gestion des contrat"), voir le
                 docblock de App\Http\Controllers\ContratController. Lien
                 direct vers "Tous les contrats" (voir $peutVoirContrats
                 ci-dessus pour pourquoi, plutôt qu'une catégorie précise) —
                 masqué si l'utilisateur n'a pas le droit de voir les
                 contrats. --}}
            @if ($peutVoirContrats)
                <a href="{{ route('gestion.contrats.tous') }}" class="sidebar-link {{ request()->routeIs('gestion.contrats.*') || $ressourceDocumentPrevisualise === 'contrats' ? 'active' : '' }}" title="Gestion des contrats">
                    <i class="bi bi-vector-pen"></i><span class="sidebar-label">Gestion des contrats</span>
                </a>
            @endif

            {{-- "Courrier & notes" — gestion des courriers (arrivée/départ)
                 et des notes d'information, demande explicite du client
                 ("pour la gestion des couriers je ne veux pas que sa soit
                 relier au document de meme que pour les notes
                 d'information"). Nouveau groupe dédié plutôt que
                 "Secrétariat" (qui ne montre que des types de document
                 épinglés avec dépôt de fichier, voir son commentaire
                 ci-dessus) : ces trois écrans n'ont justement AUCUN document,
                 donc ne peuvent plus y figurer — REMPLACE l'ancien
                 fonctionnement "épinglé Secrétariat" des codes TypeDocument
                 COURRIER/NOTE_INFORMATION (voir database/migrations/
                 2026_11_03_000001_retirer_courrier_note_information_du_secretariat.php). --}}
            @if (\App\Support\ResourceAccess::can('courriers_arrivee', 'view') || \App\Support\ResourceAccess::can('courriers_depart', 'view') || \App\Support\ResourceAccess::can('notes_information', 'view'))
                <div class="sidebar-group-label">Courrier &amp; notes</div>

                @if (\App\Support\ResourceAccess::can('courriers_arrivee', 'view'))
                    <a href="{{ route('gestion.courriers-arrivee.index') }}" class="sidebar-link {{ request()->routeIs('gestion.courriers-arrivee.*') ? 'active' : '' }}" title="Courrier — Arrivée">
                        <i class="bi bi-inbox-fill"></i><span class="sidebar-label">Courrier — Arrivée</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('courriers_depart', 'view'))
                    <a href="{{ route('gestion.courriers-depart.index') }}" class="sidebar-link {{ request()->routeIs('gestion.courriers-depart.*') ? 'active' : '' }}" title="Courrier — Départ">
                        <i class="bi bi-send-fill"></i><span class="sidebar-label">Courrier — Départ</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('notes_information', 'view'))
                    <a href="{{ route('gestion.notes-information.index') }}" class="sidebar-link {{ request()->routeIs('gestion.notes-information.*') ? 'active' : '' }}" title="Notes d'information">
                        <i class="bi bi-info-circle-fill"></i><span class="sidebar-label">Notes d'information</span>
                    </a>
                @endif
            @endif

            @foreach ($menuTypesDocuments as $groupe)
                <a href="#sidebarMenu{{ $groupe['cle'] }}" class="sidebar-link sidebar-link-toggle {{ $groupe['actifType'] ? 'active' : '' }}"
                   data-bs-toggle="collapse" role="button"
                   aria-expanded="{{ $groupe['actifType'] ? 'true' : 'false' }}" aria-controls="sidebarMenu{{ $groupe['cle'] }}"
                   title="{{ $groupe['libelle'] }}">
                    <i class="bi {{ $groupe['icone'] }}"></i>
                    <span class="sidebar-label">{{ $groupe['libelle'] }}</span>
                    <i class="bi bi-chevron-down sidebar-chevron"></i>
                </a>
                <div class="collapse {{ $groupe['actifType'] ? 'show' : '' }}" id="sidebarMenu{{ $groupe['cle'] }}">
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

            @if ($elementsSecretariat->isNotEmpty())
                <div class="sidebar-group-label">Secrétariat</div>
                @foreach ($elementsSecretariat as $element)
                    <a href="{{ $element['url'] }}" class="sidebar-link {{ $element['actif'] ? 'active' : '' }}" title="{{ $element['libelle'] }}">
                        <i class="bi bi-journal-bookmark-fill"></i><span class="sidebar-label">{{ $element['libelle'] }}</span>
                    </a>
                @endforeach
            @endif

            {{-- Finances — États financiers (demande explicite du client,
                 "intègre la gestion des États financières"), Gestion des
                 Recettes ("intègre la Gestion des Recette"), Gestion des
                 Dépenses ("intègre la GESTION des DEPENSES") et Liste des
                 étudiants (finances) ("intègre également la GESTION de la
                 listes des etudiant... dans la partie Finance"), voir
                 App\Http\Controllers\EtatFinancierController/
                 RecetteScolariteController/RecetteDossierController/
                 DepenseController/ListeFinanceEtudiantController. Les liens
                 "Gestion des recettes"/"Gestion des dépenses" mènent
                 directement au premier onglet plutôt qu'à leur route
                 d'accueil respective (simple redirection) — évite un
                 aller-retour HTTP inutile pour le visiteur qui clique depuis
                 la sidebar. --}}
            @if (\App\Support\ResourceAccess::can('etats_financiers', 'view') || \App\Support\ResourceAccess::can('recettes', 'view') || $premiereCategorieDepense || \App\Support\ResourceAccess::can('listes_finances_etudiants', 'view') || \App\Support\ResourceAccess::can('releves_bancaires', 'view') || \App\Support\ResourceAccess::can('dossier_impots', 'view'))
                <div class="sidebar-group-label">Finances</div>

                @if (\App\Support\ResourceAccess::can('etats_financiers', 'view'))
                    <a href="{{ route('gestion.etats-financiers.index') }}" class="sidebar-link {{ request()->routeIs('gestion.etats-financiers.*') || $ressourceDocumentPrevisualise === 'etats_financiers' ? 'active' : '' }}" title="États financiers">
                        <i class="bi bi-bar-chart-line-fill"></i><span class="sidebar-label">États financiers</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('recettes', 'view'))
                    <a href="{{ route('gestion.recettes.scolarite.index') }}" class="sidebar-link {{ request()->routeIs('gestion.recettes.*') || $ressourceDocumentPrevisualise === 'recettes' ? 'active' : '' }}" title="Gestion des recettes">
                        <i class="bi bi-cash-coin"></i><span class="sidebar-label">Gestion des recettes</span>
                    </a>
                @endif

                @if ($premiereCategorieDepense)
                    <a href="{{ route('gestion.depenses.index', ['typeDepense' => $premiereCategorieDepense->code]) }}" class="sidebar-link {{ request()->routeIs('gestion.depenses.*') || $ressourceDocumentPrevisualise === 'depenses' ? 'active' : '' }}" title="Gestion des dépenses">
                        <i class="bi bi-credit-card-2-front-fill"></i><span class="sidebar-label">Gestion des dépenses</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('listes_finances_etudiants', 'view'))
                    <a href="{{ route('gestion.listes-finances-etudiants.index') }}" class="sidebar-link {{ request()->routeIs('gestion.listes-finances-etudiants.*') || $ressourceDocumentPrevisualise === 'listes_finances_etudiants' ? 'active' : '' }}" title="Liste des étudiants (finances)">
                        <i class="bi bi-people-fill"></i><span class="sidebar-label">Liste des étudiants (finances)</span>
                    </a>
                @endif

                {{-- Comptabilité (07/12/2026) — Relevés bancaires et Dossier
                     impôts (attestations + correspondances), voir
                     ReleveBancaireController / ImpotDocumentController. --}}
                @if (\App\Support\ResourceAccess::can('releves_bancaires', 'view'))
                    <a href="{{ route('gestion.releves-bancaires.index') }}" class="sidebar-link {{ request()->routeIs('gestion.releves-bancaires.*') || $ressourceDocumentPrevisualise === 'releves_bancaires' ? 'active' : '' }}" title="Relevés bancaires">
                        <i class="bi bi-bank"></i><span class="sidebar-label">Relevés bancaires</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('dossier_impots', 'view'))
                    <a href="{{ route('gestion.impots.index', ['volet' => 'attestations']) }}" class="sidebar-link {{ request()->routeIs('gestion.impots', 'gestion.impots.*') || $ressourceDocumentPrevisualise === 'dossier_impots' ? 'active' : '' }}" title="Dossier impôts">
                        <i class="bi bi-receipt"></i><span class="sidebar-label">Dossier impôts</span>
                    </a>
                @endif
            @endif

            {{-- "Conformité réglementaire" — cinq menus "annuels" façon
                 "États financiers" ci-dessus (demande explicite du client,
                 "comme pour la gestion des états financiers, j'ai besoin
                 d'un menu pour la Gestion Classement du MESRI... Gestion
                 Certificat de Salubrité... Gestion Visa de Publicité...
                 Gestion des Assurances... Gestion OST"), chacun avec son
                 propre droit App\Support\ResourceAccess — même principe de
                 regroupement visuel que "Finances"/"Ressources humaines".
                 Regroupés ici plutôt que dans "Finances" : ce sont des
                 pièces réglementaires/administratives, pas financières. --}}
            @if (\App\Support\ResourceAccess::can('classement_mesri', 'view') || \App\Support\ResourceAccess::can('certificats_salubrite', 'view') || \App\Support\ResourceAccess::can('visas_publicite', 'view') || \App\Support\ResourceAccess::can('assurances', 'view') || \App\Support\ResourceAccess::can('ost', 'view'))
                <div class="sidebar-group-label">Conformité réglementaire</div>

                @if (\App\Support\ResourceAccess::can('classement_mesri', 'view'))
                    <a href="{{ route('gestion.classement-mesri.index') }}" class="sidebar-link {{ request()->routeIs('gestion.classement-mesri.*') || $ressourceDocumentPrevisualise === 'classement_mesri' ? 'active' : '' }}" title="Classement du MESRI">
                        <i class="bi bi-list-ol"></i><span class="sidebar-label">Classement du MESRI</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('certificats_salubrite', 'view'))
                    <a href="{{ route('gestion.certificats-salubrite.index') }}" class="sidebar-link {{ request()->routeIs('gestion.certificats-salubrite.*') || $ressourceDocumentPrevisualise === 'certificats_salubrite' ? 'active' : '' }}" title="Certificat de salubrité">
                        <i class="bi bi-droplet-fill"></i><span class="sidebar-label">Certificat de salubrité</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('visas_publicite', 'view'))
                    <a href="{{ route('gestion.visas-publicite.index') }}" class="sidebar-link {{ request()->routeIs('gestion.visas-publicite.*') || $ressourceDocumentPrevisualise === 'visas_publicite' ? 'active' : '' }}" title="Visa de publicité">
                        <i class="bi bi-megaphone-fill"></i><span class="sidebar-label">Visa de publicité</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('assurances', 'view'))
                    <a href="{{ route('gestion.assurances.index') }}" class="sidebar-link {{ request()->routeIs('gestion.assurances.*') || $ressourceDocumentPrevisualise === 'assurances' ? 'active' : '' }}" title="Assurances">
                        <i class="bi bi-shield-check"></i><span class="sidebar-label">Assurances</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('ost', 'view'))
                    <a href="{{ route('gestion.ost.index') }}" class="sidebar-link {{ request()->routeIs('gestion.ost.*') || $ressourceDocumentPrevisualise === 'ost' ? 'active' : '' }}" title="OST">
                        <i class="bi bi-heart-pulse-fill"></i><span class="sidebar-label">OST</span>
                    </a>
                @endif
            @endif

            {{-- "Sortie d'étude" — demande explicite du client ("ajoute un
                 menu pour les sorties d'étude"), promu depuis l'ancien
                 fonctionnement "épinglé Secrétariat" (voir le docblock
                 d'App\Http\Controllers\SortieEtudeController), EXACT MIROIR
                 structurel du groupe "Conformité réglementaire" ci-dessus
                 (choix explicite du client, "registre annuel simple") — un
                 groupe à part plutôt qu'ajouté à "Conformité réglementaire" :
                 une sortie d'étude n'est pas une pièce réglementaire. --}}
            @if (\App\Support\ResourceAccess::can('sorties_etude', 'view'))
                <div class="sidebar-group-label">Sortie d'étude</div>

                <a href="{{ route('gestion.sortie-etude.index') }}" class="sidebar-link {{ request()->routeIs('gestion.sortie-etude.*') || $ressourceDocumentPrevisualise === 'sorties_etude' ? 'active' : '' }}" title="Sortie d'étude">
                    <i class="bi bi-signpost-2-fill"></i><span class="sidebar-label">Sortie d'étude</span>
                </a>
            @endif

            {{-- "Bilan des cours en ligne" / "Candidats BTS" / "Attestations"
                 — trouvés sans écran dédié lors de l'audit du menu "Tous les
                 documents" (demande explicite du client, "verifiont le MENU
                 tous les document pour les types qui n'on pas d'ecran sur le
                 menue creons en comme comme pour les autres"), confirmés
                 vraiment nouveaux par le client — un groupe à part, regroupés
                 ensemble car décidés dans le même lot plutôt que rattachés
                 chacun à un groupe existant qui ne leur correspond pas
                 sémantiquement. EXACT MIROIR structurel du groupe
                 "Sortie d'étude" ci-dessus. "Bilan des cours en ligne"
                 renommé "Bilan des cours du soir" (demande explicite du
                 client) lors de sa restructuration. "Attestations" a rejoint
                 ce groupe plus tard (demande explicite du client, "peut tu
                 creer un ecran dedier uniquement pour les attestations a
                 part"), à l'exception du sous-type "Succès" — voir le
                 docblock d'App\Http\Controllers\AttestationController. --}}
            @if (\App\Support\ResourceAccess::can('bilans_cours_soir', 'view') || \App\Support\ResourceAccess::can('candidats_bts', 'view') || \App\Support\ResourceAccess::can('attestations', 'view'))
                <div class="sidebar-group-label">Autres registres</div>

                @if (\App\Support\ResourceAccess::can('bilans_cours_soir', 'view'))
                    <a href="{{ route('gestion.bilan-cours-soir.index') }}" class="sidebar-link {{ request()->routeIs('gestion.bilan-cours-soir.*') || $ressourceDocumentPrevisualise === 'bilans_cours_soir' ? 'active' : '' }}" title="Bilan des cours du soir">
                        <i class="bi bi-moon-stars-fill"></i><span class="sidebar-label">Bilan des cours du soir</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('candidats_bts', 'view'))
                    <a href="{{ route('gestion.candidats-bts.index') }}" class="sidebar-link {{ request()->routeIs('gestion.candidats-bts.*') || $ressourceDocumentPrevisualise === 'candidats_bts' ? 'active' : '' }}" title="Candidats BTS">
                        <i class="bi bi-person-badge-fill"></i><span class="sidebar-label">Candidats BTS</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('attestations', 'view'))
                    <a href="{{ route('gestion.attestations.index') }}" class="sidebar-link {{ request()->routeIs('gestion.attestations.*') || $ressourceDocumentPrevisualise === 'attestations' ? 'active' : '' }}" title="Attestations">
                        <i class="bi bi-patch-check-fill"></i><span class="sidebar-label">Attestations</span>
                    </a>
                @endif
            @endif

            {{-- "Ressources humaines" — demande explicite du client ("créer
                 une gestion des ressources humaines"), voir le docblock de
                 App\Http\Controllers\PersonnelController/EnseignantController.
                 Deux sous-menus pour deux modules séparés (choix explicite
                 du client), même principe de regroupement visuel que
                 "Finances" ci-dessus. --}}
            @if (\App\Support\ResourceAccess::can('personnel', 'view') || \App\Support\ResourceAccess::can('enseignants', 'view') || $premiereCategorieConge)
                <div class="sidebar-group-label">Ressources humaines</div>

                @if (\App\Support\ResourceAccess::can('personnel', 'view'))
                    <a href="{{ route('gestion.personnel.index') }}" class="sidebar-link {{ request()->routeIs('gestion.personnel.*') || $ressourceDocumentPrevisualise === 'personnel' ? 'active' : '' }}" title="Personnel">
                        <i class="bi bi-person-badge-fill"></i><span class="sidebar-label">Personnel</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('enseignants', 'view'))
                    <a href="{{ route('gestion.enseignants.index') }}" class="sidebar-link {{ request()->routeIs('gestion.enseignants.*') || $ressourceDocumentPrevisualise === 'enseignants' ? 'active' : '' }}" title="Enseignants">
                        <i class="bi bi-easel2-fill"></i><span class="sidebar-label">Enseignants</span>
                    </a>
                @endif

                {{-- "Gestion des congés" (demande explicite du client, "FAIT
                     un autre ecrran pour les AUTORISATION DE congés et
                     reprise comme pour la gestion des depenses") — rattachée
                     ici à "Ressources humaines" plutôt qu'à "Finances" (où
                     vit Dépenses, dont elle reprend pourtant l'architecture) :
                     un congé relève du personnel, pas des finances. Lien
                     direct vers $premiereCategorieConge, EXACT MIROIR du lien
                     "Gestion des dépenses" ci-dessus ; masqué si aucune
                     catégorie active n'existe encore (base pas encore seedée
                     — contrairement aux dépenses, les congés ne sont pas
                     seedés par défaut). --}}
                @if ($premiereCategorieConge)
                    <a href="{{ route('gestion.conges.index', ['typeConge' => $premiereCategorieConge->code]) }}" class="sidebar-link {{ request()->routeIs('gestion.conges.*') || $ressourceDocumentPrevisualise === 'conges' ? 'active' : '' }}" title="Gestion des congés">
                        <i class="bi bi-calendar2-x"></i><span class="sidebar-label">Gestion des congés</span>
                    </a>
                @endif
            @endif

            {{-- "Document INGRIDD" (demande explicite du client, "comme pour
                 les PV de soutenance, je veux un menu pour Document
                 INGRIDD") — DIX liens indépendants désormais (pattern
                 "plat", comme "Référentiels"/"Finances"/"Ressources
                 humaines" ci-dessus, plutôt qu'un sous-menu dépliable) :
                 chacun son propre droit App\Support\ResourceAccess (décision
                 explicite du client, "un droit séparé par sous-section"),
                 voir le docblock de App\Http\Controllers\
                 StatistiqueIngriddController et consorts. Conseil
                 scientifique/Conseil d'établissement (demande explicite du
                 client, "on a la gestion du conseil scientifique et la
                 gestion du conseil d'établissement") ont été ajoutés en
                 sixième/septième position, voir le docblock de
                 App\Http\Controllers\ConseilController. Fiches de
                 renseignement/Dossier INGRIDD/Cahier pédagogique (demande
                 explicite du client, "la gestion des fiche de
                 renseignement... la gestion des dossier INGRIDD... Gestion
                 Cahier Pédagogique") ont rejoint le groupe à leur tour en
                 huitième/neuvième/dixième position — voir le docblock de
                 App\Support\TypesEcranDedie. Liste des étudiants (demande
                 explicite du client, "COMME POUR LES FICHES DE
                 RENSEIGNEMENTS... FAIT DE MEME POUR LA GESTION DE LA LISTE
                 DES ETUDIANTS DANS UN ECRAN A PART") a rejoint le groupe à
                 son tour juste après "Fiches de renseignement", dont elle
                 est le MIROIR structurel. --}}
            @if (\App\Support\ResourceAccess::can('statistiques_ingridd', 'view')
                || \App\Support\ResourceAccess::can('rapports_ingridd', 'view')
                || \App\Support\ResourceAccess::can('canevas_memoires', 'view')
                || \App\Support\ResourceAccess::can('curricula', 'view')
                || \App\Support\ResourceAccess::can('syllabus', 'view')
                || \App\Support\ResourceAccess::can('conseil_scientifique', 'view')
                || \App\Support\ResourceAccess::can('conseil_etablissement', 'view')
                || \App\Support\ResourceAccess::can('fiches_renseignement', 'view')
                || \App\Support\ResourceAccess::can('listes_etudiants', 'view')
                || \App\Support\ResourceAccess::can('dossier_ingridd', 'view')
                || \App\Support\ResourceAccess::can('cahiers_pedagogiques', 'view')
                || \App\Support\ResourceAccess::can('autres_documents', 'view'))
                <div class="sidebar-group-label">Document INGRIDD</div>

                @if (\App\Support\ResourceAccess::can('statistiques_ingridd', 'view'))
                    <a href="{{ route('gestion.statistiques-ingridd.index') }}" class="sidebar-link {{ request()->routeIs('gestion.statistiques-ingridd.*') || $ressourceDocumentPrevisualise === 'statistiques_ingridd' ? 'active' : '' }}" title="Statistiques INGRIDD">
                        <i class="bi bi-graph-up-arrow"></i><span class="sidebar-label">Statistiques INGRIDD</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('rapports_ingridd', 'view'))
                    <a href="{{ route('gestion.rapports-ingridd.index') }}" class="sidebar-link {{ request()->routeIs('gestion.rapports-ingridd.*') || $ressourceDocumentPrevisualise === 'rapports_ingridd' ? 'active' : '' }}" title="Rapports de rentrée et de fin d'année">
                        <i class="bi bi-file-earmark-bar-graph-fill"></i><span class="sidebar-label">Rapports de rentrée/fin d'année</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('canevas_memoires', 'view'))
                    <a href="{{ route('gestion.canevas-memoire.show') }}" class="sidebar-link {{ request()->routeIs('gestion.canevas-memoire.*') || $ressourceDocumentPrevisualise === 'canevas_memoires' ? 'active' : '' }}" title="Canevas des mémoires">
                        <i class="bi bi-journal-richtext"></i><span class="sidebar-label">Canevas des mémoires</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('curricula', 'view'))
                    <a href="{{ route('gestion.curricula.index') }}" class="sidebar-link {{ request()->routeIs('gestion.curricula.*') || $ressourceDocumentPrevisualise === 'curricula' ? 'active' : '' }}" title="Curricula">
                        <i class="bi bi-signpost-split-fill"></i><span class="sidebar-label">Curricula</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('syllabus', 'view'))
                    <a href="{{ route('gestion.syllabus.index') }}" class="sidebar-link {{ request()->routeIs('gestion.syllabus.*') || $ressourceDocumentPrevisualise === 'syllabus' ? 'active' : '' }}" title="Syllabus">
                        <i class="bi bi-book-half"></i><span class="sidebar-label">Syllabus</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('conseil_scientifique', 'view'))
                    <a href="{{ route('gestion.conseils.index', ['typeConseil' => 'scientifique']) }}" class="sidebar-link {{ (request()->routeIs('gestion.conseils.*') && request()->route('typeConseil') === 'scientifique') || $ressourceDocumentPrevisualise === 'conseil_scientifique' ? 'active' : '' }}" title="Conseil scientifique">
                        <i class="bi bi-flask-fill"></i><span class="sidebar-label">Conseil scientifique</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('conseil_etablissement', 'view'))
                    <a href="{{ route('gestion.conseils.index', ['typeConseil' => 'etablissement']) }}" class="sidebar-link {{ (request()->routeIs('gestion.conseils.*') && request()->route('typeConseil') === 'etablissement') || $ressourceDocumentPrevisualise === 'conseil_etablissement' ? 'active' : '' }}" title="Conseil d'établissement">
                        <i class="bi bi-bank2"></i><span class="sidebar-label">Conseil d'établissement</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('fiches_renseignement', 'view'))
                    <a href="{{ route('gestion.fiches-renseignement.index') }}" class="sidebar-link {{ request()->routeIs('gestion.fiches-renseignement.*') || $ressourceDocumentPrevisualise === 'fiches_renseignement' ? 'active' : '' }}" title="Fiches de renseignement">
                        <i class="bi bi-file-earmark-text"></i><span class="sidebar-label">Fiches de renseignement</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('listes_etudiants', 'view'))
                    <a href="{{ route('gestion.listes-etudiants.index') }}" class="sidebar-link {{ request()->routeIs('gestion.listes-etudiants.*') || $ressourceDocumentPrevisualise === 'listes_etudiants' ? 'active' : '' }}" title="Liste des étudiants">
                        <i class="bi bi-people-fill"></i><span class="sidebar-label">Liste des étudiants</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('dossier_ingridd', 'view'))
                    <a href="{{ route('gestion.dossier-ingridd.index') }}" class="sidebar-link {{ request()->routeIs('gestion.dossier-ingridd.*') || $ressourceDocumentPrevisualise === 'dossier_ingridd' ? 'active' : '' }}" title="Dossier INGRIDD">
                        <i class="bi bi-archive-fill"></i><span class="sidebar-label">Dossier INGRIDD</span>
                    </a>
                @endif

                @if (\App\Support\ResourceAccess::can('cahiers_pedagogiques', 'view'))
                    <a href="{{ route('gestion.cahiers-pedagogiques.index') }}" class="sidebar-link {{ request()->routeIs('gestion.cahiers-pedagogiques.*') || $ressourceDocumentPrevisualise === 'cahiers_pedagogiques' ? 'active' : '' }}" title="Cahier pédagogique">
                        <i class="bi bi-journal-bookmark-fill"></i><span class="sidebar-label">Cahier pédagogique</span>
                    </a>
                @endif

                {{-- "Autres documents" (demande explicite du client,
                     "creer sur le menu une gestion des autres documents...
                     extensible... filtres facilement") — même principe que
                     "Fiches de renseignement" ci-dessus, référentiel des
                     types séparé (voir $elementsReferentiels plus haut). --}}
                @if (\App\Support\ResourceAccess::can('autres_documents', 'view'))
                    <a href="{{ route('gestion.autres-documents.index') }}" class="sidebar-link {{ request()->routeIs('gestion.autres-documents.*') || $ressourceDocumentPrevisualise === 'autres_documents' ? 'active' : '' }}" title="Autres documents">
                        <i class="bi bi-files"></i><span class="sidebar-label">Autres documents</span>
                    </a>
                @endif
            @endif

            @if ($elementsReferentiels->isNotEmpty())
                <div class="sidebar-group-label">Référentiels</div>
                @foreach ($elementsReferentiels as $ref)
                    <a href="{{ $ref['url'] }}" class="sidebar-link {{ $ref['actif'] ? 'active' : '' }}" title="{{ $ref['label'] }}">
                        <i class="bi {{ $ref['icone'] }}"></i><span class="sidebar-label">{{ $ref['label'] }}</span>
                    </a>
                @endforeach
            @endif

            {{-- Historique passe par ResourceAccess (un rôle non-admin peut s'en voir accorder la lecture) ; les trois autres restent réservés en dur à l'admin — voir chaque contrôleur. --}}
            @if ($utilisateurConnecte->role === \App\Models\User::ROLE_ADMIN || \App\Support\ResourceAccess::can('audit_logs', 'view'))
                <div class="sidebar-group-label">Administration</div>

                @if (\App\Support\ResourceAccess::can('audit_logs', 'view'))
                    <a href="{{ route('gestion.historique.index') }}" class="sidebar-link {{ request()->routeIs('gestion.historique.*') ? 'active' : '' }}" title="Historique">
                        <i class="bi bi-journal-text"></i><span class="sidebar-label">Historique</span>
                    </a>
                @endif

                @if ($utilisateurConnecte->role === \App\Models\User::ROLE_ADMIN)
                    <a href="{{ route('gestion.roles.index') }}" class="sidebar-link {{ request()->routeIs('gestion.roles.*') ? 'active' : '' }}" title="Rôles et permissions">
                        <i class="bi bi-person-badge-fill"></i><span class="sidebar-label">Rôles &amp; permissions</span>
                    </a>
                    <a href="{{ route('gestion.utilisateurs.index') }}" class="sidebar-link {{ request()->routeIs('gestion.utilisateurs.*') ? 'active' : '' }}" title="Utilisateurs">
                        <i class="bi bi-people-fill"></i><span class="sidebar-label">Utilisateurs</span>
                    </a>
                    {{--
                        Sous-menu "Système" — regroupe Sauvegardes, Corbeilles,
                        Mode maintenance et Mises à jour (demande explicite du
                        client : "réorganiser le menu Administration dans un
                        sous-menu Système plus clair", les quatre écrans
                        existaient avant à plat ici) — même principe de
                        collapse que $sectionParametresActive ci-dessous
                        (sidebar-link-toggle + sidebar-sublink). Toute future
                        page "Système" (ex. Fichiers temporaires & cache)
                        n'a qu'à ajouter une entrée à $sectionSystemeActive et
                        un <a> sidebar-sublink dans ce même bloc.
                    --}}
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
                       aria-expanded="{{ $sectionSystemeActive ? 'true' : 'false' }}" aria-controls="sidebarMenuSysteme"
                       title="Système">
                        <i class="bi bi-hdd-stack-fill"></i>
                        <span class="sidebar-label">Système</span>
                        <i class="bi bi-chevron-down sidebar-chevron"></i>
                    </a>
                    <div class="collapse {{ $sectionSystemeActive ? 'show' : '' }}" id="sidebarMenuSysteme">
                        <a href="{{ route('gestion.sauvegardes.index') }}" class="sidebar-link sidebar-sublink {{ request()->routeIs('gestion.sauvegardes.*') ? 'active' : '' }}" title="Sauvegardes">
                            <span class="sidebar-label">Sauvegardes</span>
                        </a>
                        <a href="{{ route('gestion.corbeilles.index') }}" class="sidebar-link sidebar-sublink {{ request()->routeIs('gestion.corbeilles.*') ? 'active' : '' }}" title="Corbeilles">
                            <span class="sidebar-label">Corbeilles</span>
                        </a>
                        <a href="{{ route('gestion.maintenance.index') }}" class="sidebar-link sidebar-sublink {{ request()->routeIs('gestion.maintenance.*') ? 'active' : '' }}" title="Mode maintenance">
                            <span class="sidebar-label">Mode maintenance</span>
                        </a>
                        <a href="{{ route('gestion.mises-a-jour.index') }}" class="sidebar-link sidebar-sublink {{ request()->routeIs('gestion.mises-a-jour.*') ? 'active' : '' }}" title="Mises à jour">
                            <span class="sidebar-label">Mises à jour</span>
                        </a>
                        <a href="{{ route('gestion.fichiers-temporaires.index') }}" class="sidebar-link sidebar-sublink {{ request()->routeIs('gestion.fichiers-temporaires.*') ? 'active' : '' }}" title="Fichiers temporaires &amp; cache">
                            <span class="sidebar-label">Fichiers temporaires &amp; cache</span>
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
                       aria-expanded="{{ $sectionParametresActive ? 'true' : 'false' }}" aria-controls="sidebarMenuParametres"
                       title="Paramètres">
                        <i class="bi bi-gear-fill"></i>
                        <span class="sidebar-label">Paramètres</span>
                        <i class="bi bi-chevron-down sidebar-chevron"></i>
                    </a>
                    <div class="collapse {{ $sectionParametresActive ? 'show' : '' }}" id="sidebarMenuParametres">
                        @foreach (\App\Http\Controllers\ParametresController::SECTIONS as $cle => $libelle)
                            <a href="{{ route('gestion.parametres.index', ['section' => $cle]) }}" class="sidebar-link sidebar-sublink {{ $sectionParametresActive && $sectionParametresActuelle === $cle ? 'active' : '' }}" title="{{ $libelle }}">
                                <span class="sidebar-label">{{ $libelle }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            @endif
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
        const lienActif = document.querySelector('.sidebar-nav .sidebar-link.active');
        if (lienActif) {
            lienActif.scrollIntoView({ block: 'center' });
        }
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
