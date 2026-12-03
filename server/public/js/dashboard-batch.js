/*
 * Issue 441 - the dashboard asked for its numbers with up to 22 separate AJAX calls, each one through
 * the whole middleware stack. Calls to the dashboard's own data endpoints that are issued within
 * a few milliseconds of each other now travel as ONE request to <prefix>/statistics/bundle, and
 * every caller still receives exactly its own response body. The widgets are untouched: this
 * hooks jQuery's transport ($.ajax / $.get) and window.fetch, and anything else - or any failure
 * of the bundle - goes straight to the server the way it always did.
 */
(function () {
    if (window.__dashBatch) { window.__dashBatch.installJq(window.jQuery); return; }

    var nativeFetch = window.fetch ? window.fetch.bind(window) : null;
    // <base>/statistics/..., and the data endpoints the installed features registered as dashboard cards (window.PANEL_BATCH.cards, printed by the
    // layout from the card registry: a card's uri is <base>-relative, like 'dashboard/<section>/<part>'). The base is the page's $statsBase
    // (admin | portal-a | admin/portal-a/stats): one segment or more, so it is captured, not assumed.
    var matcher = null;
    function esc(t) { return t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }
    function build() {
        var cards = (window.PANEL_BATCH && window.PANEL_BATCH.cards) || [];
        var own = cards.filter(function (c) { return typeof c === 'string' && c !== ''; }).map(esc);
        matcher = new RegExp('^/([^?#]+?)/(statistics/(?!bundle)[^?#]*' + (own.length ? '|(?:' + own.join('|') + ')' : '') + ')(\\?[^#]*)?$');
        return matcher;
    }
    var MATCH = {
        exec: function (p) { return (matcher || build()).exec(p); },
        test: function (p) { return (matcher || build()).test(p); }
    };
    var WINDOW_MS = 40;
    var queue = [];
    var timer = null;

    function localPath(url) {
        try {
            var a = new URL(url, window.location.href);
            return a.origin === window.location.origin ? a.pathname + a.search : null;
        } catch (e) { return null; }
    }

    // jQuery's cache-buster is not a parameter of the answer.
    function clean(path) {
        return path.replace(/([?&])_=[^&]*(&|$)/, function (m, lead, tail) { return tail ? lead : ''; });
    }

    function enqueue(path, done) {
        queue.push({path: clean(path), done: done});
        if (!timer) { timer = setTimeout(flush, WINDOW_MS); }
    }

    function flush() {
        timer = null;
        var batch = queue;
        queue = [];
        var groups = {};
        batch.forEach(function (item) {
            var prefix = MATCH.exec(item.path)[1];
            (groups[prefix] = groups[prefix] || []).push(item);
        });
        Object.keys(groups).forEach(function (prefix) { send(prefix, groups[prefix]); });
    }

    function direct(item) {
        nativeFetch(item.path, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}})
            .then(function (r) { return r.text().then(function (t) { item.done(r.status, t); }); })
            .catch(function () { item.done(0, ''); });
    }

    function send(prefix, items) {
        if (items.length === 1 || !nativeFetch) { items.forEach(direct); return; }
        var query = items.map(function (i) { return 'u[]=' + encodeURIComponent(i.path); }).join('&');
        nativeFetch(window.location.origin + '/' + prefix + '/statistics/bundle?' + query,
            {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}})
            .then(function (r) { if (!r.ok) { throw new Error('bundle ' + r.status); } return r.json(); })
            .then(function (data) {
                items.forEach(function (item, i) {
                    var part = (data.results || [])[i];
                    if (!part) { direct(item); return; }
                    item.done(part.status, part.body === null ? '' : JSON.stringify(part.body));
                });
            })
            .catch(function () { items.forEach(direct); });
    }

    function installJq($) {
        if (!$ || !$.ajaxTransport || $.__dashBatchInstalled) { return; }
        $.__dashBatchInstalled = true;
        $.ajaxTransport('+*', function (options) {
            if ((options.type || 'GET').toUpperCase() !== 'GET' || options.crossDomain) { return; }
            var path = localPath(options.url);
            if (!path || !MATCH.test(path)) { return; }
            var aborted = false;
            return {
                send: function (headers, complete) {
                    enqueue(path, function (status, text) {
                        if (aborted) { return; }
                        complete(status, status === 200 ? 'success' : 'error', {text: text}, 'Content-Type: application/json\r\n');
                    });
                },
                abort: function () { aborted = true; }
            };
        });
    }

    if (nativeFetch) {
        window.fetch = function (input, init) {
            try {
                var url = typeof input === 'string' ? input : (input && input.url);
                var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
                var path = method === 'GET' ? localPath(url) : null;
                if (path && MATCH.test(path)) {
                    return new Promise(function (resolve) {
                        enqueue(path, function (status, text) {
                            resolve(new Response(text, {status: status || 502, headers: {'Content-Type': 'application/json'}}));
                        });
                    });
                }
            } catch (e) { /* fall through to the real fetch */ }
            return nativeFetch(input, init);
        };
    }

    window.__dashBatch = {installJq: installJq, match: function (p) { return MATCH.test(p); }};
    installJq(window.jQuery);
})();
