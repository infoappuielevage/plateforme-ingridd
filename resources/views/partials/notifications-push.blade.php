{{--
    Bouton de bascule "Notifications push navigateur" (demande explicite du
    client, "intégrer des notifications push") — inclus à la fois dans
    layouts/gestion.blade.php et layouts/portail.blade.php, pour les DEUX
    publics (voir le docblock de routes/web.php, groupe "notifications-push").

    Masqué automatiquement si :
    - le navigateur ne supporte pas le Web Push (Safari ancien, navigateur
      sans Service Worker...) ;
    - aucune clé VAPID n'est configurée côté serveur (voir config/webpush.php
      — tant que l'administrateur n'a pas lancé
      `php artisan ingridd:generer-cles-vapid`, ce bouton reste invisible,
      la cloche/le canal "database" continuent de fonctionner normalement).

    Un navigateur hors contexte sécurisé (ni HTTPS, ni localhost/127.0.0.1)
    refuse de toute façon la demande d'abonnement — voir les échanges avec le
    client sur ce point (domaine HTTPS prévu, ou certificat local si accès
    par IP sur plusieurs postes).
--}}
@if (config('webpush.public_key'))
    <button type="button" id="pushNotifToggle" class="topbar-icon-btn d-none" title="Activer les notifications push">
        <i class="bi bi-bell-slash" id="pushNotifIcone"></i>
    </button>

    <script>
        (function () {
            const VAPID_PUBLIC_KEY = @json(config('webpush.public_key'));
            const bouton = document.getElementById('pushNotifToggle');
            const icone = document.getElementById('pushNotifIcone');

            if (!bouton || !('serviceWorker' in navigator) || !('PushManager' in window)) {
                return;
            }

            function urlBase64ToUint8Array(base64String) {
                const padding = '='.repeat((4 - base64String.length % 4) % 4);
                const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
                const rawData = window.atob(base64);
                const outputArray = new Uint8Array(rawData.length);
                for (let i = 0; i < rawData.length; ++i) {
                    outputArray[i] = rawData.charCodeAt(i);
                }
                return outputArray;
            }

            function metaCsrf() {
                return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
            }

            function majBouton(abonne) {
                bouton.title = abonne ? 'Désactiver les notifications push' : 'Activer les notifications push';
                icone.className = abonne ? 'bi bi-bell-fill' : 'bi bi-bell-slash';
            }

            navigator.serviceWorker.register('/service-worker.js').then(function (registration) {
                bouton.classList.remove('d-none');

                return registration.pushManager.getSubscription().then(function (subscription) {
                    majBouton(!!subscription);

                    bouton.addEventListener('click', function () {
                        registration.pushManager.getSubscription().then(function (abonnementActuel) {
                            if (abonnementActuel) {
                                fetch('{{ route('notifications-push.desabonner') }}', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': metaCsrf() },
                                    body: JSON.stringify({ endpoint: abonnementActuel.endpoint }),
                                }).finally(function () {
                                    abonnementActuel.unsubscribe().then(function () { majBouton(false); });
                                });

                                return;
                            }

                            registration.pushManager.subscribe({
                                userVisibleOnly: true,
                                applicationServerKey: urlBase64ToUint8Array(VAPID_PUBLIC_KEY),
                            }).then(function (nouvelAbonnement) {
                                return fetch('{{ route('notifications-push.abonner') }}', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': metaCsrf() },
                                    body: JSON.stringify({
                                        endpoint: nouvelAbonnement.endpoint,
                                        keys: {
                                            p256dh: arrayBufferToBase64(nouvelAbonnement.getKey('p256dh')),
                                            auth: arrayBufferToBase64(nouvelAbonnement.getKey('auth')),
                                        },
                                        navigateur: navigator.userAgent,
                                    }),
                                }).then(function () { majBouton(true); });
                            }).catch(function (erreur) {
                                console.error('Abonnement aux notifications push impossible :', erreur);
                            });
                        });
                    });
                });
            }).catch(function (erreur) {
                console.error('Service worker non enregistré :', erreur);
            });

            function arrayBufferToBase64(buffer) {
                const bytes = new Uint8Array(buffer);
                let binaire = '';
                for (let i = 0; i < bytes.byteLength; i++) {
                    binaire += String.fromCharCode(bytes[i]);
                }
                return window.btoa(binaire);
            }
        })();
    </script>
@endif
