/* The panel bell on Firebase Web Push, the browser side. The administrator allows notifications once, from the button in the bell (a browser
   only shows its permission question on a click); this file then registers the panel's service worker (public/pwa-sw.js), asks Firebase for the
   browser's token and gives it to the server (window.NOTIFICATIONS_API.saveFcmTokenUrl). What arrives is handled by the worker: it hands a message to
   the open page, which this file passes to the bell (public/js/modal.js listens for `notifications:push`), or it draws the system notification
   itself. Without the Firebase web settings (window.NOTIFICATIONS_API.webPush.configured), without a browser that can do web push, or without the
   permission, nothing here runs and the bell updates when a page opens, as before. */
(function () {
    'use strict';

    var api = window.NOTIFICATIONS_API || {};
    var webPush = api.webPush;
    var config = window.firebaseConfig || {};
    var SDK = 'https://www.gstatic.com/firebasejs/10.7.2/';
    var SYNCED = 'adminWebPushSynced';
    var ACCOUNT = String(window.ADMIN_ID === undefined ? '' : window.ADMIN_ID);

    if (!webPush || !webPush.configured || !config.apiKey || !config.vapidKey) return;
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || typeof Notification === 'undefined') return;

    // the worker hands a message to the page that is open
    navigator.serviceWorker.addEventListener('message', function (event) {
        if (event.data && event.data.type === 'admin-bell' && event.data.notification) {
            document.dispatchEvent(new CustomEvent('notifications:push', {detail: event.data.notification}));
        }
    });

    function csrf() {
        return (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    }

    async function register() {
        await navigator.serviceWorker.register(webPush.sw, {scope: webPush.scope});
        var registration = await navigator.serviceWorker.ready;
        var modules = await Promise.all([import(SDK + 'firebase-app.js'), import(SDK + 'firebase-messaging.js')]);
        var app = modules[0].getApps().length ? modules[0].getApp() : modules[0].initializeApp(config);
        var token = await modules[1].getToken(modules[1].getMessaging(app), {vapidKey: config.vapidKey, serviceWorkerRegistration: registration});
        if (!token) throw new Error('no push token');

        var res = await fetch(api.saveFcmTokenUrl, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf()},
            credentials: 'same-origin',
            body: JSON.stringify({token: token})
        });
        if (!res.ok) throw new Error('the server refused the push token');
        try { sessionStorage.setItem(SYNCED, ACCOUNT); } catch (e) { /* private mode: it just syncs again next page */ }
    }

    function safely() {
        return register().catch(function (error) { console.warn('Panel notifications: the browser could not be registered.', error); });
    }

    // signing out forgets this browser on the server: the next sign-in must register it again, whatever this tab remembers
    document.addEventListener('click', function (event) {
        var link = event.target && event.target.closest ? event.target.closest('a[href*="auth/logout"]') : null;
        if (link) {
            try { sessionStorage.removeItem(SYNCED); } catch (e) { /* nothing was kept */ }
        }
    }, true);

    document.addEventListener('DOMContentLoaded', function () {
        var box = document.querySelector('[data-bell-enable-box]');
        var button = box ? box.querySelector('[data-bell-enable]') : null;

        if (Notification.permission === 'granted') {
            // allowed already: keep the server's copy of this browser's token current, once per browser session
            var synced = false;
            try { synced = ACCOUNT !== '' && sessionStorage.getItem(SYNCED) === ACCOUNT; } catch (e) { synced = false; }
            if (!synced) safely();
        } else if (Notification.permission === 'default' && box && button) {
            box.hidden = false;
            button.addEventListener('click', function () {
                button.disabled = true;
                Notification.requestPermission().then(function (permission) {
                    box.hidden = true;
                    if (permission === 'granted') return safely();
                }).catch(function () { box.hidden = true; });
            });
        }
    });
})();
