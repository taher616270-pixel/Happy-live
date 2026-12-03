/*
 * The web player of the animated_media feature: SVGA in the panel. One file, bound once, loaded after the panel's own bundles.
 *
 *  - ensureSvga loads svga.min.js (120KB) on first use, not on every page; the library sits next to this file's feature assets
 *    (vendor/svgaplayerweb/svga.min.js, same URL a stored path already has).
 *  - initSvgaPlayers starts every `.svga-player` element the panel renders (grid columns, modals, Selectable pickers, pjax pages);
 *    each pjax visit used to stack another handler and observer (issue 452), so it is one copy that binds once.
 *  - the `svga` kind of window.panelAnimPlayer (public/js/panel-anim.js): a product picture that plays by itself while it is on screen.
 *  - the click preview of a product picture ([data-preview-svga]).
 */
(function (w, d) {
    'use strict';

    // another feature that carries this same player (an older medals or store copy) already binds the page: this file then leaves the players to it
    // (a second copy would stack a second observer on every box) and keeps the rest (the click preview and the upload preview).
    var playersBoundElsewhere = !!w.__svgaPanelPlayerBound;
    w.__svgaPanelPlayerBound = true;

    var script = d.currentScript;
    var libUrl = script && script.src ? new URL('../vendor/svgaplayerweb/svga.min.js', script.src).href : '/vendor/svgaplayerweb/svga.min.js';

    w.ensureSvga = function (done) {
        w.panelLoadScript('svga', libUrl, function () { return typeof w.SVGA !== 'undefined'; }, done);
    };

    // At most this many players run at once on a page: a grid of hundreds of animations draws only what is on screen, and a screenful of big ones
    // does not stall the browser. A box that is on screen beyond the limit waits and starts when another leaves.
    var MAX_RUNNING = 12;
    var running = [];
    var waiting = [];

    function drain() {
        while (running.length < MAX_RUNNING && waiting.length) {
            var next = waiting.shift();
            running.push(next);
            next.play();
        }
    }

    function request(job) {
        if (running.indexOf(job) !== -1 || waiting.indexOf(job) !== -1) return;
        waiting.push(job);
        drain();
        if (waiting.indexOf(job) !== -1) job.still();   // beyond the limit: the picture waits as a still, not as an empty box
    }

    function release(job) {
        var i = running.indexOf(job);
        if (i !== -1) {
            running.splice(i, 1);
            job.pause();
        } else if ((i = waiting.indexOf(job)) !== -1) {
            waiting.splice(i, 1);
        }
        drain();
    }

    w.__svgaRunning = function () { return running.length; };

    // this svga.min.js draws into a canvas (a div makes it call getContext on the div): the box gets one canvas of its own size, and the player and the parser are given that canvas
    function canvasOf(box) {
        var canvas = box.querySelector(':scope > canvas.svga-canvas');
        if (!canvas) {
            canvas = d.createElement('canvas');
            canvas.className = 'svga-canvas';
            canvas.style.cssText = 'display:block; width:100%; height:100%;';
            box.textContent = '';
            box.appendChild(canvas);
        }
        var ratio = w.devicePixelRatio || 1;
        canvas.width = Math.max(1, Math.round((box.clientWidth || 100) * ratio));
        canvas.height = Math.max(1, Math.round((box.clientHeight || 100) * ratio));

        return canvas;
    }

    /**
     * One box: loads its file the first time it is asked to play, plays while it holds a running slot, pauses when it gives it back.
     * `loops` 0 = for ever (a product picture), 100 = a preview that ends.
     */
    function makePlayer(box, url, loops) {
        var s = { canvas: null, player: null, item: null, loading: false, wanted: false, failed: false, dead: false };
        var job;

        function ensurePlayer() {
            if (!s.player) {
                s.canvas = canvasOf(box);
                s.player = new SVGA.Player(s.canvas);
                s.player.loops = loops;
                s.player.clearsAfterStop = false;
            }
        }

        // parses the file once; when the item is there it plays (this box holds a place) or shows its first frame (it waits)
        function load() {
            if (s.loading || s.item) return;
            s.loading = true;
            new SVGA.Parser(s.canvas).load(url(), function (item) {
                s.loading = false;
                if (s.dead) return;
                s.item = item;
                if (!s.wanted) return;
                s.player.setVideoItem(item);
                if (running.indexOf(job) !== -1) s.player.startAnimation(); else s.player.stepToFrame(0, false);
            }, function () {
                // a file that cannot be loaded gives its place back at once: the boxes behind it still get their turn, and it is not tried again
                s.loading = false;
                s.failed = true;
                release(job);
            });
        }

        function failed(error) {
            s.loading = false;
            s.failed = true;
            console.error('SVGA init error:', error.message);
            release(job);
        }

        job = {
            play: function () {
                if (s.dead || s.failed || !s.wanted) { release(job); return; }
                try {
                    ensurePlayer();
                    if (s.item) {
                        s.player.setVideoItem(s.item);
                        s.player.startAnimation();
                    } else {
                        load();
                    }
                } catch (error) {
                    failed(error);
                }
            },
            // a box beyond the limit: its poster when the stage has one, else its first frame, drawn without playing
            still: function () {
                if (s.dead || s.failed || !s.wanted) return;
                if (!s.player && box.querySelector(':scope > img.pnl-anim__poster')) return;
                try {
                    ensurePlayer();
                    if (s.item) {
                        s.player.setVideoItem(s.item);
                        s.player.stepToFrame(0, false);
                    } else {
                        load();
                    }
                } catch (error) {
                    failed(error);
                }
            },
            pause: function () {
                if (s.player && s.item) {
                    try { s.player.stopAnimation(); } catch (e) { /* not started */ }
                }
            },
        };

        return {
            show: function (visible) {
                if (s.dead) return;
                s.wanted = visible;
                if (visible) request(job); else release(job);
            },
            // the box left the page: its place goes back, its player is cleared, nothing it still waits for draws into it
            destroy: function () {
                if (s.dead) return;
                s.dead = true;
                s.wanted = false;
                release(job);
                if (s.player) {
                    try { s.player.clear(); } catch (e) { /* nothing drawn */ }
                }
                s.player = null;
            },
        };
    }

    // an element taken out of the page (a pjax visit, a closed modal): its observer stops, its player is cleared and its place is given back
    function destroyPlayersIn(node) {
        if (!node || node.nodeType !== 1) return;
        var found = [node];
        if (node.querySelectorAll) found = found.concat(Array.prototype.slice.call(node.querySelectorAll('.svga-player, [data-anim="svga"]')));
        found.forEach(function (el) {
            if (el.__svgaBox) {
                el.__svgaBox.destroy();
                el.__svgaBox = null;
                delete el.dataset.loaded;   // put back on the page, it is started again
            }
            if (el.__svga) {
                el.__svga.destroy();
                el.__svga = null;
            }
        });
    }

    function initSvgaPlayers(context) {
        if (playersBoundElsewhere) return;
        context = context || d;
        var pending = [];

        context.querySelectorAll('.svga-player').forEach(function (el) {
            if (el.dataset.loaded) return;
            if (!el || !el.id) return; // Skip if element is not valid

            el.dataset.loaded = true;
            pending.push(el);
        });

        // No player on the page, no 120KB svga.min.js either: it loads on first use.
        if (!pending.length) return;

        w.ensureSvga(function () {
            pending.forEach(function (el) {
                // a box loads its file only while it is on screen and stops when it leaves (a page with many animations does not load them all when it opens)
                var box = makePlayer(el, function () { return el.dataset.url; }, 100);
                var observer = null;
                if (typeof IntersectionObserver === 'undefined') {
                    box.show(true);
                } else {
                    observer = new IntersectionObserver(function (entries) {
                        entries.forEach(function (entry) { box.show(entry.isIntersecting); });
                    });
                    observer.observe(el);
                }
                el.__svgaBox = { destroy: function () { if (observer) observer.disconnect(); box.destroy(); } };
            });
        });
    }

    w.initSvgaPlayers = playersBoundElsewhere ? (w.initSvgaPlayers || function () {}) : initSvgaPlayers;

    if (!playersBoundElsewhere) {
        if (d.readyState !== 'loading') {
            initSvgaPlayers();
        } else {
            d.addEventListener('DOMContentLoaded', function () { initSvgaPlayers(); });
        }

        if (w.jQuery) {
            w.jQuery(d).on('shown.bs.modal pjax:complete', function () {
                initSvgaPlayers();
                // Run again shortly after to handle cases where modal content is inserted after shown
                setTimeout(function () { initSvgaPlayers(); }, 150);
            });
        }

        // Also watch for dynamically added `.svga-player` elements (covers Selectable/AJAX insertions)
        if (typeof MutationObserver !== 'undefined') {
            new MutationObserver(function (mutations) {
                mutations.forEach(function (m) {
                    if (m.removedNodes && m.removedNodes.length) m.removedNodes.forEach(destroyPlayersIn);
                    if (!m.addedNodes || m.addedNodes.length === 0) return;
                    m.addedNodes.forEach(function (node) {
                        try {
                            if (node.nodeType !== 1) return; // element
                            if (node.classList && node.classList.contains('svga-player')) {
                                initSvgaPlayers(node);
                            }
                            // also check descendants
                            if (node.querySelectorAll) {
                                var found = node.querySelectorAll('.svga-player');
                                if (found.length) initSvgaPlayers(node);
                            }
                        } catch (e) {
                            console.error('SVGA MutationObserver handler error:', e);
                        }
                    });
                });
            }).observe(d.body, { childList: true, subtree: true });
        }
    }

    // the `svga` kind of window.panelAnimPlayer: the panel says when a product picture is on screen (isPlaying), this plays it inside the same limit
    function startSvga(el, isPlaying) {
        var stage = el.querySelector('.pnl-anim__stage');
        if (!stage) return;
        w.ensureSvga(function () {
            if (!isPlaying()) return; // scrolled out while svga.min.js was loading
            if (!el.__svga) el.__svga = makePlayer(stage, function () { return el.getAttribute('data-src'); }, 0);
            el.__svga.show(true);
        });
    }

    function stopSvga(el) {
        if (el.__svga) el.__svga.show(false);
    }

    if (w.panelAnimPlayer && !playersBoundElsewhere) w.panelAnimPlayer('svga', { start: startSvga, stop: stopSvga });

    // click on a product picture: the SVGA at full size over a shade (the image preview of the panel is in public/js/panel-kit.js)
    d.addEventListener('click', function (e) {
        var svga = e.target.closest('[data-preview-svga]');
        if (!svga) return;
        e.preventDefault();
        var s = d.getElementById('admin-svga-preview');
        if (!s) {
            s = d.createElement('div');
            s.id = 'admin-svga-preview';
            s.style.cssText = 'display:none; position:fixed; z-index:100000; left:0; top:0; width:100%; height:100%; background:color-mix(in srgb, var(--shadow-ink) 80%, transparent); cursor:pointer;';
            d.body.appendChild(s);
        }
        if (!s.__bound) { s.__bound = true; s.addEventListener('click', function () { s.style.display = 'none'; s.textContent = ''; }); }
        s.textContent = '';
        var player = d.createElement('div');
        player.className = 'svga-player';
        player.id = 'admin-svga-preview-player';
        player.setAttribute('data-url', svga.getAttribute('data-preview-svga'));
        player.style.cssText = 'width:min(80vw,480px); height:min(80vh,480px); margin:10vh auto 0; direction:ltr;';
        s.appendChild(player);
        s.style.display = 'block';
        w.initSvgaPlayers(s);
    });

    // AnimatedMedia::preview($field): the preview of an upload field follows the file the admin picks (the format comes from the panel's detect endpoint)
    function drawPreview(box, kind, url, label) {
        var stage = box.querySelector('[data-am-stage]'), info = box.querySelector('[data-am-type]');
        if (!stage) return;
        stage.textContent = '';
        var el;
        if (kind === 'svga') {
            el = d.createElement('div');
            el.className = 'svga-player am-preview__svga';
            el.id = 'am-preview-' + Math.random().toString(36).slice(2, 10);
            el.setAttribute('data-url', url);
        } else if (kind === 'vap' || kind === 'alpha' || kind === 'mp4') {
            el = d.createElement('video');
            el.src = url;
            el.controls = el.loop = el.muted = el.autoplay = el.playsInline = true;
        } else if (kind === 'png' || kind === 'image' || kind === 'webp') {
            el = d.createElement('img');
            el.src = url;
            el.alt = '';
        } else {
            el = d.createElement('p');
            el.className = 'am-preview__na';
            el.textContent = box.getAttribute('data-am-unavailable') || '';
        }
        stage.appendChild(el);
        if (info) info.textContent = label ? (box.getAttribute('data-am-detected') || '') + ': ' + label : '';
        if (kind === 'svga') w.initSvgaPlayers(stage);
    }

    function bindPreviews(root) {
        (root || d).querySelectorAll('[data-am-preview]').forEach(function (box) {
            if (box.__amBound) return;
            box.__amBound = true;
            var input = d.querySelector('input[type="file"][name="' + box.getAttribute('data-am-preview') + '"]');
            if (!input) return;
            input.addEventListener('change', function () {
                var f = input.files && input.files[0];
                if (!f) return;
                var blob = URL.createObjectURL(f), fd = new FormData();
                fd.append('file', f);
                fd.append('_token', w.LA ? w.LA.token : '');
                fetch(box.getAttribute('data-am-endpoint'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) { return r.json(); })
                    .then(function (res) { drawPreview(box, res && res.type, blob, res && res.label); })
                    .catch(function () { drawPreview(box, null, blob, ''); });
            });
        });
    }

    w.initAnimatedMediaPreviews = bindPreviews;
    if (d.readyState !== 'loading') bindPreviews(); else d.addEventListener('DOMContentLoaded', function () { bindPreviews(); });
    if (w.jQuery) w.jQuery(d).on('pjax:complete', function () { bindPreviews(); });
})(window, document);
