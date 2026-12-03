/* The notification bell of every panel that has one (resources/views/panel/partials/notification-bell.blade.php; design: the panel kit v2,
   notifications/SPEC.md). The popover opens and closes as any kit .pnl-pop (public/js/panel-kit.js); this file fills it: the unread dot on the
   bell, the rows (fetched from the panel's list url when it opens), mark one / all as read, and a live row when a notification arrives (Firebase Web Push, or Pusher for a panel with a channel). What differs per
   panel is DATA on window.NOTIFICATIONS_API (urls, and realtime: channel, event, recipientId or null). Every text from the wire is set with
   textContent; nothing from the server or the wire is ever run as markup by this file. A live notification also plays one short sound (public/sounds/notify.wav, an
   <audio> the browser may only start after the first click or key press on the page, so the first gesture unlocks it) and shows a corner toast
   with its title that opens the notification. */
(function () {
    'use strict';
    var words = function (key) { return (window.adminI18n || {})[key] || ''; };

    document.addEventListener('DOMContentLoaded', function () {
        var api = window.NOTIFICATIONS_API;
        var root = document.getElementById('notificationsDropdown');
        if (!api || !root) return;
        var bell = root.querySelector('.pnl-hbtn');
        var dot = document.getElementById('notificationsCount');
        var list = document.getElementById('notificationsContent');
        var failed = document.getElementById('notificationsFailed');
        var foot = document.getElementById('notificationsFoot');
        var markAll = document.getElementById('markAllReadBtn');
        var more = root.querySelector('[data-bell-more]');
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        var unread = 0;

        window.NotificationBus = {
            emit: function (name, detail) { document.dispatchEvent(new CustomEvent(name, {detail: detail || {}})); },
            on: function (name, callback) { document.addEventListener(name, callback); }
        };

        function setUnread(count) {
            unread = Math.max(0, count | 0);
            dot.hidden = unread === 0;
            dot.textContent = unread > 99 ? '99+' : (unread ? String(unread) : '');
            bell.setAttribute('aria-label', unread ? String(bell.getAttribute('data-label-unread')).replace(':count', unread > 99 ? '99+' : unread) : bell.getAttribute('data-label'));
            window.NotificationBus.emit('notifications:count', {count: unread});
        }

        // The three-dots menu of the head: "Mark all as read" shows only while something is unread; "Show all" is always in the foot.
        function syncActions() {
            markAll.hidden = !list.querySelector('.pnl-notif__item.unread');
        }

        function closeMore() {
            if (!more) return;
            more.classList.remove('is-open');
            more.querySelector('[data-bell-more-btn]').setAttribute('aria-expanded', 'false');
        }

        function load() {
            failed.hidden = true; list.hidden = false; list.setAttribute('aria-busy', 'true');
            fetch(api.listUrl, {headers: {'Accept': 'text/html'}, credentials: 'same-origin'})
                .then(function (res) { if (!res.ok) throw res; return res.text(); })
                .then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    list.replaceChildren.apply(list, [].map.call(doc.body.children, function (n) { return document.importNode(n, true); }));
                    list.removeAttribute('aria-busy');
                    syncActions();
                })
                .catch(function () { list.hidden = true; failed.hidden = false; markAll.hidden = true; });
        }

        function markRow(row) {
            if (!row || !row.classList.contains('unread')) return;
            row.classList.remove('unread');
            setUnread(unread - 1);
            syncActions();
        }

        window.markAsRead = function (id) {
            return fetch(api.markAsReadUrl + '/' + encodeURIComponent(id), {method: 'POST', headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'}, credentials: 'same-origin'})
                .then(function (res) { return res.json(); });
        };

        root.querySelector('.pnl-pop').addEventListener('click', function (e) {
            if (e.target.closest('.pnl-hbtn') && !this.classList.contains('is-open')) load();   // the kit opens it after this click: fill it
            var moreBtn = e.target.closest('[data-bell-more-btn]');
            if (moreBtn) {
                var opening = !more.classList.contains('is-open');
                more.classList.toggle('is-open', opening);
                moreBtn.setAttribute('aria-expanded', opening ? 'true' : 'false');
                return;
            }
            if (e.target.closest('.pnl-menu')) closeMore();
            if (e.target.closest('[data-bell-retry]')) load();
            var row = e.target.closest('.pnl-notif__item[data-id]');
            if (row) markRow(row);
            // the panel's own row handler, named by the row (data-handler): called with the id and the url, never evaluated from markup
            var handler = row ? window[row.getAttribute('data-handler') || ''] : null;
            if (typeof handler === 'function') handler(row.getAttribute('data-id'), row.getAttribute('data-url') || '');
            var live = e.target.closest('.pnl-notif__item[data-preview-url]');
            var url = live ? live.getAttribute('data-preview-url') : '';
            if (live && api.showUrl) {   // a live row opens its own page, like a listed one
                var page = api.showUrl + '/' + encodeURIComponent(live.getAttribute('data-id'));
                if (typeof window.panelGo === 'function') window.panelGo(page); else window.location.href = page;
                return;
            }
            if (url && /^(https?:\/\/|\/(?!\/))/i.test(url)) window.open(url, '_blank', 'noopener');
        });
        list.addEventListener('keydown', function (e) {
            var row = e.target.closest('.pnl-notif__item[role=button]');
            if (row && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); row.click(); }
        });

        document.addEventListener('click', function (e) { if (more && !e.target.closest('[data-bell-more]')) closeMore(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeMore(); });

        markAll.addEventListener('click', function () {
            fetch(api.markReadUrl, {method: 'POST', headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'}, credentials: 'same-origin'})
                .then(function (res) { if (!res.ok) throw res; })
                .then(function () { list.querySelectorAll('.pnl-notif__item.unread').forEach(function (r) { r.classList.remove('unread'); }); setUnread(0); syncActions(); })
                .catch(function () { window.adminToast({type: 'error', message: words('mark_all_read_failed')}); });
        });

        // The sound: one <audio> made on the first gesture (browsers refuse to play before it), then played for every live notification.
        var chime = null;
        function unlock() {
            document.removeEventListener('pointerdown', unlock, true); document.removeEventListener('keydown', unlock, true);
            chime = new Audio(api.soundUrl || '');
            chime.preload = 'auto';
        }
        if (api.soundUrl) { document.addEventListener('pointerdown', unlock, true); document.addEventListener('keydown', unlock, true); }
        function ring() { if (chime) { chime.currentTime = 0; var p = chime.play(); if (p && p.catch) p.catch(function () {}); } }

        // A live notification (Firebase Web Push through the service worker, or a Pusher event for a panel that has a channel): a row built from
        // nodes at the top of the list, the dot on, the sound, the toast.
        function live(e) {
            if (Array.isArray(api.ignoreTypes) && e.type && api.ignoreTypes.indexOf(e.type) !== -1) return;
            var row = document.createElement('div');
            row.className = 'pnl-notif__item notification-item unread';
            row.setAttribute('role', 'button'); row.tabIndex = 0;
            row.setAttribute('data-id', String(e.id));
            if (e.preview_url) row.setAttribute('data-preview-url', String(e.preview_url));
            var ic = document.createElement('span'); ic.className = 'pnl-notif__ic'; ic.setAttribute('aria-hidden', 'true');
            var i = document.createElement('i'); i.className = 'fa fa-bell-o'; ic.appendChild(i);
            var txt = document.createElement('span'); txt.className = 'pnl-notif__txt';
            [['pnl-notif__title', e.title], ['pnl-notif__body', e.message], ['pnl-notif__time', words('just_now')]].forEach(function (part) {
                var s = document.createElement('span'); s.className = part[0]; s.textContent = part[1] == null ? '' : String(part[1]); txt.appendChild(s);
            });
            row.appendChild(ic); row.appendChild(txt);
            row.addEventListener('click', function () { window.markAsRead(e.id).catch(function () {}); });
            var empty = list.querySelector('[data-bell-empty]'); if (empty) empty.remove();
            list.insertBefore(row, list.firstChild);
            setUnread(unread + 1);
            syncActions();
            // a page in the background only moves its dot: the worker shows the system notification instead
            if (e.quiet) { window.NotificationBus.emit('notifications:new', {notification: e}); return; }
            ring();
            if (typeof window.adminToast === 'function') {
                window.adminToast({type: 'info', title: e.title == null ? '' : String(e.title), message: e.message == null ? '' : String(e.message), onClick: function () {
                    window.markAsRead(e.id).catch(function () {});
                    var page = (api.showUrl || '') + '/' + encodeURIComponent(e.id);
                    if (typeof window.panelGo === 'function') window.panelGo(page); else window.location.href = page;
                }});
            }
            window.NotificationBus.emit('notifications:new', {notification: e});
        }
        document.addEventListener('notifications:push', function (ev) { if (ev.detail) live(ev.detail); });

        if (typeof Pusher !== 'undefined' && window.PUSHER_CONFIG && window.PUSHER_CONFIG.key && api.realtime) {
            var realtime = api.realtime;
            var pusher = new Pusher(window.PUSHER_CONFIG.key, {cluster: window.PUSHER_CONFIG.options.cluster, forceTLS: window.PUSHER_CONFIG.options.useTLS,
                // the bell's channel is private: the panel's own session and CSRF token authorize it
                channelAuthorization: {endpoint: realtime.authEndpoint, transport: 'ajax', headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'}}});
            pusher.subscribe('private-' + realtime.channel).bind(realtime.event, function (e) {
                if (realtime.recipientId !== null && realtime.recipientId !== e.super_admin_id) return;
                if (Array.isArray(realtime.ignoreTypes) && e.type && realtime.ignoreTypes.indexOf(e.type) !== -1) return;
                live(e);
            });
        }

        fetch(api.countUrl, {credentials: 'same-origin'})
            .then(function (res) { return res.json(); })
            .then(function (data) { setUnread(data.count); })
            .catch(function () { setUnread(0); });
    });
})();
