/**
 * Service Worker "Web Push" (demande explicite du client, "intégrer des
 * notifications push") — doit être servi depuis la RACINE du site
 * (/service-worker.js, pas /js/service-worker.js) : la portée ("scope")
 * d'un Service Worker est par défaut le dossier où il est servi, et il doit
 * pouvoir intercepter les notifications push pour TOUTE l'application
 * (espace de gestion ET espace enseignant), pas seulement un sous-dossier.
 *
 * Servi tel quel par le serveur (aucun build/bundler nécessaire, voir
 * public/.htaccess, qui laisse passer tout fichier existant sur disque) —
 * voir resources/views/partials/notifications-push.blade.php pour son
 * enregistrement côté navigateur.
 */

self.addEventListener('push', function (event) {
    let donnees = {};

    try {
        donnees = event.data ? event.data.json() : {};
    } catch (erreur) {
        donnees = { title: 'INGRIDD', body: event.data ? event.data.text() : '' };
    }

    const titre = donnees.title || 'INGRIDD — Archives & Documents';
    const options = {
        body: donnees.body || '',
        icon: '/favicon.ico',
        data: { url: donnees.url || '/' },
    };

    event.waitUntil(self.registration.showNotification(titre, options));
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();

    const url = event.notification.data && event.notification.data.url ? event.notification.data.url : '/';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientList) {
            for (const client of clientList) {
                if (client.url === url && 'focus' in client) {
                    return client.focus();
                }
            }

            if (self.clients.openWindow) {
                return self.clients.openWindow(url);
            }
        })
    );
});
