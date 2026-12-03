/*
 * Plays every animated product picture the panel draws (GridImage::product, issue 754): video (mp4/webm) and any
 * kind a feature registered with window.panelAnimPlayer start by themselves, loop, and need no click. Images and animated webp/gif are plain <img>.
 *
 * A page can have 69 rows of them, so a player only exists while its box is on screen (IntersectionObserver):
 * it starts when it scrolls in, stops when it scrolls out, and at most MAX_ACTIVE run at once. The ones over the cap
 * wait in a queue and start as soon as another leaves the screen.
 *
 * A phone, a weak device (little memory, data saver, reduced motion) or a narrow screen plays nothing by itself (a grid of 20-40 animations
 * decoded at once froze phones, 2026-11-18): the picture stays still, one tap plays it, and only one plays at a time. A video is not
 * even downloaded before that tap. A weak desktop (4 cores or fewer) keeps autoplay with 2 at once.
 *
 * Markup: <span data-anim="video|<registered kind>" data-autoplay="1" data-src="URL">. Forms build the same
 * markup for a file the admin just picked and call window.initPanelAnims(container).
 *
 * A feature adds a kind with window.panelAnimPlayer(kind, { start: function (el, isPlaying) {}, stop: function (el) {} }):
 * isPlaying() is false once the element scrolled out, so a player that loads late can give up.
 */
(function (w, d) {
    'use strict';

    var nav = w.navigator || {};
    var mq = function (q) { return !!(w.matchMedia && w.matchMedia(q).matches); };
    var conn = nav.connection || {};
    // no autoplay: a phone-sized screen or touch-only device, little memory, data saver, reduced motion
    var TAP_ONLY = mq('(max-width: 820px)') || mq('(pointer: coarse) and (hover: none)') || mq('(prefers-reduced-motion: reduce)')
        || conn.saveData === true || (nav.deviceMemory > 0 && nav.deviceMemory <= 4);
    var WEAK = nav.hardwareConcurrency > 0 && nav.hardwareConcurrency <= 4;
    var MAX_ACTIVE = TAP_ONLY ? 1 : (WEAK ? 2 : 12);
    var active = [];   // elements currently playing
    var waiting = [];  // visible elements waiting for a free slot
    var observer = null;

    function remove(list, el) {
        var i = list.indexOf(el);
        if (i !== -1) list.splice(i, 1);
    }

    function startVideo(el) {
        var v = el.querySelector('video');
        if (!v) return;
        if (!v.getAttribute('src')) v.setAttribute('src', el.getAttribute('data-src'));
        v.muted = true;
        var p = v.play();
        if (p && p.catch) p.catch(function () { /* autoplay refused: the first frame stays */ });
    }

    function stopVideo(el) {
        var v = el.querySelector('video');
        if (!v) return;
        v.pause();
        if (TAP_ONLY && v.getAttribute('src')) { v.removeAttribute('src'); v.load(); }   // hand the decoder and the buffer back
    }

    var players = { video: { start: startVideo, stop: stopVideo } };

    function playing(el) {
        return active.indexOf(el) !== -1;
    }

    function start(el) {
        if (active.length >= MAX_ACTIVE) {
            if (waiting.indexOf(el) === -1) waiting.push(el);
            return;
        }
        if (active.indexOf(el) !== -1) return;
        active.push(el);
        el.classList.add('is-on');
        if (TAP_ONLY) el.setAttribute('aria-pressed', 'true');
        var player = players[el.getAttribute('data-anim')];
        if (player) player.start(el, function () { return playing(el); });
    }

    function stop(el) {
        remove(waiting, el);
        if (active.indexOf(el) === -1) return;
        remove(active, el);
        el.classList.remove('is-on');
        if (TAP_ONLY) el.setAttribute('aria-pressed', 'false');
        var player = players[el.getAttribute('data-anim')];
        if (player) player.stop(el);
        var next = waiting.shift();
        if (next) start(next);
    }

    // phone mode: a tap plays this one and stops whichever played before (the cap is 1)
    function tapPlay(el) {
        if (playing(el)) { stop(el); return; }
        while (active.length >= MAX_ACTIVE) stop(active[0]);
        start(el);
    }

    function onIntersect(entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) start(entry.target); else stop(entry.target);
        });
    }

    function initPanelAnims(context) {
        context = context || d;
        var list = context.querySelectorAll ? context.querySelectorAll('[data-anim][data-autoplay="1"]') : [];
        Array.prototype.forEach.call(list, function (el) {
            var kind = el.getAttribute('data-anim');
            if (el.__animBound || !players[kind]) return;
            el.__animBound = true;
            if (TAP_ONLY) {
                el.setAttribute('data-anim-tap', '1');
                el.setAttribute('role', 'button');
                el.setAttribute('tabindex', '0');
                el.setAttribute('aria-label', el.getAttribute('data-label') || el.getAttribute('title') || '');
                return;
            }
            if (typeof IntersectionObserver === 'undefined') {
                start(el);
                return;
            }
            if (!observer) observer = new IntersectionObserver(onIntersect, { rootMargin: '80px', threshold: 0.01 });
            observer.observe(el);
        });
    }

    w.initPanelAnims = initPanelAnims;

    w.panelAnimPlayer = function (kind, player) {
        players[kind] = player;
        initPanelAnims();
    };

    // the tap: an element that opens its own full-size preview (data-preview-*) keeps that, the others play in place
    d.addEventListener('click', function (e) {
        var el = e.target && e.target.closest ? e.target.closest('[data-anim-tap]') : null;
        if (!el || el.hasAttribute('data-preview-src') || el.hasAttribute('data-preview-svga')) return;
        e.preventDefault();
        tapPlay(el);
    });

    d.addEventListener('keydown', function (e) {
        var el = e.target && e.target.closest ? e.target.closest('[data-anim-tap]') : null;
        if (el && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            if (typeof el.click === 'function') el.click();
        }
    });

    w.panelAnimMode = TAP_ONLY ? 'tap' : (WEAK ? 'weak' : 'full');

    if (d.readyState !== 'loading') {
        initPanelAnims();
    } else {
        d.addEventListener('DOMContentLoaded', function () { initPanelAnims(); });
    }

    if (w.jQuery) {
        w.jQuery(d).on('shown.bs.modal pjax:complete', function () { initPanelAnims(); });
    }

    if (typeof MutationObserver !== 'undefined' && d.body) {
        new MutationObserver(function (mutations) {
            mutations.forEach(function (m) {
                Array.prototype.forEach.call(m.addedNodes || [], function (node) {
                    if (node.nodeType !== 1) return;
                    if (node.classList && node.hasAttribute('data-anim')) initPanelAnims(node.parentNode || d);
                    else if (node.querySelector && node.querySelector('[data-anim]')) initPanelAnims(node);
                });
            });
        }).observe(d.body, { childList: true, subtree: true });
    }
})(window, document);
