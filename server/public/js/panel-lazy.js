/*
 * Small shared helpers loaded in the head: panelReady, and panelLoadScript which loads a heavy third-party
 * script the first time something needs it, so the panel does not ship it on every page (issue 445). The feature that owns the
 * script knows its URL.
 *
 *   window.panelLoadScript('key', url, function () { return typeof window.Lib !== 'undefined'; }, function () { new Lib(...); });
 */
(function (w) {
    var pending = {};

    function load(key, src, isReady, done) {
        if (isReady()) {
            if (done) done();
            return;
        }

        var entry = pending[key];
        if (!entry) {
            entry = pending[key] = { callbacks: [] };

            var script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.onload = function () {
                var callbacks = entry.callbacks;
                entry.callbacks = [];
                callbacks.forEach(function (callback) { callback(); });
            };
            script.onerror = function () {
                // Let the next caller try again instead of failing for the whole page life.
                delete pending[key];
            };
            document.head.appendChild(script);
        }

        if (done) entry.callbacks.push(done);
    }

    /*
     * The panel's page scripts start with panelReady(fn) instead of $(fn) (issue 440 inventory).
     * jQuery 2.1.4 runs its ready list without a try/catch: one handler that throws cancels every
     * $(fn) registered after it, and with them laravel-admin's own pjax and sidebar setup.
     * A DOMContentLoaded listener never had that problem; panelReady keeps it that way. It also
     * runs at once when the document is already loaded, which is the pjax case.
     */
    w.panelReady = function (fn) {
        w.jQuery(function () {
            try {
                fn();
            } catch (e) {
                console.error(e);
            }
        });
    };

    /* GET a JSON answer of the panel (same-origin, as an XHR so the server answers JSON): panelJson(url, {q: 1}).then(fn). A failure rejects. */
    w.panelJson = function (url, params) {
        var query = params ? new URLSearchParams(params).toString() : '';
        var target = query ? url + (url.indexOf('?') === -1 ? '?' : '&') + query : url;

        return fetch(target, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) {
                if (!r.ok) { throw new Error('HTTP ' + r.status); }
                return r.json();
            });
    };

    /* Run fn once, when the panel leaves this page by pjax (stop a poll, forget a page flag). */
    w.panelOnLeave = function (fn) {
        w.jQuery(document).one('pjax:start', fn);
    };

    w.panelLoadScript = load;
})(window);
