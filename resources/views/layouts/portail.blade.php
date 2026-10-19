{{--
    Layout de l'espace personnel enseignant ("Ressources humaines" > Enseignant,
    demande explicite du client) — voir le docblock de App\Http\Controllers\
    Portail\PortailController.

    Sidebar gauche (demande explicite du client, "intègre un menu à gauche
    comme ce qui est fait dans les autres tableaux de bord") — REVIENT sur le
    choix initial de ce layout ("minimal, pas de sidebar"), voir l'historique
    de ce fichier. MÊME STRUCTURE/CLASSES CSS que layouts/gestion.blade.php
    (app-shell / app-sidebar / app-main / app-topbar / app-content — même
    public/css/style.css, copié tel quel), pour que l'espace enseignant ait
    la même ossature visuelle que les autres tableaux de bord de la
    plateforme, mais avec un menu réduit à SEULEMENT les trois sections de cet
    espace (Tableau de bord / Mon profil / Mes documents) — jamais les liens
    de App\Support\ResourceAccess, qu'un enseignant n'a de toute façon jamais
    le droit de voir (voir le docblock de PortailController : "un enseignant
    ne doit voir QUE son profil et ses documents, jamais le reste de la
    plateforme").
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    {{-- Nécessaire pour les requêtes fetch() JS de resources/views/partials/notifications-push.blade.php. --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if (config('webpush.public_key'))
        <meta name="vapid-public-key" content="{{ config('webpush.public_key') }}">
    @endif
    <title>@yield('title', 'Mon espace') - {{ $parametresGlobaux->nom_application }}</title>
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
</head>
<body>

@php
    // Cloche de notifications (demande explicite du client, "le tableau de
    // bord enseignant n'est pas assez riche") — MIROIR volontaire du même
    // bloc dans layouts/gestion.blade.php, voir son commentaire. Pas de
    // badge Messagerie ici : cet espace n'a jamais eu de messagerie (voir le
    // docblock de la classe PortailController).
    $notificationsRecentes = auth()->user()->notifications()->latest()->limit(8)->get();
    $nombreNotificationsNonLues = auth()->user()->unreadNotifications()->count();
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
            <div class="sidebar-group-label">Mon espace</div>
            <a href="{{ route('portail.tableau-de-bord') }}" class="sidebar-link {{ request()->routeIs('portail.tableau-de-bord') ? 'active' : '' }}" title="Tableau de bord">
                <i class="bi bi-speedometer2"></i><span class="sidebar-label">Tableau de bord</span>
            </a>
            <a href="{{ route('portail.profil.edit') }}" class="sidebar-link {{ request()->routeIs('portail.profil.*') ? 'active' : '' }}" title="Mon profil">
                <i class="bi bi-person-vcard"></i><span class="sidebar-label">Mon profil</span>
            </a>
            <a href="{{ route('portail.documents.index') }}" class="sidebar-link {{ request()->routeIs('portail.documents.*') ? 'active' : '' }}" title="Mes documents">
                <i class="bi bi-folder2-open"></i><span class="sidebar-label">Mes documents</span>
            </a>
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

            <div class="ms-auto d-flex align-items-center gap-2">
                <button type="button" id="themeToggle" class="topbar-icon-btn" title="Changer de thème">
                    <i class="bi bi-moon-stars-fill" id="themeIcon"></i>
                </button>

                @include('partials.notifications-push')

                <div class="dropdown">
                    <button type="button" class="topbar-icon-btn" data-bs-toggle="dropdown" data-bs-auto-close="outside" title="Notifications">
                        <i class="bi bi-bell-fill"></i>
                        <span class="notif-dot {{ $nombreNotificationsNonLues > 0 ? '' : 'd-none' }}" id="notifications-badge-nonlues">{{ $nombreNotificationsNonLues > 9 ? '9+' : $nombreNotificationsNonLues }}</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shadow-sm p-0" style="width: 320px; max-width: 90vw;">
                        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                            <span class="fw-semibold small">Notifications</span>
                            @if ($nombreNotificationsNonLues > 0)
                                <form method="POST" action="{{ route('portail.notifications.tout-marquer-comme-lu') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-link btn-sm p-0 small">Tout marquer comme lu</button>
                                </form>
                            @endif
                        </div>
                        <div style="max-height: 360px; overflow-y: auto;">
                            @forelse ($notificationsRecentes as $notification)
                                <form method="POST" action="{{ route('portail.notifications.marquer-comme-lue', $notification->id) }}"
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
                        <a href="{{ route('portail.notifications.index') }}" class="dropdown-item text-center small border-top py-2">Voir toutes mes notifications</a>
                    </div>
                </div>

                <div class="dropdown">
                    <button type="button" class="btn btn-sm d-flex align-items-center gap-2 border" data-bs-toggle="dropdown">
                        <span class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold" style="width:28px;height:28px;font-size:.75rem;">
                            {{ \Illuminate\Support\Str::of(auth()->user()->name)->substr(0, 1) }}
                        </span>
                        <span class="d-none d-md-inline">{{ auth()->user()->name }}</span>
                        <i class="bi bi-chevron-down small"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shadow-sm">
                        <a href="{{ route('portail.profil.edit') }}" class="dropdown-item"><i class="bi bi-person-circle me-2"></i>Mon profil</a>
                        <div class="dropdown-divider"></div>
                        <form action="{{ route('portail.deconnexion') }}" method="POST">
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

            @yield('content')
        </main>

        <footer class="text-center text-muted small py-3">
            &copy; {{ date('Y') }} {{ $parametresGlobaux->nom_application }}.
        </footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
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

    {{-- Repli/dépli de la sidebar — MIROIR EXACT du même bloc dans layouts/gestion.blade.php. --}}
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
</script>
<script>
    // Pastille de la cloche de notifications — MIROIR simplifié (pas de son,
    // pas de badge Messagerie : cet espace n'en a pas) du sondage équivalent
    // dans layouts/gestion.blade.php, voir son commentaire pour le détail.
    (function () {
        const badge = document.getElementById('notifications-badge-nonlues');
        if (!badge) return;

        let dernierNombre = {{ (int) $nombreNotificationsNonLues }};
        const url = {{ \Illuminate\Support\Js::from(route('portail.notifications.nombre-non-lues')) }};

        function actualiser() {
            fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (reponse) { return reponse.ok ? reponse.json() : null; })
                .then(function (resultat) {
                    const nombre = resultat ? (resultat.nombre || 0) : dernierNombre;
                    badge.classList.toggle('d-none', nombre === 0);
                    badge.textContent = nombre > 9 ? '9+' : String(nombre);
                    dernierNombre = nombre;
                })
                .catch(function (erreur) { console.error(erreur); });
        }

        setInterval(actualiser, 30000);
    })();
</script>
<script>
    {{--
        Script DÉLÉGUÉ pour les instances de resources/views/components/
        repeteur-texte.blade.php sur cette page (modules enseignés, adresses
        mail/contacts secondaires sur "Mon profil") — MIROIR EXACT du même
        bloc dans layouts/gestion.blade.php, voir son commentaire pour le
        détail.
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
</script>
<script>
    {{--
        Bouton "afficher/masquer" sur les champs mot de passe (voir
        resources/views/components/champ-mot-de-passe.blade.php, utilisé
        désormais aussi sur "Mon profil" de cet espace, demande explicite du
        client "intègre la gestion des mots de passe") — MIROIR EXACT du
        même bloc dans layouts/gestion.blade.php, voir son commentaire pour
        le détail.
    --}}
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
</script>
<script>
    {{--
        Animation de comptage pour les cartes .stat-card (voir
        resources/views/portail/tableau-de-bord.blade.php, demande explicite
        du client "le tableau d bord enseignant manque de vie") — MIROIR
        EXACT du même script dans resources/views/layouts/gestion.blade.php,
        voir son commentaire pour le détail.
    --}}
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
</script>
</body>
</html>
