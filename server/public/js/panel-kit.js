/* The one script of the panel UI kit (docs/PANEL-UI-KIT.md): menus (.pnl-pop), drawers (.pnl-drawer), pane tabs
   (.pnl-tab[data-pane]), the mobile filters toggle and the one toast (window.adminToast). Delegated on document, so it survives pjax page swaps. */
(function () {
  'use strict';
  // A menu that is closed leaves nothing of the place it was opened at: the flip upwards and the fixed position are taken back.
  function resetMenu(panel) {
    if (!panel) return;
    panel.style.translate = ''; panel.style.maxWidth = ''; panel.style.maxHeight = ''; panel.style.overflowY = '';
    panel.style.position = ''; panel.style.left = ''; panel.style.right = ''; panel.style.top = ''; panel.style.bottom = '';
    if (panel.getAttribute('data-flipped')) { panel.classList.remove('is-up'); panel.removeAttribute('data-flipped'); }
    panel.removeAttribute('data-fixed');
  }
  function closeMenus(except) {
    document.querySelectorAll('.pnl-pop.is-open, .pnl-notif__more.is-open').forEach(function (p) {
      if (p !== except) {
        p.classList.remove('is-open'); var b = p.querySelector('[aria-expanded]'); if (b) b.setAttribute('aria-expanded', 'false');
        p.querySelectorAll('.pnl-menu').forEach(resetMenu);
      }
    });
  }
  // The menu opens where there is room: above its trigger when the space below does not hold it (the last row of a table) and the space above is
  // larger; a menu taller than both gets the larger side and scrolls inside. A menu inside a box that clips (a table's scroller) is placed with
  // position:fixed from the trigger, so the box cannot cut it; it closes when the page or that box scrolls.
  function clipped(el) {
    for (var n = el.parentElement; n && n !== document.body; n = n.parentElement) {
      var o = getComputedStyle(n);
      if (/(auto|scroll|hidden|clip)/.test(o.overflowX + o.overflowY)) return true;
    }
    return false;
  }
  function placeMenu(pop, trigger, panel) {
    resetMenu(panel);
    var pad = 8, vh = document.documentElement.clientHeight, vw = document.documentElement.clientWidth, t = trigger.getBoundingClientRect();
    var up = panel.classList.contains('is-up'), h = panel.offsetHeight, below = vh - t.bottom - pad - 6, above = t.top - pad - 6;
    if (!up && h > below && above > below) { panel.classList.add('is-up'); panel.setAttribute('data-flipped', '1'); up = true; }
    var room = up ? above : below;
    if (h > room) { panel.style.maxHeight = Math.max(room, 120) + 'px'; panel.style.overflowY = 'auto'; }
    if (!clipped(pop)) return false;
    var w = panel.offsetWidth, rtl = getComputedStyle(pop).direction === 'rtl';
    var left = rtl ? t.left : t.right - w;
    left = Math.max(pad, Math.min(left, vw - w - pad));
    panel.style.position = 'fixed'; panel.style.right = 'auto'; panel.style.left = Math.round(left) + 'px';
    if (up) { panel.style.top = 'auto'; panel.style.bottom = Math.round(vh - t.top + 6) + 'px'; }
    else { panel.style.bottom = 'auto'; panel.style.top = Math.round(t.bottom + 6) + 'px'; }
    panel.setAttribute('data-fixed', '1');
    return true;
  }
  // Leaving the page by a link of a menu, going back to it from the cache, or a pjax swap: no menu stays open.
  ['pjax:start', 'pjax:end', 'pagehide', 'popstate'].forEach(function (name) {
    (name.indexOf('pjax') === 0 ? document : window).addEventListener(name, function () { closeMenus(null); });
  });
  window.addEventListener('pageshow', function (e) { if (e.persisted) closeMenus(null); });
  document.addEventListener('scroll', function (e) {
    if (document.querySelector('.pnl-menu[data-fixed]') && !(e.target.closest && e.target.closest('.pnl-menu'))) closeMenus(null);
  }, true);
  window.addEventListener('resize', function () { if (document.querySelector('.pnl-menu[data-fixed]')) closeMenus(null); });
  function openDrawer(id) {
    var d = document.getElementById(id); if (!d) return;
    d.hidden = false; d.classList.add('is-open'); document.body.style.overflow = 'hidden';
    var f = d.querySelector('input, select, textarea, button:not([data-drawer-close])'); if (f) f.focus();
  }
  function closeDrawer(d) { d.classList.remove('is-open'); d.hidden = true; document.body.style.overflow = ''; }
  document.addEventListener('click', function (e) {
    // a link of a menu goes to another page: the menu closes with the click (the link keeps going)
    var go = e.target.closest('.pnl-menu a[href], .pnl-notif a[href]');
    if (go && !/^(#|javascript:)/i.test(go.getAttribute('href') || '#') && !go.hasAttribute('data-modal') && !go.hasAttribute('data-drawer')) closeMenus(null);
    var t = e.target.closest('[data-drawer]');
    if (t) { e.preventDefault(); openDrawer(t.getAttribute('data-drawer')); return; }
    var c = e.target.closest('[data-drawer-close]');
    if (c) { var d = c.closest('.pnl-drawer'); if (d) closeDrawer(d); return; }
    var trigger = e.target.closest('.pnl-pop > button, .pnl-pop > a[aria-haspopup]');
    if (trigger) {
      e.preventDefault();
      var pop = trigger.parentElement; var open = !pop.classList.contains('is-open');
      closeMenus(pop); pop.classList.toggle('is-open', open); trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
      var panel = pop.querySelector('.pnl-menu');
      if (panel) { if (open) { if (!placeMenu(pop, trigger, panel) && window.panelKeepInsideScreen) window.panelKeepInsideScreen(panel); } else { resetMenu(panel); } }
      return;
    }
    // a table row that opens its record: <tr data-href="..."> (a grid sets it with $grid->rows()); links, buttons and fields in the row keep their own click
    var rowGo = e.target.closest('tr[data-href]');
    if (rowGo && !e.target.closest('a, button, input, select, textarea, label, [data-pop]') && !(window.getSelection && String(window.getSelection()))) {
      var href = rowGo.getAttribute('data-href');
      if (href && /^(\/(?!\/)|https?:\/\/)/i.test(href)) {
        if (window.jQuery && jQuery.pjax && jQuery('#pjax-container').length && href.charAt(0) === '/') { jQuery.pjax({url: href, container: '#pjax-container'}); } else { window.location.href = href; }
        return;
      }
    }
    var tab = e.target.closest('.pnl-tab[data-pane]');
    if (tab) {
      e.preventDefault();
      var strip = tab.closest('.pnl-tabs');
      strip.querySelectorAll('.pnl-tab').forEach(function (x) { x.classList.toggle('is-active', x === tab); x.setAttribute('aria-selected', x === tab ? 'true' : 'false'); });
      strip.querySelectorAll('.pnl-tab[data-pane]').forEach(function (x) { var pane = document.getElementById(x.getAttribute('data-pane')); if (pane) pane.hidden = x !== tab; });
      centreActiveTab(strip, true);
      if (tab.id) { try { history.replaceState(null, '', location.pathname + location.search + '#' + tab.getAttribute('data-pane')); } catch (err) {} }
      return;
    }
    // the Export menu's "selected rows": the grid's ticked rows go into the link
    var exp = e.target.closest('[data-export-selected]');
    if (exp) { e.preventDefault(); var rows = window.jQuery && jQuery.admin && jQuery.admin.grid ? jQuery.admin.grid.selected().join() : ''; if (rows) { location.href = exp.getAttribute('href').replace('__rows__', rows); } return; }
    // a Delete on a form (data-ajax-delete = the URL): the panel's confirm, then DELETE, then back to the list (data-list)
    var del = e.target.closest('[data-ajax-delete]');
    if (del) {
      e.preventDefault();
      window.adminConfirm({message: del.getAttribute('data-confirm-message'), tone: 'danger'}).then(function (yes) {
        if (!yes || !window.jQuery) return;
        jQuery.ajax({method: 'post', url: del.getAttribute('data-ajax-delete'), data: {_method: 'delete', _token: window.LA ? LA.token : ''}, success: function (data) {
          if (data && data.status === false) { window.adminToast({type: 'error', message: data.message}); return; }
          jQuery.pjax({container: '#pjax-container', url: del.getAttribute('data-list')});
          if (data && data.message) { window.adminToast({type: 'success', message: data.message}); }
        }});
      });
      return;
    }
    // steps (x-panel.steps with panes): Next / Back buttons and a click on a step that is done move between the panes of the same wizard
    var stepGo = e.target.closest('[data-steps-next],[data-steps-back],[data-steps] .pnl-steps__item.is-done');
    if (stepGo) {
      var wiz = stepGo.closest('.pnl-stepsform') || stepGo.closest('form') || document;
      var strip = wiz.querySelector('[data-steps]'); if (!strip) return;
      var items = [].slice.call(strip.querySelectorAll('.pnl-steps__item')); var at = items.findIndex(function (x) { return x.classList.contains('is-current'); });
      var to = stepGo.hasAttribute('data-steps-next') ? at + 1 : stepGo.hasAttribute('data-steps-back') ? at - 1 : items.indexOf(stepGo);
      if (to < 0 || to >= items.length) return;
      if (to > at) { var cur = document.getElementById(items[at].getAttribute('data-step-for')); var bad = cur && [].slice.call(cur.querySelectorAll('input,select,textarea')).find(function (f) { return !f.checkValidity(); }); if (bad) { bad.reportValidity(); return; } }
      e.preventDefault();
      items.forEach(function (x, i) {
        x.classList.toggle('is-current', i === to); x.classList.toggle('is-done', i < to);
        if (i === to) x.setAttribute('aria-current', 'step'); else x.removeAttribute('aria-current');
        var dot = x.querySelector('.pnl-steps__dot'); if (dot) dot.innerHTML = i < to ? '<i class="fa fa-check" aria-hidden="true"></i>' : String(i + 1);
        var pane = document.getElementById(x.getAttribute('data-step-for')); if (pane) pane.hidden = i !== to;
      });
      wiz.querySelectorAll('[data-steps-back]').forEach(function (b) { b.hidden = to === 0; });
      wiz.querySelectorAll('[data-steps-next]').forEach(function (b) { b.hidden = to === items.length - 1; });
      return;
    }
    var ft = e.target.closest('.pnl-filters-toggle');
    if (ft) { var filters = ft.parentElement.querySelector('.pnl-filters'); if (filters) filters.classList.toggle('is-open'); return; }
    if (!e.target.closest('.pnl-pop')) closeMenus(null);
  });
  // A select that applies itself (the pager's per-page): changing it submits its form.
  document.addEventListener('change', function (e) {
    var sel = e.target.closest && e.target.closest('select[data-autosubmit]');
    if (sel && sel.form) sel.form.submit();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    closeMenus(null);
    document.querySelectorAll('.pnl-drawer.is-open').forEach(closeDrawer);
  });
  // A tab strip wider than the page: open on its active tab and fade the edge(s) that hide tabs (the same cue as the app's tab strips).
  function fadeTabs(strip) {
    var r = strip.getBoundingClientRect(), tabs = strip.querySelectorAll('.pnl-tab');
    if (!tabs.length || strip.scrollWidth <= strip.clientWidth + 1) { strip.removeAttribute('data-fade-l'); strip.removeAttribute('data-fade-r'); return; }
    var minL = Infinity, maxR = -Infinity;
    tabs.forEach(function (t) { var b = t.getBoundingClientRect(); if (b.left < minL) minL = b.left; if (b.right > maxR) maxR = b.right; });
    if (minL < r.left - 1) strip.setAttribute('data-fade-l', ''); else strip.removeAttribute('data-fade-l');
    if (maxR > r.right + 1) strip.setAttribute('data-fade-r', ''); else strip.removeAttribute('data-fade-r');
  }
  function centreActiveTab(strip, smooth) {
    var t = strip.querySelector('.pnl-tab.is-active, .pnl-tab.active, .pnl-tab[aria-selected=true]');
    if (t && strip.scrollWidth > strip.clientWidth + 1) {
      var r = strip.getBoundingClientRect(), b = t.getBoundingClientRect();
      strip.scrollBy({left: (b.left + b.width / 2) - (r.left + r.width / 2), behavior: smooth ? 'smooth' : 'auto'});
    }
    fadeTabs(strip);
  }
  // The strip changed width (the window, the sidebar, a late font): only a hidden active tab is brought back, so a strip the user scrolled by hand stays put.
  function keepActiveInView(strip) {
    var t = strip.querySelector('.pnl-tab.is-active, .pnl-tab.active, .pnl-tab[aria-selected=true]');
    if (!t) { fadeTabs(strip); return; }
    var r = strip.getBoundingClientRect(), b = t.getBoundingClientRect();
    if (b.left < r.left - 1 || b.right > r.right + 1) centreActiveTab(strip, false); else fadeTabs(strip);
  }
  var tabsWatcher = window.ResizeObserver ? new ResizeObserver(function (list) { list.forEach(function (x) { keepActiveInView(x.target); }); }) : null;
  function fitAllTabs() {
    document.querySelectorAll('.pnl-tabs:not(.pnl-tabs--pill):not(.pnl-tabs--wrap)').forEach(function (s) {
      centreActiveTab(s, false);
      if (tabsWatcher && !s.hasAttribute('data-fit-watched')) { s.setAttribute('data-fit-watched', ''); tabsWatcher.observe(s); }
    });
  }
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitAllTabs);
  document.addEventListener('DOMContentLoaded', fitAllTabs);
  window.addEventListener('load', fitAllTabs);
  document.addEventListener('pjax:end', fitAllTabs);
  window.addEventListener('resize', function () { document.querySelectorAll('.pnl-tabs').forEach(fadeTabs); });
  document.addEventListener('scroll', function (e) { var s = e.target; if (s && s.classList && s.classList.contains('pnl-tabs')) fadeTabs(s); }, true);
  // A pane named in the hash opens on load (and after pjax).
  function openHashPane() {
    if (!location.hash) return;
    var tab = document.querySelector('.pnl-tab[data-pane="' + location.hash.slice(1).replace(/"/g, '') + '"]');
    if (tab && !tab.classList.contains('is-active')) tab.click();
  }
  document.addEventListener('DOMContentLoaded', openHashPane);
  document.addEventListener('pjax:end', openHashPane);

  // ---- Navigate by a select: select[data-navigate-param="<name>"] puts its value in ?<name>= of the current address (an empty value removes it), keeps every other
  // parameter, drops ?page= (the old page may not exist under the new filter) and loads the result - through pjax where the panel has it. ----
  /* navigateUrl:start - a pure function: (current href, parameter name, value) => the address to load */
  function navigateUrl(href, name, value) {
    var url = new URL(href, 'http://panel.invalid');
    if (value === '' || value === null || value === undefined) { url.searchParams.delete(name); } else { url.searchParams.set(name, value); }
    if (name !== 'page') { url.searchParams.delete('page'); }
    return url.pathname + url.search + url.hash;
  }
  /* navigateUrl:end */
  document.addEventListener('change', function (e) {
    var select = e.target.closest ? e.target.closest('select[data-navigate-param]') : null;
    if (!select) return;
    var target = navigateUrl(window.location.href, select.getAttribute('data-navigate-param'), select.value);
    if (window.jQuery && window.jQuery.pjax && window.jQuery('#pjax-container').length) { window.jQuery.pjax({url: target, container: '#pjax-container'}); } else { window.location.assign(target); }
  });

  // ---- Copy (x-panel.detail-list id, x-panel.code): any [data-copy="text"] (or [data-copy] inside a .pnl-codeblock, which copies its <pre>) puts the
  // text on the clipboard, says "Copied" for 2 seconds (aria-live) and, when the browser refuses, selects the text and asks for Ctrl+C.
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy]');
    if (!btn) return;
    e.preventDefault();
    var block = btn.closest('.pnl-codeblock');
    var source = block ? block.querySelector('pre') : null;
    var text = btn.getAttribute('data-copy') || (source ? source.textContent : '');
    var label = btn.querySelector('span');
    function done() {
      btn.classList.add('is-done');
      var was = label ? label.textContent : btn.getAttribute('aria-label');
      var said = word('copied', 'pnl-copied', '');
      if (label) label.textContent = said; else btn.setAttribute('aria-label', said);
      setTimeout(function () { btn.classList.remove('is-done'); if (label) label.textContent = was; else btn.setAttribute('aria-label', was); }, 2000);
    }
    function refused() {
      if (source) { var r = document.createRange(); r.selectNodeContents(source); var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(r); }
      window.adminToast({type: 'info', message: word('press_ctrl_c', 'pnl-press-ctrl-c', '')});
    }
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(text).then(done, refused); } else { refused(); }
  });

  // ---- Form fields of the kit. Words a field shows come from its own data-words (rendered in the panel language), never from this file.
  function words(el) { try { return JSON.parse(el.getAttribute('data-words') || '{}'); } catch (err) { return {}; } }

  // lang-tabs: a tab shows its language's textarea; the dot and the "n of N filled" count follow what is typed.
  function langCount(box) {
    var tabs = box.querySelectorAll('.pnl-lang__tab'), done = 0;
    box.querySelectorAll('.pnl-lang textarea').forEach(function (ta, i) {
      var has = ta.value.trim() !== ''; if (has) done++;
      if (tabs[i]) tabs[i].classList.toggle('is-done', has);
    });
    var out = box.querySelector('.pnl-lang__count');
    if (out) out.textContent = String(box.getAttribute('data-count') || '').replace(':done', done).replace(':total', tabs.length);
  }
  document.addEventListener('click', function (e) {
    var tab = e.target.closest('[data-lang-tabs] .pnl-lang__tab');
    if (!tab) return;
    var box = tab.closest('[data-lang-tabs]');
    box.querySelectorAll('.pnl-lang__tab').forEach(function (t) {
      var on = t === tab; t.setAttribute('aria-selected', on ? 'true' : 'false');
      var panel = document.getElementById(t.getAttribute('aria-controls')); if (panel) panel.hidden = !on;
    });
    var shown = document.getElementById(tab.getAttribute('aria-controls')); if (shown) shown.focus({preventScroll: true});
  });
  document.addEventListener('input', function (e) {
    var box = e.target.closest && e.target.closest('[data-lang-tabs]');
    if (box) langCount(box);
  });

  // color-field: the swatch, the hex, the presets and the preview are one value; the verdict says which text is readable on it (WCAG 4.5:1).
  function hexOf(v) {
    v = String(v || '').trim();
    var m = /^#?([0-9a-f])([0-9a-f])([0-9a-f])$/i.exec(v); if (m) return ('#' + m[1] + m[1] + m[2] + m[2] + m[3] + m[3]).toLowerCase();
    m = /^#?([0-9a-f]{6})$/i.exec(v); return m ? '#' + m[1].toLowerCase() : null;
  }
  // alpha fields (data-alpha): #AARRGGBB is also valid; returns {rgb:'#rrggbb', css:'#rrggbbaa'|'#rrggbb'} or null
  function argbOf(v) {
    var m = /^#?([0-9a-f]{2})([0-9a-f]{6})$/i.exec(String(v || '').trim());
    if (m) return { rgb: '#' + m[2].toLowerCase(), css: '#' + m[2].toLowerCase() + m[1].toLowerCase() };
    var h = hexOf(v); return h ? { rgb: h, css: h } : null;
  }
  function lum(hex) {
    return [1, 3, 5].map(function (i) { var c = parseInt(hex.substr(i, 2), 16) / 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); })
      .reduce(function (sum, c, i) { return sum + c * [0.2126, 0.7152, 0.0722][i]; }, 0);
  }
  function ratio(a, b) { var x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }
  function shown(r) { return Math.floor(r * 10) / 10; }   // the ratio is shown cut, never rounded up past the 4.5 it is judged on
  function paintAlpha(box, raw) {
    var a = argbOf(raw), input = box.querySelector('.pnl-color__hex'), bad = !a && raw.trim() !== '';
    input.classList.toggle('is-invalid', bad); box.classList.toggle('is-error', bad);
    box.querySelectorAll('.pnl-color__presets button').forEach(function (b) { var p = argbOf(b.getAttribute('data-color')); b.setAttribute('aria-pressed', a && p && p.css === a.css ? 'true' : 'false'); });
    if (!a) return;
    box.querySelector('.pnl-color__swatch').style.setProperty('--c', a.css);
    var strip = box.querySelector('.pnl-color__alpha'); if (strip) strip.style.setProperty('--c', a.css);
    var picker = box.querySelector('input[type=color]'); if (picker && picker.value !== a.rgb) picker.value = a.rgb;
  }
  function paintColor(box, raw) {
    if (box.hasAttribute('data-alpha')) return paintAlpha(box, raw);
    var w = words(box), hex = hexOf(raw), light = box.getAttribute('data-light'), dark = box.getAttribute('data-dark');
    var input = box.querySelector('.pnl-color__hex'), verdict = box.querySelector('.pnl-color__verdict');
    input.classList.toggle('is-invalid', !hex && raw.trim() !== '');
    box.classList.toggle('is-error', !hex && raw.trim() !== '');
    box.querySelectorAll('.pnl-color__presets button').forEach(function (b) { b.setAttribute('aria-pressed', hexOf(b.getAttribute('data-color')) === hex ? 'true' : 'false'); });
    if (hex) {
      box.querySelector('.pnl-color__swatch').style.setProperty('--c', hex);
      var picker = box.querySelector('input[type=color]'); if (picker && picker.value !== hex) picker.value = hex;
    }
    if (!verdict) return;   // contrast=false: a colour that carries no text has no verdict
    var badge = verdict.querySelector('.pnl-badge'), say = verdict.querySelector('span:last-child');
    if (!hex) { verdict.hidden = raw.trim() === ''; badge.hidden = true; say.textContent = w.invalid || ''; return; }
    var white = ratio(hex, light), ink = ratio(hex, dark);
    var on = white >= 4.5 ? light : (ink >= 4.5 ? dark : null);
    var tone = on === light ? 'success' : (on === dark ? 'warning' : 'danger');
    var preview = box.querySelector('.pnl-color__preview'); preview.style.setProperty('--c', hex); preview.style.setProperty('--on', on || light);
    badge.hidden = false; badge.className = 'pnl-badge pnl-badge--' + tone;
    badge.firstChild.textContent = shown(on === dark ? ink : (on ? white : Math.max(white, ink))) + ':1';
    say.textContent = on === light ? w.pass : (on === dark ? String(w.dark).replace(':ratio', shown(white)) : w.fail);
    verdict.hidden = false;
  }
  document.addEventListener('input', function (e) {
    var box = e.target.closest && e.target.closest('[data-color-field]');
    if (!box) return;
    if (e.target.type === 'color') {
      var field = box.querySelector('.pnl-color__hex'), keep = /^#?([0-9a-f]{2})[0-9a-f]{6}$/i.exec(field.value.trim());   // the picker has no alpha: the one typed stays
      field.value = (box.hasAttribute('data-alpha') && keep ? '#' + keep[1] + e.target.value.slice(1) : e.target.value).toUpperCase();
    }
    paintColor(box, box.querySelector('.pnl-color__hex').value);
  });
  document.addEventListener('click', function (e) {
    var preset = e.target.closest('[data-color-field] .pnl-color__presets button');
    if (!preset) return;
    var box = preset.closest('[data-color-field]');
    box.querySelector('.pnl-color__hex').value = String(preset.getAttribute('data-color')).toUpperCase();
    paintColor(box, preset.getAttribute('data-color'));
  });

  // file-field: drag over the zone, the chosen files listed (name, size) and checked against accept and the size limit before the upload.
  function fileAccepted(file, accept) {
    if (!accept) return true;
    return accept.split(',').some(function (rule) {
      rule = rule.trim().toLowerCase();
      if (!rule) return false;
      if (rule.charAt(0) === '.') return file.name.toLowerCase().slice(-rule.length) === rule;
      if (rule.slice(-2) === '/*') return (file.type || '').toLowerCase().indexOf(rule.slice(0, -1)) === 0;
      return (file.type || '').toLowerCase() === rule;
    });
  }
  function sizeOf(bytes) { return bytes >= 1048576 ? (Math.round(bytes / 104857.6) / 10) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB'; }
  // the compact zone (modals): one zone swaps between empty and the chosen file (preview, name, size, remove); the object URL is freed when it goes
  function compactFile(box, zone, input) {
    var w = words(box), max = parseInt(box.getAttribute('data-max') || '0', 10), file = (input.files || [])[0];
    var chosen = zone.querySelector('.pnl-up-chosen'), prev = zone.querySelector('[data-file-prev]'), live = box.querySelector('[data-file-live]');
    if (box._fileUrl) { URL.revokeObjectURL(box._fileUrl); box._fileUrl = null; }
    prev.textContent = '';
    if (!file) { zone.classList.remove('is-chosen', 'is-error'); zone.querySelector('.pnl-up-empty').hidden = false; chosen.hidden = true; input.setCustomValidity(''); if (live) live.textContent = ''; return; }
    var why = !fileAccepted(file, input.getAttribute('accept')) ? w.bad_type : (max && file.size > max ? w.too_big : '');
    var isImg = /^image\//.test(file.type || '');
    if (isImg && !why && window.URL && URL.createObjectURL) {
      box._fileUrl = URL.createObjectURL(file);
      var img = document.createElement('img'); img.alt = ''; img.src = box._fileUrl; prev.appendChild(img);
    } else {
      var ic = document.createElement('i'); ic.className = why ? 'fa fa-exclamation-triangle' : 'fa fa-file-o'; prev.appendChild(ic);
    }
    zone.querySelector('[data-file-name]').textContent = file.name;
    var sub = zone.querySelector('[data-file-sub]'); sub.textContent = '';
    if (why) { sub.textContent = why; sub.setAttribute('role', 'alert'); } else { sub.removeAttribute('role'); var b = document.createElement('bdi'); b.dir = 'ltr'; b.textContent = sizeOf(file.size); sub.appendChild(b); }
    zone.querySelector('.pnl-up-empty').hidden = true; chosen.hidden = false;
    zone.classList.add('is-chosen'); zone.classList.toggle('is-error', !!why);
    input.setCustomValidity(why || '');
    if (live) live.textContent = file.name + (why ? ', ' + why : ', ' + sizeOf(file.size));
  }
  function listFiles(box, input) {
    var cz = box.querySelector('.pnl-upload--compact');
    if (cz) { compactFile(box, cz, input); return; }
    var list = box.querySelector('[data-file-list]'), w = words(box), max = parseInt(box.getAttribute('data-max') || '0', 10), bad = false;
    list.textContent = '';
    [].forEach.call(input.files || [], function (file) {
      var why = !fileAccepted(file, input.getAttribute('accept')) ? w.bad_type : (max && file.size > max ? w.too_big : '');
      if (why) bad = true;
      var row = document.createElement('div'); row.className = 'pnl-file' + (why ? ' is-error' : '');
      var ic = document.createElement('span'); ic.className = 'pnl-file__ic'; ic.setAttribute('aria-hidden', 'true');
      if (!why && /^image\//.test(file.type || '') && window.URL && URL.createObjectURL) {
        var img = document.createElement('img'); img.alt = ''; img.src = URL.createObjectURL(file); img.onload = function () { URL.revokeObjectURL(img.src); }; ic.appendChild(img); ic.classList.add('has-img');
      } else {
        var ii = document.createElement('i'); ii.className = why ? 'fa fa-exclamation-triangle' : 'fa fa-file-o'; ic.appendChild(ii);
      }
      var txt = document.createElement('div');
      var nm = document.createElement('span'); nm.className = 'pnl-file__name'; nm.dir = 'ltr'; nm.textContent = file.name;
      var sub = document.createElement('span'); sub.className = 'pnl-file__sub'; sub.textContent = why || sizeOf(file.size);
      txt.appendChild(nm); txt.appendChild(sub);
      var clear = document.createElement('button'); clear.type = 'button'; clear.className = 'pnl-btn pnl-btn--ghost pnl-btn--icon pnl-btn--sm'; clear.setAttribute('data-file-clear', ''); clear.setAttribute('aria-label', w.remove || '');
      var cx = document.createElement('i'); cx.className = 'fa fa-times'; cx.setAttribute('aria-hidden', 'true'); clear.appendChild(cx);
      row.appendChild(ic); row.appendChild(txt); row.appendChild(clear);
      list.appendChild(row);
    });
    list.hidden = !list.children.length;
    box.querySelector('.pnl-upload').classList.toggle('is-error', bad);
    input.setCustomValidity(bad ? (w.too_big || '') : '');
  }
  document.addEventListener('change', function (e) {
    var box = e.target.closest && e.target.closest('[data-file-field]');
    if (box && e.target.type === 'file') listFiles(box, e.target);
  });
  // the remove button of a CHOSEN file (before saving): the field goes back to empty
  document.addEventListener('click', function (e) {
    var clear = e.target.closest && e.target.closest('[data-file-clear]');
    if (!clear) return;
    e.preventDefault();
    var box = clear.closest('[data-file-field]'), input = box && box.querySelector('input[type=file]');
    if (input) { input.value = ''; listFiles(box, input); }
  });
  ['dragenter', 'dragover'].forEach(function (type) {
    document.addEventListener(type, function (e) {
      var zone = e.target.closest && e.target.closest('[data-file-field] .pnl-upload');
      if (!zone) return;
      e.preventDefault(); zone.classList.add('is-drag');
    });
  });
  ['dragleave', 'drop'].forEach(function (type) {
    document.addEventListener(type, function (e) {
      var zone = e.target.closest && e.target.closest('[data-file-field] .pnl-upload');
      if (!zone) return;
      zone.classList.remove('is-drag');
      if (type !== 'drop') return;
      e.preventDefault();
      var input = zone.querySelector('input[type=file]');
      if (input && e.dataTransfer && e.dataTransfer.files.length) { input.files = e.dataTransfer.files; listFiles(zone.closest('[data-file-field]'), input); }
    });
  });
  // A current file's remove button: with data-file-delete it asks and sends that request (laravel-admin's own file delete) at once; otherwise it
  // marks the file for removal (a hidden input with its name) and the server deletes it on save. Either way the file leaves the field.
  document.addEventListener('click', function (e) {
    var rm = e.target.closest('[data-file-remove]');
    if (!rm) return;
    e.preventDefault();
    var holder = rm.closest('.pnl-thumb, .pnl-file');
    var del = rm.getAttribute('data-file-delete');
    if (!del) {
      var mark = document.createElement('input'); mark.type = 'hidden'; mark.name = rm.getAttribute('name'); mark.value = rm.value || '1';
      holder.parentNode.insertBefore(mark, holder); holder.hidden = true;
      return;
    }
    var req = JSON.parse(del);
    window.adminConfirm({message: word('confirm_remove_file', 'pnl-confirm-remove-file', ''), tone: 'danger'}).then(function (yes) {
      if (!yes) return;
      fetch(req.url, {method: 'POST', body: new URLSearchParams(req.data), headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, credentials: 'same-origin'})
        .then(function (r) { if (!r.ok) throw r; holder.hidden = true; })
        .catch(function () { window.adminToast({type: 'error', message: word('connection_error', 'pnl-connection-error', '')}); });
    });
  });

  // ---- The form engine (resources/views/vendor/admin/form*): the save bar knows when its form changed, says so, asks before the page is left,
  // and turns into "Saving…" on submit; after a failed save the first field with an error takes the focus; a stepper adds and takes away.
  function formOf(bar) { return bar.closest('form'); }
  function savebarSay(bar, text, cls) {
    var msg = bar.querySelector('.pnl-savebar__msg'); if (!msg) return;
    msg.textContent = '';
    var span = document.createElement('span'); span.className = cls; span.textContent = text; msg.appendChild(span);
  }
  function markDirty(e) {
    var form = e.target.form || (e.target.closest && e.target.closest('form'));
    var bar = form && form.querySelector('[data-savebar]');
    if (!bar || form.__dirty) return;
    form.__dirty = true;
    savebarSay(bar, bar.getAttribute('data-dirty'), 'pnl-savebar__dirty');
  }
  document.addEventListener('input', markDirty);
  document.addEventListener('change', markDirty);
  // Saving is not leaving: the moment a form is sent (the submit event, or a click on its save button - a script may send it without the event)
  // it is no longer "changed", whatever happens to the event afterwards (laravel-admin may send it with ajax / pjax and stop it).
  function markSaving(form) { if (form) { form.__dirty = false; form.__saving = true; } }
  document.addEventListener('submit', function (e) { markSaving(e.target); }, true);
  document.addEventListener('click', function (e) {
    var save = e.target.closest && e.target.closest('[data-savebar] button[type=submit], button[type=submit][form]');
    if (save) markSaving(save.form || save.closest('form'));
  }, true);
  document.addEventListener('submit', function (e) {
    var bar = e.target.querySelector && e.target.querySelector('[data-savebar]');
    if (!bar || e.defaultPrevented) return;
    savebarSay(bar, bar.getAttribute('data-saving'), 'pnl-savebar__saving');
    var btn = bar.querySelector('.pnl-split > .pnl-btn--primary'); if (btn) btn.classList.add('is-loading');
  });
  // Leaving a changed form asks with the kit's own dialog - never the browser's "Leave site?" box (the panel does not use window beforeunload).
  // Only a click on a link that leaves the page is asked about; the answer "leave" lets that same click through.
  function dirtyForm() {
    return [].find.call(document.querySelectorAll('form'), function (f) { return f.__dirty && !f.__saving && f.querySelector('[data-savebar]'); });
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || a.__leaveOk || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var href = a.getAttribute('href') || '';
    if (href === '' || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href) || a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-no-leave-check')) return;
    var form = dirtyForm(); if (!form) return;
    e.preventDefault(); e.stopImmediatePropagation();
    var bar = form.querySelector('[data-savebar]');
    window.adminConfirm({message: bar.getAttribute('data-leave'), tone: 'warning'}).then(function (yes) {
      if (!yes) return;
      form.__dirty = false;
      a.__leaveOk = true; a.click(); a.__leaveOk = false;
    });
  }, true);
  // A kit textarea grows with its text (about three lines to start). Browsers with CSS field-sizing do it themselves; the others get this.
  if (!(window.CSS && CSS.supports && CSS.supports('field-sizing', 'content'))) {
    document.addEventListener('input', function (e) {
      var ta = e.target;
      if (!ta.classList || !ta.classList.contains('pnl-textarea') || ta.classList.contains('pnl-textarea--fit') || ta.classList.contains('pnl-textarea--code')) return;
      ta.style.height = 'auto';
      ta.style.height = Math.min(ta.scrollHeight + 2, window.innerHeight * 0.4) + 'px';
    });
  }
  function focusFirstError() {
    var sum = document.querySelector('[data-errsum]'); if (!sum || sum.__focused) return;
    sum.__focused = true;
    var bad = document.querySelector('.pnl-field.is-error input:not([type=hidden]), .pnl-field.is-error select, .pnl-field.is-error textarea');
    if (bad) { var pane = bad.closest('[role=tabpanel][hidden]'); if (pane) { var t = document.querySelector('.pnl-tab[data-pane="' + pane.id + '"]'); if (t) t.click(); } bad.focus({preventScroll: false}); }
  }
  document.addEventListener('DOMContentLoaded', focusFirstError);
  document.addEventListener('pjax:end', focusFirstError);
  document.addEventListener('click', function (e) {
    var step = e.target.closest('.pnl-stepper [data-step]');
    if (!step) return;
    var input = step.parentNode.querySelector('input'); if (!input) return;
    var by = parseFloat(input.getAttribute('step')) || 1, v = (parseFloat(input.value) || 0) + by * parseFloat(step.getAttribute('data-step'));
    var min = input.getAttribute('min'), max = input.getAttribute('max');
    if (min !== null && min !== '' && v < parseFloat(min)) v = parseFloat(min);
    if (max !== null && max !== '' && v > parseFloat(max)) v = parseFloat(max);
    input.value = String(Math.round(v * 1e6) / 1e6);
    input.dispatchEvent(new Event('input', {bubbles: true})); input.dispatchEvent(new Event('change', {bubbles: true}));
  });
  // A kit switch of the form engine writes on / off into the hidden input that follows it; "all" checks every box of its group.
  document.addEventListener('change', function (e) {
    var sw = e.target.closest && e.target.closest('input[data-switch]');
    if (sw) { var hidden = sw.closest('.pnl-switch').nextElementSibling; if (hidden) { hidden.value = sw.checked ? 'on' : 'off'; } return; }
    var all = e.target.closest && e.target.closest('input[data-check-all]');
    if (all) all.closest('.pnl-choicegroups').querySelectorAll('input[type=checkbox]:not([data-check-all])').forEach(function (c) { c.checked = all.checked; });
  });
  // A record's delete button (the form's tools): asks, deletes through the resource (laravel-admin answers JSON), says the answer and goes back to the list.
  document.addEventListener('click', function (e) {
    var del = e.target.closest('[data-delete-url]');
    if (!del) return;
    e.preventDefault();
    window.adminConfirm({message: del.getAttribute('data-delete-confirm'), tone: 'danger', confirmText: del.getAttribute('data-delete-yes')}).then(function (yes) {
      if (!yes) return;
      var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || (window.LA && window.LA.token) || '';
      var body = new URLSearchParams({_method: 'delete', _token: token});
      fetch(del.getAttribute('data-delete-url'), {method: 'POST', body: body, headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, credentials: 'same-origin'})
        .then(function (r) { return r.json().catch(function () { return {status: r.ok}; }); })
        .then(function (data) {
          window.adminToast({type: data && data.status ? 'success' : 'error', message: (data && data.message) || ''});
          if (data && data.status) window.location.href = del.getAttribute('data-delete-then');
        }, function () { window.adminToast({type: 'error', message: word('connection_error', 'pnl-connection-error', '')}); });
    });
  });

  // A picker option with a picture (data-image on the <option>: a country's flag): the picture before the text, built as nodes so a name is never markup.
  window.panelOptionImage = function (option) {
    var src = option && option.element && option.element.getAttribute('data-image');
    if (!src || !window.jQuery) return option ? option.text : '';
    var row = document.createElement('span'); row.className = 'pnl-optimg';
    var img = document.createElement('img'); img.src = src; img.alt = ''; img.setAttribute('aria-hidden', 'true');
    row.appendChild(img); row.appendChild(document.createTextNode(option.text));
    return window.jQuery(row);
  };

  // A block that keeps itself current without a realtime server ([data-refresh="<url>"], every data-refresh-every seconds, 20 by default -
  // e.g. the open conversation of the support inbox): fetched again while the page is visible, nothing while it is hidden. The answer is
  // parsed as a document and its nodes replace the block's own; it is never set as a string.
  (function () {
    var last = {};
    setInterval(function () {
      if (document.hidden) return;
      document.querySelectorAll('[data-refresh]').forEach(function (box) {
        var url = box.getAttribute('data-refresh'), every = 1000 * (parseInt(box.getAttribute('data-refresh-every'), 10) || 20), now = Date.now();
        if (!url || (last[url] && now - last[url] < every)) return;
        if (!last[url]) { last[url] = now; return; }   // the page itself is the first answer
        last[url] = now;
        fetch(url, {headers: {'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
          .then(function (r) { if (!r.ok) throw r; return r.text(); })
          .then(function (html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            box.replaceChildren.apply(box, [].map.call(doc.body.childNodes, function (n) { return document.importNode(n, true); }));
          })
          .catch(function () {});
      });
    }, 5000);
  })();

  // A form that saves in place ([data-inline-save]: one row of a list): posted in the background, its answer said next to the button
  // ([data-inline-status]) in the tone of the result; without scripts it is a plain POST.
  document.addEventListener('submit', function (e) {
    var form = e.target.closest && e.target.closest('form[data-inline-save]');
    if (!form || e.defaultPrevented) return;
    e.preventDefault();
    var status = form.querySelector('[data-inline-status]');
    if (status) { status.textContent = '…'; status.className = 'pnl-inlinesave__status'; }
    fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
      .then(function (r) { return r.json().then(function (j) { return [r.ok, j]; }); })
      .then(function (res) { if (status) { status.textContent = (res[1] && res[1].message) || ''; status.classList.add(res[0] ? 'is-done' : 'is-error'); } })
      .catch(function () { if (status) { status.textContent = word('connection_error', 'pnl-connection-error', ''); status.classList.add('is-error'); } });
  });

  // A grid's column menu ([data-columns]): "All" checks every column, "Apply" keeps the choice in the URL (_columns_, none = the default set).
  document.addEventListener('click', function (e) {
    var box = e.target.closest('[data-columns]');
    if (!box) return;
    var boxes = box.querySelectorAll('.pnl-menu input[type=checkbox]');
    if (e.target.closest('[data-columns-all]')) { boxes.forEach(function (c) { c.checked = true; }); return; }
    if (!e.target.closest('[data-columns-apply]')) return;
    var chosen = [].filter.call(boxes, function (c) { return c.checked; }).map(function (c) { return c.value; });
    if (!chosen.length) return;
    var defaults = JSON.parse(box.getAttribute('data-defaults') || '[]');
    var url = new URL(window.location.href);
    if (chosen.slice().sort().join() === defaults.slice().sort().join()) url.searchParams.delete('_columns_'); else url.searchParams.set('_columns_', chosen.join());
    if (window.jQuery && window.jQuery.pjax && document.getElementById('pjax-container')) window.jQuery.pjax({container: '#pjax-container', url: url.toString()}); else window.location.href = url.toString();
  });

  // ---- The one toast of the panel: window.adminToast({type, message, title?, code?, timeout?, onClick? (the toast becomes a link)}). type success|error|warning|info (a string = info).
  // toastr (laravel-admin flash, every feature that still calls it) is routed here, so there is a single notice in a single place.
  var TOAST_ICON = {success: 'fa-check-circle', error: 'fa-times-circle', warning: 'fa-exclamation-triangle', info: 'fa-info-circle'};
  function toastHost() {
    var host = document.getElementById('pnl-toasts');
    if (!host) {
      host = document.createElement('div'); host.id = 'pnl-toasts'; host.className = 'pnl-toasts';
      host.setAttribute('aria-live', 'polite'); host.setAttribute('aria-atomic', 'false');
      document.body.appendChild(host);
    }
    return host;
  }
  window.adminToast = function (opts) {
    if (typeof opts === 'string') opts = {message: opts};
    opts = opts || {};
    var type = TOAST_ICON[opts.type] ? opts.type : 'info';
    var el = document.createElement('div');
    el.className = 'pnl-toast pnl-toast--' + type;
    el.setAttribute('role', type === 'error' || type === 'warning' ? 'alert' : 'status');
    var icon = document.createElement('i'); icon.className = 'fa ' + TOAST_ICON[type] + ' pnl-toast__icon'; icon.setAttribute('aria-hidden', 'true');
    var body = document.createElement('div'); body.className = 'pnl-toast__body';
    if (opts.title) { var t = document.createElement('strong'); t.textContent = String(opts.title); body.appendChild(t); }
    var m = document.createElement('span'); m.textContent = String(opts.message == null ? '' : opts.message); body.appendChild(m);
    var close = document.createElement('button'); close.type = 'button'; close.className = 'pnl-toast__close'; close.setAttribute('aria-label', (window.adminI18n && window.adminI18n.close) || ''); close.innerHTML = '&times;';
    el.appendChild(icon); el.appendChild(body); el.appendChild(close);
    var host = toastHost(); host.appendChild(el);
    while (host.children.length > 4) host.removeChild(host.firstChild);
    var timer = null;
    function remove() { clearTimeout(timer); el.classList.add('is-leaving'); setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 160); }
    function arm() { timer = setTimeout(remove, opts.timeout || (type === 'error' || type === 'warning' ? 7000 : 4500)); }
    close.addEventListener('click', function (e) { e.stopPropagation(); remove(); });
    if (typeof opts.onClick === 'function') {
      el.classList.add('is-link'); el.tabIndex = 0; el.setAttribute('role', 'link');
      el.addEventListener('click', function () { remove(); opts.onClick(); });
      el.addEventListener('keydown', function (e) { if (e.key === 'Enter') { remove(); opts.onClick(); } });
    }
    el.addEventListener('mouseenter', function () { clearTimeout(timer); });
    el.addEventListener('mouseleave', arm);
    arm();
    return el;
  };
  function routeToastr() {
    if (!window.toastr || window.toastr.__pnl) return;
    ['success', 'error', 'warning', 'info'].forEach(function (type) {
      window.toastr[type] = function (message, title) { return window.adminToast({type: type, message: message, title: title && typeof title === 'string' ? title : null}); };
    });
    window.toastr.__pnl = true;
  }
  routeToastr();
  document.addEventListener('DOMContentLoaded', routeToastr);
  document.addEventListener('pjax:end', routeToastr);

  // ---- Every Bootstrap dropdown (the account menu, the column selector, the filters, a feature's own) opens inside the screen in LTR and RTL:
  // after it is shown it is measured and, when it leaves the viewport on either side, translated back. No per-menu CSS has to know the direction.
  function keepInsideScreen(menu) {
    if (!menu) return;
    menu.style.translate = '';
    menu.style.maxWidth = '';
    var r = menu.getBoundingClientRect();
    if (!r.width) return;
    var vw = document.documentElement.clientWidth, pad = 8, dx = 0;
    if (r.width > vw - 2 * pad) { menu.style.maxWidth = (vw - 2 * pad) + 'px'; r = menu.getBoundingClientRect(); }
    if (r.left < pad) dx = pad - r.left;
    else if (r.right > vw - pad) dx = vw - pad - r.right;
    if (dx) menu.style.translate = Math.round(dx) + 'px 0';
  }
  if (window.jQuery) {
    window.jQuery(document).on('shown.bs.dropdown', function (e) { keepInsideScreen(e.target && e.target.querySelector('.dropdown-menu')); });
    window.jQuery(document).on('hidden.bs.dropdown', function (e) { var m = e.target && e.target.querySelector('.dropdown-menu'); if (m) { m.style.translate = ''; m.style.maxWidth = ''; } });
    window.addEventListener('resize', function () { var open = document.querySelector('.open > .dropdown-menu'); if (open) keepInsideScreen(open); });
  }
  window.panelKeepInsideScreen = keepInsideScreen;

  // ---- The panel's dialog and its confirm. <x-panel.modal> opens from any [data-modal="id"], closes from [data-modal-close], the scrim or Escape.
  // window.adminModal.open(id) / .close(id); window.adminConfirm({title, message, confirmText, cancelText, tone}) answers a Promise<boolean> and
  // replaces confirm()/swal() everywhere; [data-confirm="message"] on a link, a button or a form asks before it goes on.
  function modalOpen(id) {
    var m = document.getElementById(id); if (!m) return;
    m.hidden = false; m.classList.add('is-open'); document.body.style.overflow = 'hidden';
    var f = m.querySelector('[data-modal-focus], input:not([type=hidden]), select, textarea, .pnl-btn--primary, .pnl-btn--danger'); if (f) f.focus();
    m.dispatchEvent(new CustomEvent('pnl:modal-open', {bubbles: true}));
  }
  function modalClose(m) {
    if (!m) return;
    m.classList.remove('is-open'); m.hidden = true;
    if (!document.querySelector('.pnl-modal.is-open')) document.body.style.overflow = '';
    m.dispatchEvent(new CustomEvent('pnl:modal-close', {bubbles: true}));
  }
  window.adminModal = {
    open: modalOpen,
    close: function (id) { modalClose(document.getElementById(id)); }
  };
  function word(key, meta, fallback) {
    var i18n = window.adminI18n && window.adminI18n[key];
    if (i18n) return i18n;
    var m = document.querySelector('meta[name="' + meta + '"]');
    return (m && m.getAttribute('content')) || fallback;
  }
  var confirmHost = null;
  window.adminConfirm = function (opts) {
    opts = typeof opts === 'string' ? {message: opts} : (opts || {});
    return new Promise(function (resolve) {
      if (confirmHost && confirmHost.parentNode) confirmHost.parentNode.removeChild(confirmHost);
      var tone = opts.tone === 'danger' || opts.tone === 'warning' ? opts.tone : 'default';
      var icons = {danger: 'fa fa-trash', warning: 'fa fa-exclamation-triangle', 'default': 'fa fa-question'};
      var m = document.createElement('div');
      m.className = 'pnl-modal pnl-modal--confirm' + (tone !== 'default' ? ' pnl-modal--' + tone : '');
      m.id = 'pnl-confirm'; m.setAttribute('role', 'alertdialog'); m.setAttribute('aria-modal', 'true'); m.setAttribute('aria-labelledby', 'pnl-confirm-title');
      var scrim = document.createElement('div'); scrim.className = 'pnl-modal__scrim';
      var panel = document.createElement('div'); panel.className = 'pnl-modal__panel';
      var body = document.createElement('div'); body.className = 'pnl-modal__body';
      var ic = document.createElement('span'); ic.className = 'pnl-modal__ic'; ic.setAttribute('aria-hidden', 'true');
      var icon = document.createElement('i'); icon.className = icons[tone]; ic.appendChild(icon);
      var msg = document.createElement('div'); msg.className = 'pnl-modal__msg';
      var h = document.createElement('h3'); h.id = 'pnl-confirm-title'; h.textContent = String(opts.title || opts.message || '');
      msg.appendChild(h);
      if (opts.title && opts.message) { var pp = document.createElement('p'); pp.textContent = String(opts.message); msg.appendChild(pp); }
      body.appendChild(ic); body.appendChild(msg);
      var foot = document.createElement('div'); foot.className = 'pnl-modal__foot';
      var no = document.createElement('button'); no.type = 'button'; no.className = 'pnl-btn pnl-btn--secondary'; no.textContent = String(opts.cancelText || word('cancel', 'pnl-cancel', ''));
      var yes = document.createElement('button'); yes.type = 'button'; yes.className = 'pnl-btn ' + (tone === 'danger' ? 'pnl-btn--danger' : 'pnl-btn--primary'); yes.textContent = String(opts.confirmText || word('yes', 'pnl-yes', ''));
      foot.appendChild(yes); foot.appendChild(no);
      panel.appendChild(body); panel.appendChild(foot); m.appendChild(scrim); m.appendChild(panel);
      document.body.appendChild(m); confirmHost = m;
      function done(v) { document.removeEventListener('keydown', key, true); if (m.parentNode) m.parentNode.removeChild(m); if (!document.querySelector('.pnl-modal.is-open')) document.body.style.overflow = ''; resolve(v); }
      function key(e) { if (e.key === 'Escape') { e.stopPropagation(); done(false); } }
      no.addEventListener('click', function () { done(false); });
      yes.addEventListener('click', function () { done(true); });
      if (tone !== 'danger') scrim.addEventListener('click', function () { done(false); });
      document.addEventListener('keydown', key, true);
      m.classList.add('is-open'); document.body.style.overflow = 'hidden'; (tone === 'danger' ? no : yes).focus();
    });
  };
  document.addEventListener('click', function (e) {
    var open = e.target.closest('[data-modal]');
    if (open) { e.preventDefault(); modalOpen(open.getAttribute('data-modal')); return; }
    var close = e.target.closest('[data-modal-close]');
    if (close) { var host = close.closest('.pnl-modal'); if (close.classList.contains('pnl-modal__scrim') && host && host.hasAttribute('data-sticky')) return; modalClose(host); return; }
    var ask = e.target.closest('[data-confirm]');
    if (ask && ask.tagName !== 'FORM' && !ask.__confirmed) {
      e.preventDefault(); e.stopImmediatePropagation();
      window.adminConfirm({message: ask.getAttribute('data-confirm'), tone: ask.getAttribute('data-confirm-tone') || 'default'}).then(function (yes) {
        if (!yes) return;
        ask.__confirmed = true;
        if (ask.tagName === 'A' && ask.href) {
          if (ask.target && ask.target !== '_self') { window.open(ask.href, ask.target); } else { window.location.href = ask.href; }
        } else { ask.click(); }
        setTimeout(function () { ask.__confirmed = false; }, 0);
      });
    }
  }, true);
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || !form.hasAttribute || form.__confirmed) return;
    var ask = form.hasAttribute('data-confirm') ? form.getAttribute('data-confirm') : (typeof form.__confirmMessage === 'function' ? form.__confirmMessage() : '');
    if (!ask) return;
    e.preventDefault(); e.stopImmediatePropagation();
    var by = e.submitter || null;
    window.adminConfirm({message: ask, tone: form.getAttribute('data-confirm-tone') || 'default'}).then(function (yes) {
      if (!yes) return;
      form.__confirmed = true;
      if (form.requestSubmit) { form.requestSubmit(by || undefined); } else { form.submit(); }
      setTimeout(function () { form.__confirmed = false; }, 0);
    });
  }, true);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') document.querySelectorAll('.pnl-modal.is-open').forEach(modalClose);
    if (e.key === 'Tab') {
      var dlg = document.querySelector('.pnl-modal.is-open'); if (!dlg) return;
      var items = [].filter.call(dlg.querySelectorAll('a[href], button:not([disabled]), input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'), function (n) { return n.offsetParent !== null; });
      if (!items.length) { e.preventDefault(); return; }
      var first = items[0], last = items[items.length - 1];
      if (!dlg.contains(document.activeElement)) { e.preventDefault(); first.focus(); }
      else if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });
})();

/* ---- The save indicator (window.panelSaveState(el, state, text)): the small "Saving... / Saved / Could not save" line of a page that saves at every change (the board,
   the tree). "saved" fades after two seconds; the others stay until the next state. ---- */
(function () {
  'use strict';
  var ICONS = {saving: 'fa-spinner fa-spin', saved: 'fa-check', failed: 'fa-exclamation-circle'};
  window.panelSaveState = function (el, state, text) {
    if (!el) return;
    clearTimeout(el._timer);
    el.setAttribute('data-state', state);
    el.textContent = '';
    var i = document.createElement('i'); i.className = 'fa ' + ICONS[state]; i.setAttribute('aria-hidden', 'true');
    var t = document.createElement('span'); t.textContent = String(text || '');
    el.appendChild(i); el.appendChild(t);
    el.hidden = false;
    el.classList.add('is-visible');
    if (state === 'saved') el._timer = setTimeout(function () { el.classList.remove('is-visible'); }, 2000);
  };
})();

/* ---- The board (<x-panel.board>): a page of statistics the signed-in administrator arranges card by card. "Customize" turns on the tools: every card (a stat tile, a
   chart, a list, a table - the elements of a [data-board] page) has a small pill on its top edge with a drag handle and an eye (nothing on the card is covered), and so has
   every section (.pnl-dsec[data-key]). A card goes anywhere: before or after another card, or into any container of the board. A hidden card (or section) is not drawn; the
   tray in the bar lists it, to bring it back with one click. A card is known by its data-card, else its id (or the id of its canvas), else its place; a container (a
   .pnl-statgrid / .pnl-grid, or the section body) by "<section key>/<n>". Every change is kept at once, for him alone, at data-save-url as
   {order, hidden, cards: {container: [card keys]}, hidden_cards: [card keys]}; the "Saved" line says so, and when the save fails the board goes back to the last saved
   arrangement. The saved arrangement (data-layout) is applied when the page opens. Words come from the board's data-words (rendered in the panel language). ---- */
(function () {
  'use strict';
  var SEL_CONTAINER = '.pnl-statgrid, .pnl-stats, .pnl-grid';
  var SEL_CARD = ':scope > .pnl-stat, :scope > .pnl-card, :scope > [data-card]';

  function board(el) { return el.closest('[data-board]'); }
  function sections(root) { return [].slice.call(root.querySelectorAll(':scope > .pnl-dsec')); }
  function words(root) { try { return JSON.parse(root.getAttribute('data-words') || '{}'); } catch (e) { return {}; } }

  // the containers of a section, in document order: its body first, then every grid inside it
  function containers(section) {
    var body = section.querySelector(':scope > .pnl-dsec__body') || section;
    return [body].concat([].slice.call(body.querySelectorAll('.pnl-dsec__stack, ' + SEL_CONTAINER)));
  }
  function cardsOf(container) { return [].slice.call(container.querySelectorAll(SEL_CARD)); }
  function keyOf(card, fallback) {
    if (card.dataset.cardKey) return card.dataset.cardKey;
    var canvas = card.querySelector('canvas[id]');
    var key = card.getAttribute('data-card') || card.id || (canvas ? canvas.id : '') || fallback;
    card.dataset.cardKey = key;
    return key;
  }
  function titleOf(card) {
    var t = card.querySelector('[data-card-title], .pnl-stat__label, .pnl-card__title, h3, h4');
    return ((t && t.textContent) || '').trim() || card.dataset.cardKey || '';
  }

  // name every container and card once, before anything moves
  function index(root) {
    var map = {containers: {}, cards: {}};
    sections(root).forEach(function (section) {
      containers(section).forEach(function (container, i) {
        var ckey = section.getAttribute('data-key') + '/' + i;
        container.dataset.boardContainer = ckey;
        map.containers[ckey] = container;
        cardsOf(container).forEach(function (card, n) {
          card.classList.add('pnl-bcard');
          map.cards[keyOf(card, ckey + ':' + n)] = card;
        });
      });
    });
    return map;
  }

  // puts the cards where the layout says ({cards: {container: [keys]}, hidden_cards: [keys]}) and shows or hides each one
  function apply(root, map, layout) {
    var placed = layout.cards || {};
    Object.keys(placed).forEach(function (ckey) {
      var container = map.containers[ckey];
      if (!container) return;
      var rest = cardsOf(container).filter(function (c) { return (placed[ckey] || []).indexOf(c.dataset.cardKey) === -1; });
      (placed[ckey] || []).forEach(function (key) {
        var card = map.cards[key];
        if (card) container.appendChild(card);
      });
      rest.forEach(function (c) { container.appendChild(c); });
    });
    var hidden = layout.hidden_cards || [];
    Object.keys(map.cards).forEach(function (key) { map.cards[key].classList.toggle('is-card-hidden', hidden.indexOf(key) !== -1); });
  }

  function payload(root) {
    var list = sections(root);
    var cards = {};
    var hiddenCards = [];
    list.forEach(function (section) {
      containers(section).forEach(function (container) {
        cards[container.dataset.boardContainer] = cardsOf(container).map(function (c) { return c.dataset.cardKey; });
      });
    });
    root.querySelectorAll('.pnl-bcard.is-card-hidden').forEach(function (c) { hiddenCards.push(c.dataset.cardKey); });
    return {
      order: list.map(function (s) { return s.getAttribute('data-key'); }),
      hidden: list.filter(function (s) { return s.classList.contains('is-hidden'); }).map(function (s) { return s.getAttribute('data-key'); }),
      cards: cards,
      hidden_cards: hiddenCards
    };
  }

  // the board as the last saved arrangement says
  function restore(root, snap) {
    snap.order.forEach(function (key) {
      var s = root.querySelector(':scope > .pnl-dsec[data-key="' + key + '"]');
      if (s) root.appendChild(s);
    });
    sections(root).forEach(function (s) { s.classList.toggle('is-hidden', snap.hidden.indexOf(s.getAttribute('data-key')) !== -1); });
    apply(root, root._board, snap);
    tray(root);
  }

  // the hidden sections and cards, as buttons that bring them back
  function tray(root) {
    var box = root.querySelector('[data-board-tray]');
    if (!box) return;
    var list = box.querySelector('[data-board-tray-list]');
    list.textContent = '';
    var n = 0;
    function chip(attr, key, text) {
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'pnl-chip'; b.setAttribute(attr, key);
      var i = document.createElement('i'); i.className = 'fa fa-eye'; i.setAttribute('aria-hidden', 'true');
      var t = document.createElement('span'); t.textContent = text;
      b.title = words(root).show || '';
      b.appendChild(i); b.appendChild(t); list.appendChild(b); n++;
    }
    sections(root).filter(function (s) { return s.classList.contains('is-hidden'); }).forEach(function (s) {
      var title = s.querySelector('.pnl-dsec__title');
      chip('data-tray-section', s.getAttribute('data-key'), (title ? title.textContent : s.getAttribute('data-key')).trim());
    });
    root.querySelectorAll('.pnl-bcard.is-card-hidden').forEach(function (c) { chip('data-tray-card', c.dataset.cardKey, titleOf(c)); });
    box.classList.toggle('has-items', n > 0);
  }

  // one request after another, so two quick changes never arrive out of order; a failure puts the board back
  function save(root, opts) {
    opts = opts || {};
    var w = words(root);
    var state = root.querySelector('[data-board-state]');
    var body = opts.body || payload(root);
    var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || (window.LA && window.LA.token) || '';
    root._queue = (root._queue || Promise.resolve()).then(function () {
      window.panelSaveState(state, 'saving', w.saving);
      return fetch(root.getAttribute('data-save-url'), {
        method: 'POST', credentials: 'same-origin', body: JSON.stringify(body),
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token}
      });
    }).then(function (r) {
      if (!r.ok) throw new Error(String(r.status));
      return r.json();
    }).then(function () {
      root._saved = body;
      window.panelSaveState(state, 'saved', w.saved);
      if (opts.reload) { if (window.$ && $.pjax && $('#pjax-container').length) { $.pjax.reload('#pjax-container'); } else { location.reload(); } }
    }).catch(function () {
      if (root._saved && !opts.reload) restore(root, root._saved);
      window.panelSaveState(state, 'failed', w.failed);
      window.adminToast({type: 'error', message: w.failed || ''});
    });
  }

  // the tools of a card, put in once, shown only while the board is being customized
  function addTools(root) {
    var w = words(root);
    function button(attr, icon, label) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'pnl-btn pnl-btn--ghost pnl-btn--icon pnl-btn--sm';
      b.setAttribute(attr, '');
      b.setAttribute('aria-label', label || '');
      b.title = label || '';
      var i = document.createElement('i');
      i.className = 'fa ' + icon;
      i.setAttribute('aria-hidden', 'true');
      b.appendChild(i);
      return b;
    }
    root.querySelectorAll('.pnl-bcard').forEach(function (card) {
      if (card.querySelector(':scope > .pnl-ctools')) return;
      var tools = document.createElement('div');
      tools.className = 'pnl-ctools';
      tools.append(button('data-card-handle', 'fa-arrows', w.drag), button('data-card-toggle', 'fa-eye-slash', w.hide));
      card.appendChild(tools);
    });
  }

  function init() {
    document.querySelectorAll('[data-board]').forEach(function (root) {
      if (root._board) return;
      root._board = index(root);
      var layout = {};
      try { layout = JSON.parse(root.getAttribute('data-layout') || '{}'); } catch (e) {}
      apply(root, root._board, layout);
      root._saved = payload(root);
      tray(root);
    });
  }
  document.addEventListener('DOMContentLoaded', init);
  if (window.jQuery) { window.jQuery(document).on('pjax:end', init); }
  init();

  // ---- Install as an app (PWA): [data-install-banner] (x-panel.install-banner). Registers the service worker (data-sw, data-scope: it caches nothing), and shows the banner only
  // outside the installed app and on the schedule below, counted from the day this browser first saw it: with an Install button where the browser offers one
  // (beforeinstallprompt), with the Share / Add to Home Screen line on an iPhone or iPad Safari, which has none. ----
  (function () {
    var FIRST = 'pnl-install-first', LAST = 'pnl-install-last', DAY = 86400000;
    var banner = null, offered = null;
    /* installDue:start - a pure function of the day number (1 = the day it first showed) and the day it last showed (0 = never): days 1-5 every visit, days 6-15 once a day, after day 15 once every 5 days */
    function installDue(day, lastDay) {
      if (day <= 5) return true;
      if (day <= 15) return lastDay < day;
      return lastDay === 0 || day - lastDay >= 5;
    }
    /* installDue:end */
    function standalone() { return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true; }
    function due() {
      var first = 0, last = 0;
      try { first = parseInt(window.localStorage.getItem(FIRST), 10) || 0; last = parseInt(window.localStorage.getItem(LAST), 10) || 0; } catch (e) {}
      var now = Date.now();
      if (!first) first = now;
      var day = Math.floor((now - first) / DAY) + 1, lastDay = last ? Math.floor((last - first) / DAY) + 1 : 0;
      if (!installDue(day, lastDay)) return false;
      try { window.localStorage.setItem(FIRST, String(first)); window.localStorage.setItem(LAST, String(now)); } catch (e) {}
      return true;
    }
    function refuse() { banner.hidden = true; }
    function ios() {
      var ua = window.navigator.userAgent || '';
      var device = /iPad|iPhone|iPod/.test(ua) || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);
      return device && /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
    }
    function show(kind) {
      if (!banner || standalone() || !due()) return;
      banner.querySelector('[data-install-android]').hidden = kind !== 'prompt';
      banner.querySelector('[data-install-ios]').hidden = kind !== 'ios';
      banner.querySelector('[data-install-go]').hidden = kind !== 'prompt';
      banner.hidden = false;
    }
    function init() {
      banner = document.querySelector('[data-install-banner]');
      if (!banner) return;
      var sw = banner.getAttribute('data-sw');
      if (sw && 'serviceWorker' in window.navigator) {
        window.navigator.serviceWorker.register(sw, {scope: banner.getAttribute('data-scope') || '/'}).catch(function () {});
      }
      if (ios()) show('ios');
    }
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      offered = e;
      if (!banner) banner = document.querySelector('[data-install-banner]');
      show('prompt');
    });
    window.addEventListener('appinstalled', function () { if (banner) banner.hidden = true; offered = null; });
    document.addEventListener('click', function (e) {
      var go = e.target.closest('[data-install-go]');
      if (go && offered) {
        var asked = offered; offered = null; banner.hidden = true;
        asked.prompt();
        asked.userChoice.then(function (choice) { if (choice && choice.outcome !== 'accepted') { refuse(); } }).catch(function () {});
        return;
      }
      if (e.target.closest('[data-install-close]')) { refuse(); }
    });
    if (document.readyState !== 'loading') { init(); } else { document.addEventListener('DOMContentLoaded', init); }
  })();

  // ---- Full screen: [data-fullscreen-toggle] (the header's button) shows only where the browser can do it (an iPhone's Safari cannot), swaps its icon and its tooltip
  // (data-title-enter / data-title-exit, already translated) with the state, and follows the Esc key too. ----
  (function () {
    var doc = document, root = doc.documentElement;
    var can = !!(doc.fullscreenEnabled || doc.webkitFullscreenEnabled) && !!(root.requestFullscreen || root.webkitRequestFullscreen);
    function isOn() { return !!(doc.fullscreenElement || doc.webkitFullscreenElement); }
    function sync() {
      doc.querySelectorAll('[data-fullscreen-toggle]').forEach(function (btn) {
        var on = isOn();
        btn.classList.toggle('is-fullscreen', on);
        var text = btn.getAttribute(on ? 'data-title-exit' : 'data-title-enter') || '';
        btn.title = text; btn.setAttribute('aria-label', text); btn.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    }
    function init() {
      doc.querySelectorAll('[data-fullscreen-toggle]').forEach(function (btn) {
        var item = btn.closest('li');
        if (item) item.hidden = !can;
      });
      sync();
    }
    doc.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-fullscreen-toggle]');
      if (!btn || !can) return;
      e.preventDefault();
      if (isOn()) { (doc.exitFullscreen || doc.webkitExitFullscreen).call(doc); }
      else { var asked = (root.requestFullscreen || root.webkitRequestFullscreen).call(root); if (asked && asked.catch) asked.catch(function () {}); }
    });
    doc.addEventListener('fullscreenchange', sync);
    doc.addEventListener('webkitfullscreenchange', sync);
    if (doc.readyState !== 'loading') { init(); } else { doc.addEventListener('DOMContentLoaded', init); }
  })();

  // while the board is being customized a card is only arranged: its own link (a stat card is one) must not open, and a tool button inside it is never a link click
  document.addEventListener('click', function (e) {
    var inCard = e.target.closest('.pnl-bcard');
    if (inCard && inCard.closest('[data-board].is-editing')) { e.preventDefault(); }
  }, true);

  document.addEventListener('click', function (e) {
    var edit = e.target.closest('[data-dash-edit]');
    if (edit) {
      var root = board(edit) || document.querySelector('[data-board]');
      var on = !root.classList.contains('is-editing');
      root.classList.toggle('is-editing', on);
      edit.setAttribute('aria-pressed', on ? 'true' : 'false');
      var label = edit.querySelector('span'); var w0 = words(root);
      if (label && w0.customize) { label.textContent = on ? w0.done : w0.customize; }
      if (on) { addTools(root); }
      return;
    }
    var reset = e.target.closest('[data-board-reset]');
    if (reset) {
      var host0 = board(reset); var w1 = words(host0);
      window.adminConfirm({title: w1.reset_title, message: w1.reset_message, confirmText: w1.reset_confirm, tone: 'warning'}).then(function (yes) {
        if (yes) save(host0, {body: {order: [], hidden: [], cards: {}, hidden_cards: []}, reload: true});
      });
      return;
    }

    var back = e.target.closest('[data-tray-card], [data-tray-section]');
    if (back) {
      var rootB = board(back);
      if (back.hasAttribute('data-tray-card')) {
        var cardB = rootB._board.cards[back.getAttribute('data-tray-card')];
        if (cardB) cardB.classList.remove('is-card-hidden');
        tray(rootB);
        save(rootB);
      } else {
        var sectionB = rootB.querySelector(':scope > .pnl-dsec[data-key="' + back.getAttribute('data-tray-section') + '"]');
        if (sectionB) sectionB.classList.remove('is-hidden');
        tray(rootB);
        // a section that was hidden when the page opened has no body yet: it is drawn by the page
        save(rootB, {reload: !!sectionB && !sectionB.querySelector(':scope > .pnl-dsec__body')});
      }
      return;
    }

    var cardTool = e.target.closest('[data-card-toggle]');
    if (cardTool) {
      var card = cardTool.closest('.pnl-bcard');
      var host = board(card);
      card.classList.add('is-card-hidden');
      tray(host);
      save(host);
      return;
    }

    var tool = e.target.closest('[data-dash-toggle]');
    if (!tool) return;
    var section = tool.closest('.pnl-dsec'); var h = board(tool);
    section.classList.add('is-hidden');
    tray(h);
    save(h);
  });

  // drag: only from a handle, so a card's own content is never dragged by mistake. A card goes before or after the card it is dropped on (in any
  // container of the board), or to the end of a container it is dropped into.
  var dragging = null;
  document.addEventListener('pointerdown', function (e) {
    var cardHandle = e.target.closest('[data-card-handle]');
    if (cardHandle) { cardHandle.closest('.pnl-bcard').draggable = true; return; }
    var handle = e.target.closest('[data-dash-handle]');
    if (handle) { handle.closest('.pnl-dsec').draggable = true; }
  });
  document.addEventListener('pointerup', function () {
    if (dragging) return;
    document.querySelectorAll('.pnl-bcard[draggable="true"], .pnl-dsec[draggable="true"]').forEach(function (el) { el.draggable = false; });
  });
  document.addEventListener('dragstart', function (e) {
    var el = e.target.closest && e.target.closest('.pnl-bcard[draggable="true"], .pnl-dsec[draggable="true"]');
    if (!el || !board(el)) return;
    e.stopPropagation();
    dragging = el; el.classList.add('is-dragging');
    e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', el.getAttribute('data-key') || el.dataset.cardKey || ''); } catch (err) {}
  });
  document.addEventListener('dragover', function (e) {
    if (!dragging || !e.target.closest) return;
    if (dragging.classList.contains('pnl-dsec')) {
      var overSection = e.target.closest('.pnl-dsec');
      if (!overSection || overSection === dragging || overSection.parentElement !== dragging.parentElement) return;
      e.preventDefault();
      var rs = overSection.getBoundingClientRect();
      overSection.parentElement.insertBefore(dragging, e.clientY < rs.top + rs.height / 2 ? overSection : overSection.nextElementSibling);
      return;
    }
    if (!board(dragging)) return;
    var over = e.target.closest('.pnl-bcard');
    if (over && over !== dragging && board(over) === board(dragging) && !dragging.contains(over)) {
      e.preventDefault();
      var r = over.getBoundingClientRect();
      var before = Math.abs(e.clientX - (r.left + r.width / 2)) / r.width > Math.abs(e.clientY - (r.top + r.height / 2)) / r.height
        ? (document.documentElement.dir === 'rtl' ? e.clientX > r.left + r.width / 2 : e.clientX < r.left + r.width / 2)
        : e.clientY < r.top + r.height / 2;
      over.parentElement.insertBefore(dragging, before ? over : over.nextElementSibling);
      return;
    }
    var zone = e.target.closest('[data-board-container]');
    if (zone && !over && zone !== dragging && zone !== dragging.parentElement && board(zone) === board(dragging)) {
      e.preventDefault();
      zone.appendChild(dragging);
    }
  });
  document.addEventListener('drop', function (e) { if (dragging) e.preventDefault(); });
  document.addEventListener('dragend', function () {
    if (!dragging) return;
    var el = dragging; dragging = null;
    el.classList.remove('is-dragging'); el.draggable = false;
    var root = board(el);
    var body = payload(root);
    if (JSON.stringify(body) !== JSON.stringify(root._saved)) save(root, {body: body});
  });
})();

/* ---- The tree (<x-panel.tree>): two levels, dragged by the handle of a row, saved at the drop. A row goes before or after another (the top half and the bottom half of
   it), or into a section (the middle of a section's row, or the empty list under it); a drop that breaks the rule - a section inside a section, a row inside itself - shows
   a red outline and is not allowed. The move is POSTed to data-move-url as {id, parent_id, before_id} (before_id = the row it now stands before, none at the end); the
   row stays where it was dropped while the answer comes, and goes back with the server's message when it fails. The arrow keys on a focused handle move a row up and down
   its list (the same save). Edit and Remove only announce themselves (pnl:tree-edit, pnl:tree-remove), for the page that owns the rows. After a saved change the HTML of
   data-refresh (a selector - the sidebar) is replaced by the page's own, fetched again. ---- */
(function () {
  'use strict';
  var dragging = null, origin = null, plan = null, marked = [];

  function root(el) { return el.closest('[data-tree]'); }
  function words(r) { try { return JSON.parse(r.getAttribute('data-words') || '{}'); } catch (e) { return {}; } }
  function nodesOf(list) { return [].slice.call(list.children).filter(function (c) { return c.hasAttribute('data-tree-node'); }); }
  function listOf(node) { return node.querySelector(':scope > [data-tree-list]'); }
  function unmark() { marked.forEach(function (m) { m[0].classList.remove(m[1]); }); marked = []; }
  function mark(el, cls) { el.classList.add(cls); marked.push([el, cls]); }

  // can `list` take the row being dragged: a section stays on the top level
  function accepts(list, node) { return list.classList.contains('is-root') || !node.hasAttribute('data-holds'); }

  function planFor(e) {
    var row = e.target.closest('.pnl-tree__row');
    var node = row && row.closest('[data-tree-node]');
    if (node && node !== dragging && !dragging.contains(node)) {
      var r = row.getBoundingClientRect(), y = (e.clientY - r.top) / r.height;
      var inner = listOf(node);
      if (inner && !dragging.hasAttribute('data-holds') && y > 0.25 && y < 0.75) return {mode: 'into', node: node, list: inner, ok: true};
      var list = node.parentElement;
      return {mode: y < 0.5 ? 'before' : 'after', node: node, list: list, ok: accepts(list, dragging)};
    }
    var zone = e.target.closest('[data-tree-list]');
    if (zone && !dragging.contains(zone) && !node) return {mode: 'into', node: null, list: zone, ok: accepts(zone, dragging)};
    return null;
  }

  function show(p) {
    unmark();
    if (!p) return;
    if (!p.ok) { if (p.node) mark(p.node, 'is-drop-no'); return; }
    if (p.mode === 'into') mark(p.node || p.list, 'is-drop-into');
    else mark(p.node, p.mode === 'before' ? 'is-drop-before' : 'is-drop-after');
  }

  function place(p) {
    if (p.mode === 'before') p.list.insertBefore(dragging, p.node);
    else if (p.mode === 'after') p.list.insertBefore(dragging, p.node.nextElementSibling);
    else p.list.appendChild(dragging);
  }

  function refresh(r) {
    var selector = r.getAttribute('data-refresh');
    if (!selector) return;
    fetch(location.href, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(function (res) { return res.text(); }).then(function (html) {
      var doc = new DOMParser().parseFromString(html, 'text/html');
      document.querySelectorAll(selector).forEach(function (el, n) {
        var fresh = doc.querySelectorAll(selector)[n];
        if (!fresh) return;
        var open = [].slice.call(el.querySelectorAll('.crs-tree')).map(function (t) { return t.classList.contains('crs-open'); });
        el.innerHTML = fresh.innerHTML;
        el.querySelectorAll('.crs-tree').forEach(function (t, i) { if (open[i]) t.classList.add('crs-open'); });
      });
    }).catch(function () {});
  }

  // sends one move; `undo` puts the row back when it fails
  function send(r, node, undo) {
    var w = words(r);
    var list = node.parentElement;
    var nodes = nodesOf(list);
    var next = nodes[nodes.indexOf(node) + 1];
    var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || (window.LA && window.LA.token) || '';
    var body = {id: Number(node.getAttribute('data-id')), parent_id: Number(list.getAttribute('data-parent')), before_id: next ? Number(next.getAttribute('data-id')) : null};
    var state = r.querySelector('[data-tree-status]');
    r._queue = (r._queue || Promise.resolve()).then(function () {
      window.panelSaveState(state, 'saving', w.saving);
      return fetch(r.getAttribute('data-move-url'), {
        method: 'POST', credentials: 'same-origin', body: JSON.stringify(body),
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token}
      });
    }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) {
        if (!res.ok || data.ok === false) { var err = new Error(data.message || ''); throw err; }
        window.panelSaveState(state, 'saved', w.saved);
        refresh(r);
      });
    }).catch(function (err) {
      undo();
      window.panelSaveState(state, 'failed', w.failed);
      window.adminToast({type: 'error', message: (err && err.message) || w.failed || ''});
    });
  }

  document.addEventListener('pointerdown', function (e) {
    var handle = e.target.closest('[data-tree-handle]');
    if (handle) handle.closest('[data-tree-node]').draggable = true;
  });
  document.addEventListener('pointerup', function () {
    if (dragging) return;
    document.querySelectorAll('[data-tree-node][draggable="true"]').forEach(function (n) { n.draggable = false; });
  });
  document.addEventListener('dragstart', function (e) {
    var node = e.target.closest && e.target.closest('[data-tree-node][draggable="true"]');
    if (!node || !root(node)) return;
    e.stopPropagation();
    dragging = node; origin = {node: node, list: node.parentElement, next: node.nextElementSibling};
    node.classList.add('is-dragging');
    e.dataTransfer.effectAllowed = 'move';
    try { e.dataTransfer.setData('text/plain', node.getAttribute('data-id') || ''); e.dataTransfer.setDragImage(node.querySelector('.pnl-tree__row'), 16, 16); } catch (err) {}
  });
  document.addEventListener('dragover', function (e) {
    if (!dragging || !e.target.closest || !root(e.target) || root(e.target) !== root(dragging)) return;
    plan = planFor(e);
    show(plan);
    if (plan && plan.ok) { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; } else { e.dataTransfer.dropEffect = 'none'; }
  });
  document.addEventListener('dragleave', function (e) {
    if (!dragging) return;
    var r = root(dragging);
    if (!e.relatedTarget || !r.contains(e.relatedTarget)) { unmark(); plan = null; }
  });
  document.addEventListener('drop', function (e) {
    if (!dragging) return;
    var r = root(dragging);
    if (!plan || !plan.ok || root(e.target) !== r) { unmark(); return; }
    e.preventDefault();
    var node = dragging, o = origin, p = plan;
    unmark(); plan = null;
    place(p);
    var same = node.parentElement === o.list && node.nextElementSibling === o.next;
    if (!same) send(r, node, function () { o.list.insertBefore(node, o.next && o.next.parentElement === o.list ? o.next : null); });
  });
  document.addEventListener('dragend', function () {
    if (!dragging) return;
    dragging.classList.remove('is-dragging'); dragging.draggable = false;
    unmark(); dragging = null; origin = null; plan = null;
  });

  document.addEventListener('keydown', function (e) {
    var handle = e.target.closest && e.target.closest('[data-tree-handle]');
    if (!handle || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
    e.preventDefault();
    var node = handle.closest('[data-tree-node]'), r = root(node), list = node.parentElement;
    var nodes = nodesOf(list), at = nodes.indexOf(node);
    var next = e.key === 'ArrowUp' ? nodes[at - 1] : nodes[at + 1];
    if (!next) return;
    var after = node.nextElementSibling;
    if (e.key === 'ArrowUp') list.insertBefore(node, next); else list.insertBefore(node, next.nextElementSibling);
    handle.focus();
    send(r, node, function () { list.insertBefore(node, after && after.parentElement === list ? after : null); });
  });

  document.addEventListener('click', function (e) {
    var edit = e.target.closest('[data-tree-edit]');
    var remove = e.target.closest('[data-tree-remove]');
    var tool = edit || remove;
    if (!tool) return;
    var node = tool.closest('[data-tree-node]');
    var data = {};
    try { data = JSON.parse(node.getAttribute('data-node') || '{}'); } catch (err) {}
    node.dispatchEvent(new CustomEvent(edit ? 'pnl:tree-edit' : 'pnl:tree-remove', {bubbles: true, detail: {id: Number(node.getAttribute('data-id')), node: data}}));
  });
})();

/* ---- The search-and-filter bar (<x-panel.find>): "Filters" opens the panel of fields under the bar and Escape closes it. Delegated on document, so it survives pjax. ---- */
(function () {
  'use strict';
  function setOpen(find, open) {
    find.classList.toggle('is-open', open);
    var toggle = find.querySelector('[data-find-toggle]');
    if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  document.addEventListener('click', function (e) {
    var toggle = e.target.closest('[data-find-toggle]');
    if (!toggle) return;
    var find = toggle.closest('[data-find]');
    setOpen(find, !find.classList.contains('is-open'));
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    document.querySelectorAll('[data-find].is-open').forEach(function (find) {
      // a picker (select2, the date picker) closes on its own Escape first
      if (document.querySelector('.select2-container--open, .bootstrap-datetimepicker-widget')) return;
      setOpen(find, false);
      var toggle = find.querySelector('[data-find-toggle]'); if (toggle) toggle.focus();
    });
  });
})();

/* ---- Two helpers the user cards and the users lists used to get from a script each grid injected: the uid chip's copy button (copyToClipboard) and
   the "other accounts on the same device" window (#sameDeviceUsersModal, opened by .show-same-device-modal, paged by .ajax-pagination). The window
   knows its address from data-url-template ("…/users/{id}/same-device-users-table"); a page whose window has none keeps its own script. ---- */
(function () {
  'use strict';
  function said(key, fallback) { return (window.adminI18n && window.adminI18n[key]) || fallback; }
  window.copyToClipboard = function (id) {
    var el = document.getElementById(id);
    if (!el) return;
    var ok = function () { window.adminToast({type: 'success', message: said('copied', '')}); };
    var no = function () { window.adminToast({type: 'info', message: said('press_ctrl_c', '')}); };
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(el.textContent.trim()).then(ok, no); } else { no(); }
  };
  var loading = null;
  function sameDevice(userId, page) {
    var modal = document.getElementById('sameDeviceUsersModal');
    if (!modal || !modal.getAttribute('data-url-template')) return false;
    var body = modal.querySelector('.pnl-modal__body');
    if (loading === null) loading = body.innerHTML;
    body.innerHTML = loading;
    window.adminModal.open('sameDeviceUsersModal');
    var url = modal.getAttribute('data-url-template').replace('{id}', encodeURIComponent(userId)) + (page > 1 ? '?page=' + page : '');
    fetch(url, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
      .then(function (r) { if (!r.ok) throw new Error(String(r.status)); return r.text(); })
      .then(function (html) { body.innerHTML = html; })
      .catch(function () { body.textContent = said('connection_error', ''); });
    return true;
  }
  document.addEventListener('click', function (e) {
    var open = e.target.closest('.show-same-device-modal');
    if (open && sameDevice(open.getAttribute('data-user-id'), 1)) { e.preventDefault(); return; }
    var pager = e.target.closest('.ajax-pagination');
    if (pager && document.querySelector('#sameDeviceUsersModal[data-url-template]')) {
      e.preventDefault();
      var li = pager.parentElement;
      if (li && (li.classList.contains('disabled') || li.classList.contains('active'))) return;
      sameDevice(pager.getAttribute('data-user-id'), parseInt(pager.getAttribute('data-page'), 10) || 1);
    }
  });
})();

/* ---- Behaviours the panel's screens used to inject as a script each (Admin::script), now data-driven and bound once:
   the image preview overlay ([data-preview-src]), a broken product picture, the select2 cleanup on pjax, the native form
   submit under Swoole (<meta name="pnl-swoole">), roles that show their position fields
   (select[data-position-for]), "all" in a multi select ([data-select-all]) and the file-type detection of a media field ([data-media-type-detect]). ---- */
(function () {
  'use strict';
  function overlay(id, css) {
    var el = document.getElementById(id);
    if (!el) { el = document.createElement('div'); el.id = id; el.style.cssText = css; document.body.appendChild(el); }
    return el;
  }
  var shade = 'display:none; position:fixed; z-index:100000; left:0; top:0; width:100%; height:100%; background:color-mix(in srgb, var(--shadow-ink) 80%, transparent); cursor:pointer;';
  document.addEventListener('click', function (e) {
    var img = e.target.closest('[data-preview-src]');
    if (img) {
      e.preventDefault();
      var o = overlay('admin-image-preview', shade + ' text-align:center;');
      if (!o.firstChild) {
        var image = document.createElement('img');
        image.style.cssText = 'max-width:90%; max-height:90%; margin-top:50px; border-radius:8px;';
        o.appendChild(image);
        o.addEventListener('click', function () { o.style.display = 'none'; });
      }
      o.firstChild.src = img.getAttribute('data-preview-src');
      o.style.display = 'block';
      return;
    }
  });
  // ---- a picture that fails to load (audit 11-23, K5): never the browser's broken-image icon nor its alt text spilling over the row. A product image
  // (.pnl-pi) gets its own look; an x-panel.avatar draws its letter itself (its own onerror); any other picture becomes .pnl-imgph at the size the page
  // gave it: the first letter of its alt (or title, or the name next to it), or a neutral picture icon. data-no-fallback opts a picture out.
  function imgName(img) {
    var t = (img.getAttribute('alt') || img.getAttribute('title') || '').trim();
    if (!t) {
      var near = img.closest('.pnl-row-c, .pnl-ucell, .auc-card, [data-name]');
      t = near ? (near.getAttribute('data-name') || near.textContent || '').trim() : '';
    }
    return t;
  }
  var BLANK = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
  function imgFailed(img) {
    if (!img || img.tagName !== 'IMG' || !img.parentNode || img.hasAttribute('data-no-fallback') || img.hasAttribute('onerror') || img.getAttribute('src') === BLANK) return;
    if (img.parentNode.classList && img.parentNode.classList.contains('pnl-pi')) { img.parentNode.classList.add('pnl-pi--broken'); return; }
    if (img.closest('.pnl-av')) return;
    var name = imgName(img), letter = name ? Array.from(name)[0].toLocaleUpperCase() : '';
    // the size the page gave the picture, not the size of its alt text nor of the broken icon: a blank picture in its place takes the page's CSS
    var stand = img.cloneNode(false);
    ['srcset', 'sizes', 'loading'].forEach(function (a) { stand.removeAttribute(a); });
    stand.setAttribute('alt', '');
    stand.setAttribute('aria-hidden', 'true');
    stand.style.visibility = 'hidden';
    var done = false;
    function place() {
      if (done || !stand.parentNode) return;
      done = true;
      var r = stand.getBoundingClientRect(), cs = getComputedStyle(stand);
      var px = function (v) { return parseFloat(v) || 0; };
      var cw = r.width - px(cs.paddingLeft) - px(cs.paddingRight) - px(cs.borderLeftWidth) - px(cs.borderRightWidth);
      var ch = r.height - px(cs.paddingTop) - px(cs.paddingBottom) - px(cs.borderTopWidth) - px(cs.borderBottomWidth);
      var w = cw > 2 ? Math.round(r.width) : parseInt(img.getAttribute('width'), 10) || 36;   // a 1px blank = no size from the page: the attributes, or 36
      var h = ch > 2 ? Math.round(r.height) : parseInt(img.getAttribute('height'), 10) || w;
      var ph = document.createElement('span');
      ph.className = 'pnl-imgph';
      ph.style.setProperty('--ph-w', w + 'px');
      ph.style.setProperty('--ph-h', h + 'px');
      ph.style.setProperty('--ph-r', cs.borderRadius || '0px');
      if (name) { ph.setAttribute('role', 'img'); ph.setAttribute('aria-label', name); } else ph.setAttribute('aria-hidden', 'true');
      if (letter && /\p{L}|\p{N}/u.test(letter)) ph.textContent = letter;
      else ph.innerHTML = '<i class="fa fa-image" aria-hidden="true"></i>';
      stand.replaceWith(ph);
    }
    stand.onload = place;
    stand.onerror = place;
    img.replaceWith(stand);
    stand.src = BLANK;
    if (stand.complete) place();
  }
  document.addEventListener('error', function (e) { imgFailed(e.target); }, true);   // capture: error events do not bubble
  // a picture that failed before this script ran: a bitmap that is complete with no width failed; an SVG may simply have no intrinsic size, so it is
  // asked again (cached) and only an error replaces it
  function imgSweep(root) {
    (root || document).querySelectorAll('img[src]').forEach(function (img) {
      if (!img.complete || img.naturalWidth > 0 || !img.getAttribute('src')) return;
      if (!/\.svg(?:[?#]|$)|^data:image\/svg/i.test(img.currentSrc || img.src)) { imgFailed(img); return; }
      var probe = new Image();
      probe.onerror = function () { imgFailed(img); };
      probe.src = img.currentSrc || img.src;
    });
  }
  window.PanelImageFallback = { failed: imgFailed, sweep: imgSweep };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { imgSweep(); }); else imgSweep();
  window.addEventListener('load', function () { imgSweep(); });   // a picture that failed while it was not in the page yet (a row drawn by a script)
  if (window.jQuery) window.jQuery(document).on('pjax:end', function () { imgSweep(); });

  if (window.jQuery) {
    window.jQuery(document).on('pjax:start', function () { window.jQuery('.select2-container--open').remove(); });
  }

  // Swoole drops the X-PJAX header, so jquery-pjax would follow a save's 302 to the form's own address: forms go native (GET filters stay pjax when the
  // server answers pjax). The layout says so with <meta name="pnl-swoole" content="pjax-get|native">.
  document.addEventListener('DOMContentLoaded', function () {
    var meta = document.querySelector('meta[name="pnl-swoole"]');
    if (!meta || !window.jQuery) return;
    var $ = window.jQuery, getByPjax = meta.getAttribute('content') === 'pjax-get';
    $(document).off('submit', 'form[pjax-container]').on('submit', 'form[pjax-container]', function (e) {
      if (getByPjax && (this.getAttribute('method') || 'get').toLowerCase() === 'get') { $.pjax.submit(e, '#pjax-container'); return; }
      if (this.__nativeSubmitted) { e.preventDefault(); return; }
      this.__nativeSubmitted = true;
      $(this).find(':submit').prop('disabled', true);
      if (e.isDefaultPrevented() || (e.originalEvent && e.originalEvent.defaultPrevented)) HTMLFormElement.prototype.submit.call(this);
    });
  });

  // a select that belongs to a role (data-position-for = the role's id) shows only while that role is chosen in roles[]
  function positionFields() {
    var roles = document.querySelector('select[name="roles[]"]');
    if (!roles) return;
    var chosen = [].map.call(roles.selectedOptions || [], function (o) { return String(o.value); });
    document.querySelectorAll('select[data-position-for]').forEach(function (sel) {
      var group = sel.closest('.form-group, .pnl-field');
      if (group) group.style.display = chosen.indexOf(sel.getAttribute('data-position-for')) !== -1 ? '' : 'none';
    });
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches && e.target.matches('select[name="roles[]"]')) positionFields();
    var all = e.target.closest && e.target.closest('select[data-select-all]');
    if (all) {
      var key = all.getAttribute('data-select-all'), picked = [].map.call(all.selectedOptions, function (o) { return o.value; });
      [].forEach.call(all.options, function (o) { if (picked.indexOf(key) !== -1) { o.selected = true; } else if (o.value === key) { o.selected = false; } });
      if (window.jQuery) window.jQuery(all).trigger('change.select2');
    }
  });

  // a file field and its type select: the file is sent to the detect endpoint and the select follows (still editable; a hand change is remembered)
  function mediaTypeDetect(root) {
    (root || document).querySelectorAll('[data-media-type-detect]').forEach(function (marker) {
      if (marker.__bound || !window.jQuery) return;
      marker.__bound = true;
      var $ = window.jQuery, cfg = {};
      try { cfg = JSON.parse(marker.getAttribute('data-media-type-detect')); } catch (err) { return; }
      Object.keys(cfg.pairs).forEach(function (fileField) {
        var typeField = cfg.pairs[fileField], $file = $('input[name="' + fileField + '"]'), $select = $('select[name="' + typeField + '"]');
        if (!$file.length) return;
        var $info = $('<div class="help-block media-type-detected"></div>');
        $file.closest('.form-group').find('.help-block').last().after($info);
        if (!$info.parent().length) $file.after($info);
        if ($select.length) {
          var hidden = $('<input type="hidden" name="_media_type_manual[' + typeField + ']" value="0">');
          $select.after(hidden);
          $select.on('change', function (ev, source) { if (source !== 'auto-detect') hidden.val('1'); });
        }
        $file.on('change', function () {
          var f = this.files && this.files[0];
          if (!f) return;
          $info.text(cfg.detecting);
          var fd = new FormData();
          fd.append('file', f);
          fd.append('_token', window.LA ? window.LA.token : '');
          $.ajax({url: cfg.endpoint, method: 'POST', data: fd, processData: false, contentType: false,
            success: function (res) {
              if (!res || !res.type) { $info.text(''); return; }
              $info.text(cfg.label + ': ' + res.label);
              if ($select.length && $select.find('option[value="' + res.type + '"]').length) {
                $select.val(res.type).trigger('change', ['auto-detect']);
                $select.next('input[name^="_media_type_manual"]').val('0');
              }
            },
            error: function () { $info.text(''); }});
        });
      });
    });
  }
  function bindForms() { positionFields(); mediaTypeDetect(); }
  document.addEventListener('DOMContentLoaded', bindForms);
  document.addEventListener('pjax:end', bindForms);
  if (window.jQuery) window.jQuery(document).on('pjax:complete', bindForms);
})();

/* ---- A colour swatch of the Kit Library paints itself with the token it names ([data-swatch="--surface"]); inside .dark-mode it is the dark value. ---- */
(function () {
  'use strict';
  function paint() {
    document.querySelectorAll('[data-swatch]').forEach(function (el) { el.style.background = 'var(' + el.getAttribute('data-swatch') + ')'; });
  }
  document.addEventListener('DOMContentLoaded', paint);
  document.addEventListener('pjax:end', paint);
  if (window.jQuery) window.jQuery(document).on('pjax:complete', paint);
})();

/* ---- The evidence lightbox (x-panel.evidence-thumb): a click on [data-pnl-lightbox] opens its picture full size; the scrim, the close button or Escape close it. ---- */
(function () {
  'use strict';
  function box() { return document.getElementById('pnl-lightbox'); }
  document.addEventListener('click', function (e) {
    var open = e.target.closest('[data-pnl-lightbox]');
    var b = box();
    if (open) {
      if (!b) {
        b = document.createElement('div');
        b.id = 'pnl-lightbox';
        b.className = 'pnl-lightbox';
        b.setAttribute('role', 'dialog');
        b.setAttribute('aria-modal', 'true');
        var img = document.createElement('img');
        img.alt = '';
        var x = document.createElement('button');
        x.type = 'button';
        x.className = 'pnl-lightbox__close';
        x.setAttribute('aria-label', open.getAttribute('data-close-label') || (window.adminI18n && window.adminI18n.close) || '');
        x.textContent = '\u00d7';
        b.appendChild(img);
        b.appendChild(x);
        document.body.appendChild(b);
      }
      b.querySelector('img').src = open.getAttribute('data-pnl-lightbox');
      b.classList.add('is-open');
      return;
    }
    if (b && b.classList.contains('is-open') && (e.target === b || e.target.closest('.pnl-lightbox__close'))) { b.classList.remove('is-open'); }
  });
  document.addEventListener('keydown', function (e) {
    var b = box();
    if (e.key === 'Escape' && b) { b.classList.remove('is-open'); }
  });
})();

/* ---- Settings forms: a Save button (.btn-save) of a .settings-form is disabled for a moment while it posts; a .copy-button copies the value of the box named in its data-copy-target. ---- */
(function () {
  'use strict';
  document.addEventListener('submit', function (e) {
    var form = e.target.closest ? e.target.closest('.settings-form') : null;
    var save = form ? form.querySelector('.btn-save') : null;
    if (!save) return;
    var html = save.innerHTML;
    save.disabled = true;
    setTimeout(function () { save.disabled = false; save.innerHTML = html; }, 5000);
  });
  document.addEventListener('click', function (e) {
    var button = e.target.closest('.copy-button');
    var input = button ? document.getElementById(button.getAttribute('data-copy-target')) : null;
    if (input) { input.select(); input.setSelectionRange(0, 99999); document.execCommand('copy'); }
  });
})();

/* ---- Busy buttons: a submit button with data-busy is disabled from the moment its form is sent until the answer is back, so a second click cannot send the request twice.
   A native form post disables it for the page load; a form whose own script sends the request (preventDefault) hands the work to PanelBusy.run(button, promise), which frees the
   button when the promise settles. A second submit while one is running is cancelled. ---- */
(function () {
  'use strict';
  function lock(button) { button.disabled = true; button.setAttribute('aria-busy', 'true'); button.dataset.busyRunning = '1'; }
  function free(button) { button.disabled = false; button.removeAttribute('aria-busy'); delete button.dataset.busyRunning; }
  window.PanelBusy = {
    run: function (button, work) {
      var done = function () { if (button) { free(button); } };
      if (button) { lock(button); }
      var promise = typeof work === 'function' ? work() : work;
      return Promise.resolve(promise).then(function (v) { done(); return v; }, function (err) { done(); throw err; });
    }
  };
  document.addEventListener('submit', function (e) {
    var button = e.submitter;
    if (!button || !button.hasAttribute('data-busy')) { return; }
    if (button.dataset.busyRunning) { e.preventDefault(); return; }
    if (e.defaultPrevented) { return; }
    setTimeout(function () { lock(button); }, 0);
  });
  window.addEventListener('pageshow', function (e) {
    if (e.persisted) { document.querySelectorAll('[data-busy-running]').forEach(free); }
  });
})();

/* ---- Make a secret value: a button with data-generate-key="N" (bytes, 32 by default) and data-into (the id of the box) fills the box with N random bytes from the
        browser's secure generator, in base64, and says data-done in a toast. When data-warn is there (a value is already saved and replacing it breaks something) the panel asks it first. ---- */
(function () {
  'use strict';
  document.addEventListener('click', function (e) {
    var button = e.target.closest('[data-generate-key]');
    var box = button ? document.getElementById(button.getAttribute('data-into')) : null;
    if (!box || !window.crypto || !window.crypto.getRandomValues) { return; }
    function fill() {
      var bytes = new Uint8Array(Math.min(1024, parseInt(button.getAttribute('data-generate-key'), 10) || 32));
      window.crypto.getRandomValues(bytes);
      box.value = btoa(String.fromCharCode.apply(null, bytes));
      box.dispatchEvent(new Event('input', { bubbles: true }));
      if (button.getAttribute('data-done') && window.adminToast) { window.adminToast({ type: 'success', message: button.getAttribute('data-done') }); }
    }
    var warn = button.getAttribute('data-warn');
    if (!warn) { fill(); return; }
    window.adminConfirm({ message: warn, tone: 'warning' }).then(function (yes) { if (yes) { fill(); } });
  });
})();

/* ---- stat-card periods (x-panel.stat-card :periods): one figure over Day / Week / Month. PanelStat.fill(tile, {d: {value, change, hint, invert?}, ...}) hands the
   tile its three answers (change: signed whole percent or null); the tile's own switch then shows one of them, with no request. ---- */
(function () {
  'use strict';
  function show(tile, key) {
    var all = tile._periods || {};
    var d = all[key];
    if (!d) return;
    tile.querySelectorAll('[data-p]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-p') === key ? 'true' : 'false'); });
    tile.dataset.period = key;
    var value = tile.querySelector('.pnl-stat__value bdi');
    if (value) { value.textContent = typeof d.value === 'number' ? d.value.toLocaleString() : (d.value === null || d.value === undefined ? '\u2013' : d.value); }
    var help = tile.querySelector('[data-help]');
    if (help && d.help) { help.setAttribute('data-tip', d.help); help.setAttribute('aria-label', d.help); }
    var hint = tile.querySelector('[data-h]');
    if (hint) { hint.textContent = d.hint || ''; }
    var delta = tile.querySelector('[data-d]');
    if (delta) {
      if (d.change === undefined) { delta.hidden = true; return; }
      if (d.change === null) { delta.hidden = false; delta.className = 'pnl-delta'; delta.textContent = '\u2014'; return; }
      var down = d.change < 0;
      var bad = d.invert ? !down : down;
      delta.hidden = false;
      delta.className = 'pnl-delta' + (bad ? ' is-down' : '');
      delta.textContent = '';
      var arrow = document.createElement('i');
      arrow.className = 'fa fa-arrow-' + (down ? 'down' : 'up');
      var pct = document.createElement('span');
      pct.textContent = Math.abs(d.change) + '%';
      delta.appendChild(arrow);
      delta.appendChild(pct);
    }
  }
  function init() {
    document.querySelectorAll('.pnl-stat[data-period-data]').forEach(function (tile) {
      try { window.PanelStat.fill(tile, JSON.parse(tile.getAttribute('data-period-data'))); } catch (e) { /* a broken answer leaves the tile empty */ }
    });
  }
  window.PanelStat = {
    fill: function (tile, data) {
      tile._periods = data;
      var first = tile.querySelector('[data-p]');
      show(tile, tile.dataset.period || (first ? first.getAttribute('data-p') : Object.keys(data)[0]));
    }
  };
  document.addEventListener('DOMContentLoaded', init);
  if (window.jQuery) { window.jQuery(document).on('pjax:end', init); }
  document.addEventListener('click', function (e) {
    var button = e.target.closest ? e.target.closest('.pnl-stat [data-p]') : null;
    if (button) { show(button.closest('.pnl-stat'), button.getAttribute('data-p')); }
  });
})();

/* a copy button next to a read-only value ([data-copy-from] inside .pnl-copyfield) and a switch that saves its form when it changes ([data-autosubmit]) */
(function () {
  document.addEventListener('click', function (e) {
    var button = e.target.closest ? e.target.closest('[data-copy-from]') : null;
    if (!button) return;
    var input = button.closest('.pnl-copyfield') && button.closest('.pnl-copyfield').querySelector('input');
    if (!input) return;
    var icon = button.querySelector('i'), old = icon ? icon.className : '';
    function done() { if (icon) { icon.className = 'fa fa-check'; setTimeout(function () { icon.className = old; }, 2000); } }
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(input.value).then(done, function () { input.select(); document.execCommand('copy'); done(); }); }
    else { input.select(); document.execCommand('copy'); done(); }
  });
  document.addEventListener('change', function (e) {
    if (e.target.matches && e.target.matches('[data-autosubmit]') && e.target.form) { e.target.form.submit(); }
  });
})();

/* a switch in a table cell that saves by itself ([data-ajax-toggle], data-url, data-method PUT, data-field enable, data-error): sends field=1|0 with the CSRF token,
   toasts the reply's message, puts the switch back when the request fails. data-on / data-off = the values sent instead of 1 / 0, and data-params = a JSON object
   of more fields (a grid's ->switch() on the kit sends the engine's inline edit: {"_method":"PUT","_edit_inline":1}); the CSRF token is always the panel's. */
(function () {
  document.addEventListener('change', function (e) {
    var box = e.target;
    if (!box || !box.matches || !box.matches('input[data-ajax-toggle]') || !window.jQuery) return;
    var was = !box.checked, data = {_token: window.LA ? LA.token : ''};
    var extra = box.getAttribute('data-params');
    if (extra) { try { var more = JSON.parse(extra); Object.keys(more || {}).forEach(function (k) { if (k !== '_token') data[k] = more[k]; }); } catch (err) {} }
    var on = box.getAttribute('data-on'), off = box.getAttribute('data-off');
    data[box.getAttribute('data-field') || 'enable'] = box.checked ? (on !== null ? on : 1) : (off !== null ? off : 0);
    function fail(message) { box.checked = was; box.disabled = false; window.adminToast({type: 'error', message: message || box.getAttribute('data-error') || ''}); }
    function said(j) { return j && (j.message || (j.errors && Object.keys(j.errors).map(function (k) { return [].concat(j.errors[k]).join(' '); }).join(' '))); }
    box.disabled = true;
    jQuery.ajax({method: box.getAttribute('data-method') || 'PUT', url: box.getAttribute('data-url'), data: data, headers: {Accept: 'application/json'}, success: function (res) {
      box.disabled = false;
      if (!res || res.status === false) { fail(res && res.message); return; }
      if (res.message) { window.adminToast({type: 'success', message: res.message}); }
    }, error: function (xhr) { fail(said(xhr && xhr.responseJSON)); }});
  });
})();
/* end ajax-toggle */

/* a grid's switch (vendor/admin/grid/inline-edit/switch, data-name-from-cell) is named after its column (the cell's data-label), so a screen reader says
   "Status, switch, on" and not the page's "yes" */
(function () {
  function nameFromCell() {
    document.querySelectorAll('input[data-ajax-toggle][data-name-from-cell]').forEach(function (box) {
      var cell = box.closest('td[data-label]');
      if (cell && cell.getAttribute('data-label').trim()) box.setAttribute('aria-label', cell.getAttribute('data-label').trim());
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', nameFromCell); else nameFromCell();
  if (window.jQuery) window.jQuery(document).on('pjax:end', nameFromCell);
})();

/* a slider and the number beside it follow each other (<x-panel::range-field>: the slider carries data-range-for = the number's id) */
(function () {
  document.addEventListener('input', function (e) {
    var t = e.target;
    if (!t || !t.matches) return;
    if (t.matches('input[type=range][data-range-for]')) {
      var num = document.getElementById(t.getAttribute('data-range-for'));
      if (num) { num.value = t.value; num.dispatchEvent(new Event('input', { bubbles: true })); }
    } else if (t.matches('input[data-numeric][id], input[type=number][id]')) {
      var range = document.querySelector('input[type=range][data-range-for="' + t.id.replace(/"/g, '') + '"]');
      if (range) range.value = t.value;
    }
  });
})();


/* ---- <x-panel.remote-select>: a select that searches a url while you type (select2 under it). [data-remote-select="url"] with data-q (the search
        parameter, default q), data-params (JSON: fixed parameters), data-placeholder, data-min (characters before searching), data-selected-id /
        data-selected-text (the value it starts with). The answer is read in the shapes the panel's search endpoints use: a list, {data: [...]},
        [{data: [...]}]; a row's text is text, name or username (+ status). window.PanelRemoteSelect.reset(el) clears it, .set(el, id, text) picks one. ---- */
(function () {
  'use strict';
  var $ = window.jQuery;
  function rows(data) {
    if (Array.isArray(data)) return (data[0] && Array.isArray(data[0].data)) ? data[0].data : data;
    return (data && (data.data || data.items || data.results)) || [];
  }
  function label(item, withUid) {
    var text = item.text || item.name || item.username || ('ID: ' + item.id);
    if (withUid && item.uid) text += ' - ' + item.uid;
    return item.status ? text + ' (' + item.status + ')' : text;
  }
  function init(el) {
    if (!$ || !$.fn || !$.fn.select2 || el.__remoteSelect) return;
    el.__remoteSelect = true;
    var q = el.getAttribute('data-q') || 'q', params = {};
    try { params = JSON.parse(el.getAttribute('data-params') || '{}'); } catch (err) { params = {}; }
    var from = {};
    try { from = JSON.parse(el.getAttribute('data-from') || '{}'); } catch (err) { from = {}; }
    var panel = el.closest('.pnl-modal__panel, .modal, .swal2-container');
    // a row with a picture: the picture before the text, built as nodes so a name is never markup
    function withPicture(size) {
      return function (row) {
        if (!row.id || !row.image) return row.text;
        var box = document.createElement('span'), img = document.createElement('img'), name = document.createElement('span');
        box.className = 'pnl-remote-row';
        img.src = row.image; img.width = size; img.height = size; img.alt = '';
        name.textContent = row.text;
        box.appendChild(img); box.appendChild(name);
        return box;
      };
    }
    var pictured = !!el.getAttribute('data-avatar-url');
    $(el).select2({
      width: '100%', allowClear: true, minimumInputLength: parseInt(el.getAttribute('data-min') || '0', 10),
      placeholder: el.getAttribute('data-placeholder') || '', dropdownParent: panel ? $(panel) : $(document.body),
      templateResult: pictured ? withPicture(30) : undefined, templateSelection: pictured ? withPicture(20) : undefined,
      ajax: {
        url: el.getAttribute('data-remote-select'), dataType: 'json', delay: 250, cache: true,
        data: function (p) { var out = $.extend({}, params), keep = el.getAttribute('data-send-selected');
          Object.keys(from).forEach(function (name) { var src = document.querySelector(from[name]); if (src) out[name] = src.value; }); out[q] = p.term || ''; out.page = p.page || 1; if (keep) out[keep] = $(el).val() || null; return out; },
        processResults: function (data, p) {
          p.page = p.page || 1;
          var more = (data && data.current_page != null && data.last_page != null) ? data.current_page < data.last_page : (data && 'next_page_url' in data) ? data.next_page_url !== null : (p.page * 10) < ((data && data.total) || 0);
          var tpl = el.getAttribute('data-avatar-url'), fallback = el.getAttribute('data-avatar-fallback');
          return { results: rows(data).map(function (item) {
            var row = { id: item.id, text: label(item, el.hasAttribute('data-with-uid')) };
            if (tpl) row.image = item.avatar ? tpl.replace('__PATH__', item.avatar) : fallback;
            return row;
          }), pagination: { more: more } };
        }
      }
    });
    var id = el.getAttribute('data-selected-id');
    if (id) set(el, id, el.getAttribute('data-selected-text') || id);
  }
  function set(el, id, text) {
    if (!$) return;
    $(el).append(new Option(text, id, true, true)).trigger('change');
  }
  function reset(el) {
    if (!$) return;
    $(el).val(null).trigger('change');
  }
  function bindAll() { document.querySelectorAll('[data-remote-select]').forEach(init); }
  window.PanelRemoteSelect = { init: init, set: set, reset: reset };
  document.addEventListener('DOMContentLoaded', bindAll);
  document.addEventListener('pjax:end', bindAll);
  if ($) $(document).on('pjax:complete', bindAll);
  // a piece of page put in later (a tab loaded by fetch, a modal built on demand) gets its pickers too
  document.addEventListener('DOMContentLoaded', function () {
    var timer = null;
    new MutationObserver(function () { clearTimeout(timer); timer = setTimeout(bindAll, 50); }).observe(document.body, { childList: true, subtree: true });
  });
})();

/* ---- the panel's colour picker (<x-panel.color-input>, and the swatch of <x-panel.color-field>): a button [data-color-pick] opens the kit's own picker instead of the
        browser's (which starts on RGB): a colour square + a hue slider + a HEX field that takes a paste (#RGB, RGB, #RRGGBB, RRGGBB) + an eyedropper where the browser has
        one. The HEX text input of the same box ([data-hex-input]) is the value that is posted and is always written as #RRGGBB (upper case); the picker and the input follow
        each other at once. Texts come from the button's data-t-hex / -eye / -done / -bad / -hue / -pick. No library, no network. ---- */
(function () {
  'use strict';
  var pop = null, cur = null;
  function norm(v) {
    v = String(v == null ? '' : v).replace(/\s+/g, '');
    var m = /^#?([0-9a-f])([0-9a-f])([0-9a-f])$/i.exec(v);
    if (m) return ('#' + m[1] + m[1] + m[2] + m[2] + m[3] + m[3]).toUpperCase();
    m = /^#?([0-9a-f]{6})$/i.exec(v);
    return m ? ('#' + m[1]).toUpperCase() : null;
  }
  function toRgb(hex) { return [1, 3, 5].map(function (i) { return parseInt(hex.substr(i, 2), 16); }); }
  function toHex(r, g, b) { return '#' + [r, g, b].map(function (c) { c = Math.max(0, Math.min(255, Math.round(c))); return (c < 16 ? '0' : '') + c.toString(16); }).join('').toUpperCase(); }
  function rgb2hsv(r, g, b) {
    r /= 255; g /= 255; b /= 255;
    var mx = Math.max(r, g, b), mn = Math.min(r, g, b), d = mx - mn, h = 0;
    if (d) { h = mx === r ? ((g - b) / d) % 6 : mx === g ? (b - r) / d + 2 : (r - g) / d + 4; h *= 60; if (h < 0) h += 360; }
    return [h, mx ? d / mx : 0, mx];
  }
  function hsv2rgb(h, s, v) {
    var c = v * s, x = c * (1 - Math.abs((h / 60) % 2 - 1)), m = v - c, r = 0, g = 0, b = 0;
    if (h < 60) { r = c; g = x; } else if (h < 120) { r = x; g = c; } else if (h < 180) { g = c; b = x; } else if (h < 240) { g = x; b = c; } else if (h < 300) { r = x; b = c; } else { r = c; b = x; }
    return [(r + m) * 255, (g + m) * 255, (b + m) * 255];
  }
  function el(tag, cls, attrs) {
    var n = document.createElement(tag); if (cls) n.className = cls;
    if (attrs) Object.keys(attrs).forEach(function (k) { n.setAttribute(k, attrs[k]); });
    return n;
  }
  function boxOf(node) { return node.closest('[data-color-field], [data-color-input]'); }
  function inputOf(box) { return box && box.querySelector('[data-hex-input]'); }
  function paintSwatch(box, hex) {
    if (!box || !hex) return;
    var sw = box.querySelector('.pnl-color__swatch, .pnl-colorinput__swatch');
    if (sw) sw.style.setProperty('--c', hex);
  }
  // the colour a box writes: #RRGGBB; a field that carries transparency (data-alpha) keeps the alpha byte already typed
  function write(box, hex) {
    var input = inputOf(box); if (!input) return;
    var keep = box.hasAttribute('data-alpha') ? /^#?([0-9a-f]{2})[0-9a-f]{6}$/i.exec(input.value.trim()) : null;
    input.value = keep ? '#' + keep[1].toUpperCase() + hex.slice(1) : hex;
    paintSwatch(box, hex);
    input.dispatchEvent(new Event('input', { bubbles: true }));
  }
  function build(t) {
    var root = el('div', 'pnl-cpop', { role: 'dialog', dir: 'ltr', 'aria-label': t.pick, hidden: '' });
    var sv = el('div', 'pnl-cpop__sv', { tabindex: '0', role: 'application', 'aria-label': t.pick }), knob = el('span', 'pnl-cpop__knob');
    sv.appendChild(knob);
    var hue = el('input', 'pnl-cpop__hue', { type: 'range', min: '0', max: '360', step: '1', 'aria-label': t.hue });
    var row = el('div', 'pnl-cpop__row'), chip = el('span', 'pnl-cpop__chip', { 'aria-hidden': 'true' });
    var hex = el('input', 'pnl-input pnl-cpop__hex', { type: 'text', maxlength: '24', spellcheck: 'false', autocomplete: 'off', placeholder: '#RRGGBB', 'aria-label': t.hex });
    row.appendChild(chip); row.appendChild(hex);
    var eye = null;
    if (window.EyeDropper) {
      eye = el('button', 'pnl-btn pnl-btn--ghost pnl-btn--icon pnl-cpop__eye', { type: 'button', 'aria-label': t.eye, title: t.eye });
      eye.innerHTML = '<i class="fa fa-eyedropper" aria-hidden="true"></i>';
      row.appendChild(eye);
    }
    var bad = el('div', 'pnl-cpop__bad', { role: 'alert', hidden: '' });
    var done = el('button', 'pnl-btn pnl-btn--primary pnl-btn--sm pnl-cpop__done', { type: 'button' });
    done.textContent = t.done;
    [sv, hue, row, bad, done].forEach(function (n) { root.appendChild(n); });
    document.body.appendChild(root);
    return { root: root, sv: sv, knob: knob, hue: hue, chip: chip, hex: hex, eye: eye, bad: bad, done: done, h: 0, s: 0, v: 1 };
  }
  function draw(p) {
    p.root.style.setProperty('--h', Math.round(p.h));
    var pure = hsv2rgb(p.h, 1, 1);
    p.root.style.setProperty('--pick-hue', toHex(pure[0], pure[1], pure[2]));
    p.knob.style.left = (p.s * 100) + '%';
    p.knob.style.top = ((1 - p.v) * 100) + '%';
    p.hue.value = Math.round(p.h);
    var c = hsv2rgb(p.h, p.s, p.v), hx = toHex(c[0], c[1], c[2]);
    p.chip.style.setProperty('--c', hx);
    return hx;
  }
  function setHex(p, hx) {
    var c = toRgb(hx), hsv = rgb2hsv(c[0], c[1], c[2]);
    if (hsv[1] > 0 && hsv[2] > 0) p.h = hsv[0];   // grey or black has no hue of its own: the slider stays where it was
    p.s = hsv[1]; p.v = hsv[2];
    draw(p);
    p.chip.style.setProperty('--c', hx);
  }
  function place(p, btn) {
    var r = btn.getBoundingClientRect(), pw = p.root.offsetWidth, ph = p.root.offsetHeight, vw = document.documentElement.clientWidth, vh = window.innerHeight;
    if (vw <= 720) { p.root.style.left = ''; p.root.style.top = ''; return; }   // a sheet at the bottom (css)
    var left = Math.min(Math.max(8, r.left), vw - pw - 8), top = r.bottom + 6;
    if (top + ph > vh - 8 && r.top - ph - 6 > 8) top = r.top - ph - 6;
    p.root.style.left = left + 'px';
    p.root.style.top = Math.max(8, top) + 'px';
  }
  function close(refocus) {
    if (!pop || !cur) return;
    pop.root.hidden = true;
    var btn = cur.btn; cur = null;
    if (refocus) btn.focus();
  }
  function changed() {
    var hx = draw(pop);
    pop.hex.value = hx; pop.bad.hidden = true; pop.hex.classList.remove('is-invalid');
    if (cur) write(cur.box, hx);
  }
  function wire() {
    var pick = function (e) {
      var r = pop.sv.getBoundingClientRect();
      pop.s = Math.min(1, Math.max(0, (e.clientX - r.left) / r.width));
      pop.v = 1 - Math.min(1, Math.max(0, (e.clientY - r.top) / r.height));
      changed();
    };
    pop.sv.addEventListener('pointerdown', function (e) { pop.sv.setPointerCapture(e.pointerId); pick(e); pop.sv.focus(); e.preventDefault(); });
    pop.sv.addEventListener('pointermove', function (e) { if (pop.sv.hasPointerCapture(e.pointerId)) pick(e); });
    pop.sv.addEventListener('keydown', function (e) {
      var step = e.shiftKey ? 0.1 : 0.01, k = e.key;
      if (k === 'ArrowLeft') pop.s -= step; else if (k === 'ArrowRight') pop.s += step; else if (k === 'ArrowUp') pop.v += step; else if (k === 'ArrowDown') pop.v -= step; else return;
      pop.s = Math.min(1, Math.max(0, pop.s)); pop.v = Math.min(1, Math.max(0, pop.v));
      e.preventDefault(); changed();
    });
    pop.hue.addEventListener('input', function () { pop.h = parseFloat(pop.hue.value) || 0; changed(); });
    pop.hex.addEventListener('input', function () {
      var n = norm(pop.hex.value);
      if (n) { pop.bad.hidden = true; pop.hex.classList.remove('is-invalid'); setHex(pop, n); if (cur) write(cur.box, n); }
      else pop.hex.classList.toggle('is-invalid', pop.hex.value.replace(/[#\s]/g, '').length >= 6);
    });
    pop.hex.addEventListener('blur', function () {
      var n = norm(pop.hex.value);
      if (n) pop.hex.value = n;
      else if (pop.hex.value.trim() !== '') { pop.bad.textContent = pop.bad.getAttribute('data-t') || ''; pop.bad.hidden = false; }
    });
    pop.hex.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); close(true); } });
    pop.done.addEventListener('click', function () { close(true); });
    if (pop.eye) pop.eye.addEventListener('click', function () {
      new window.EyeDropper().open().then(function (r) {
        var n = norm(r.sRGBHex);
        if (n) { setHex(pop, n); pop.hex.value = n; if (cur) write(cur.box, n); }
      }).catch(function () {});
    });
    document.addEventListener('keydown', function (e) { if (cur && e.key === 'Escape') { e.stopPropagation(); close(true); } }, true);
    document.addEventListener('pointerdown', function (e) { if (cur && !pop.root.contains(e.target) && !cur.btn.contains(e.target)) close(false); });
    window.addEventListener('resize', function () { if (cur) place(pop, cur.btn); });
    window.addEventListener('scroll', function () { if (cur) place(pop, cur.btn); }, true);
  }
  function open(btn) {
    var box = boxOf(btn), input = inputOf(box); if (!box || !input) return;
    if (cur && cur.btn === btn) { close(true); return; }
    var t = {
      pick: btn.getAttribute('data-t-pick') || 'Pick a colour', hex: btn.getAttribute('data-t-hex') || 'HEX', eye: btn.getAttribute('data-t-eye') || 'Pick from the screen',
      done: btn.getAttribute('data-t-done') || 'Done', hue: btn.getAttribute('data-t-hue') || 'Hue', bad: btn.getAttribute('data-t-bad') || 'Not a valid colour'
    };
    if (!pop) { pop = build(t); wire(); }
    pop.bad.setAttribute('data-t', t.bad); pop.bad.hidden = true; pop.hex.classList.remove('is-invalid');
    cur = { btn: btn, box: box };
    var typed = input.value.trim(), argb = /^#?[0-9a-f]{2}([0-9a-f]{6})$/i.exec(typed);
    var start = norm(typed) || (argb ? '#' + argb[1].toUpperCase() : null) || norm(btn.getAttribute('data-value')) || toHex(0, 0, 0);
    pop.root.hidden = false;
    setHex(pop, start); pop.hex.value = start;
    place(pop, btn);
    pop.hex.focus({ preventScroll: true }); pop.hex.select();
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('[data-color-pick]');
    if (!btn) return;
    e.preventDefault(); open(btn);
  });
  // the HEX text input: a paste or typing is followed at once; on leaving it, a valid colour is written as #RRGGBB (an invalid one stays, marked)
  document.addEventListener('input', function (e) {
    var input = e.target.matches && e.target.matches('[data-color-input] [data-hex-input]') ? e.target : null;
    if (!input) return;
    var box = boxOf(input), n = norm(input.value);
    input.classList.toggle('is-invalid', !n && input.value.replace(/[#\s]/g, '').length >= 6);
    if (n) { paintSwatch(box, n); if (pop && cur && cur.box === box) { setHex(pop, n); pop.hex.value = n; } }
  });
  document.addEventListener('change', function (e) {
    var input = e.target.matches && e.target.matches('[data-hex-input]') ? e.target : null;
    if (!input) return;
    var box = boxOf(input);
    if (box && box.hasAttribute('data-alpha')) return;   // #AARRGGBB is its own shape (color-field with alpha)
    var n = norm(input.value);
    if (n) { input.value = n; input.classList.remove('is-invalid'); paintSwatch(box, n); }
    else if (input.value.trim() !== '') input.classList.add('is-invalid');
  });
  window.PanelColorPicker = { norm: norm, close: close };
})();

/* ---- numbers are Latin (0-9) in every field of the panel. A browser draws the digits of <input type="number"> in the language of ITS OWN interface (an Arabic browser
        shows ٣٠ whatever the page or the input says), so the kit does not use type=number: it uses a text input with inputmode (the phone keyboard still shows digits).
        Server-rendered kit fields already are text; a field a feature prints as type=number is turned into one here. min / max / step stay as attributes (the stepper reads them).
        The ONLY thing the script changes in what was typed is the digits: Arabic-Indic and Persian digits (and their decimal mark) become 0-9. It never trims, clamps or drops a
        character: a value that is not a number ("1e5", "5-"), a minus where min >= 0, or a number outside min..max is marked is-invalid with a message under the field, and the form
        does not submit until it is right (a money field must never send a number the person did not see). The server's validation is untouched: it always got the text. ---- */
(function () {
  'use strict';
  var AR = '٠١٢٣٤٥٦٧٨٩', FA = '۰۱۲۳۴۵۶۷۸۹';
  function latin(v) {
    return String(v).replace(/[٠-٩۰-۹]/g, function (c) { var i = AR.indexOf(c); return i < 0 ? String(FA.indexOf(c)) : String(i); }).replace(/٫/g, '.');
  }
  function said(key, fallback) { return (window.adminI18n && window.adminI18n[key]) || fallback; }
  // null when the text is fine (empty is fine: "required" is the form's own rule), else which rule it breaks
  function check(value, min, max) {
    value = String(value);
    if (value === '') return null;
    if (!/^-?(\d+(\.\d+)?|\.\d+)$/.test(value)) return { code: 'number_invalid' };
    var n = parseFloat(value);
    if (min !== null && min !== '' && min !== undefined && n < parseFloat(min)) return { code: 'number_min', limit: min };
    if (max !== null && max !== '' && max !== undefined && n > parseFloat(max)) return { code: 'number_max', limit: max };
    return null;
  }
  function message(problem) {
    var text = problem.code === 'number_min' ? said('number_min', 'The number must be at least :limit.') : problem.code === 'number_max' ? said('number_max', 'The number must be at most :limit.') : said('number_invalid', 'Type a number, like 25 or 2.5.');
    return text.replace(':limit', problem.limit === undefined ? '' : problem.limit);
  }
  function holder(input) { var wrap = input.closest && input.closest('.pnl-stepper, .pnl-rangefield__num'); return wrap || input; }
  function show(input, problem) {
    var note = input.__numericNote;
    input.classList.toggle('is-invalid', !!problem);
    if (problem) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
    if (input.setCustomValidity) input.setCustomValidity(problem ? message(problem) : '');
    if (!problem) { if (note) { note.remove(); input.__numericNote = null; } return; }
    if (!note) {
      note = document.createElement('span'); note.className = 'pnl-error'; note.setAttribute('role', 'alert');
      var at = holder(input); if (at.parentNode) at.parentNode.insertBefore(note, at.nextSibling);
      input.__numericNote = note;
    }
    note.textContent = message(problem);
  }
  function validate(input) {
    var problem = check(input.value, input.getAttribute('min'), input.getAttribute('max'));
    show(input, problem);
    return problem === null;
  }
  function upgrade(input) {
    if (input.type !== 'number' || input.hasAttribute('data-keep-number')) return;
    var step = input.getAttribute('step'), min = input.getAttribute('min');
    input.setAttribute('data-numeric', '');
    var whole = (step === null || /^\d+$/.test(step)) && min !== null && min !== '' && parseFloat(min) >= 0;   // no sign, no point: the digits keyboard
    if (!input.hasAttribute('inputmode')) input.setAttribute('inputmode', whole ? 'numeric' : 'decimal');
    input.setAttribute('autocomplete', input.getAttribute('autocomplete') || 'off');
    var v = input.value;
    input.type = 'text';
    if (input.value !== v) input.value = v;
  }
  function bindAll() { document.querySelectorAll('input[type=number]').forEach(upgrade); }
  document.addEventListener('input', function (e) {
    var t = e.target;
    if (!t || !t.hasAttribute || !t.hasAttribute('data-numeric')) return;
    var c = latin(t.value);
    if (c !== t.value) t.value = c;   // the digits only: the length is the same, so the caret stays
    if (t.classList.contains('is-invalid')) validate(t);   // an error clears as soon as it is put right
  }, true);
  document.addEventListener('change', function (e) {
    var t = e.target;
    if (t && t.hasAttribute && t.hasAttribute('data-numeric')) validate(t);
  }, true);
  document.addEventListener('submit', function (e) {
    var form = e.target, bad = null;
    if (!form || !form.querySelectorAll) return;
    form.querySelectorAll('[data-numeric]').forEach(function (f) { if (!validate(f) && !bad) bad = f; });
    if (bad) { e.preventDefault(); e.stopImmediatePropagation(); if (bad.focus) bad.focus(); }
  }, true);
  document.addEventListener('DOMContentLoaded', function () {
    bindAll();
    var timer = null;
    new MutationObserver(function () { clearTimeout(timer); timer = setTimeout(bindAll, 30); }).observe(document.body, { childList: true, subtree: true });
  });
  document.addEventListener('pjax:end', bindAll);
  window.PanelNumbers = { latin: latin, check: check, validate: validate };
})();

/* ---- <x-panel.user-picker>: [data-user-picker="lookup url"] holds a text input [data-up-uid] (the UID the admin types), a hidden input [data-up-id]
        (users.id, filled only from the server's answer) and a card [data-up-card] that shows the picture, name and UID of the person found, or says
        there is none. The lookup is GET url?uid=; the form's save checks the pair again (rule PanelUser). Texts come from data-t-loading / -missing / -error. ---- */
(function () {
  'use strict';
  function build(card, user) {
    card.textContent = '';
    var av = document.createElement('span'), who = document.createElement('span'), name = document.createElement('strong'), uid = document.createElement('span');
    av.className = 'pnl-av';
    if (user.avatar) { var img = document.createElement('img'); img.src = user.avatar; img.alt = ''; av.appendChild(img); }
    else av.textContent = (user.name || '?').charAt(0).toUpperCase();
    who.className = 'pnl-userpick__who';
    name.textContent = user.name || '';
    uid.textContent = 'UID ' + user.uid; uid.setAttribute('dir', 'ltr');
    who.appendChild(name); who.appendChild(uid);
    card.appendChild(av); card.appendChild(who);
  }
  function say(card, state, text) {
    card.hidden = false; card.textContent = text;
    card.classList.remove('is-found', 'is-missing', 'is-loading');
    card.classList.add('is-' + state);
  }
  function init(box) {
    if (box.__userPicker) return;
    box.__userPicker = true;
    var input = box.querySelector('[data-up-uid]'), hidden = box.querySelector('[data-up-id]'), card = box.querySelector('[data-up-card]');
    if (!input || !hidden || !card) return;
    var timer = null, seq = 0, last = input.value.trim();
    function setId(v) { if (hidden.value !== String(v)) { hidden.value = v; hidden.dispatchEvent(new Event('change', { bubbles: true })); } }
    function look() {
      var typed = input.value.trim(), mine = ++seq;
      setId('');
      if (typed === '') { card.hidden = true; card.textContent = ''; return; }
      say(card, 'loading', box.getAttribute('data-t-loading'));
      fetch(box.getAttribute('data-user-picker') + '?uid=' + encodeURIComponent(typed), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { if (!r.ok) throw new Error('status'); return r.json(); })
        .then(function (data) {
          if (mine !== seq) return;
          if (data && data.user && data.user.id) {
            setId(data.user.id); build(card, data.user);
            card.classList.remove('is-missing', 'is-loading'); card.classList.add('is-found'); card.hidden = false;
          } else say(card, 'missing', box.getAttribute('data-t-missing'));
        })
        .catch(function () { if (mine === seq) say(card, 'missing', box.getAttribute('data-t-error')); });
    }
    input.addEventListener('input', function () { var v = input.value.trim(); if (v === last) return; last = v; clearTimeout(timer); setId(''); timer = setTimeout(look, 300); });
    // a form that starts with a person keeps the card the server drew; one that starts with a typed UID and no person (a failed save) looks it up again
    if (input.value.trim() !== '' && hidden.value === '') look();
    else if (!card.classList.contains('is-found') && hidden.value !== '') card.classList.add('is-found');
  }
  function bindAll() { document.querySelectorAll('[data-user-picker]').forEach(init); }
  window.PanelUserPicker = { init: init };
  document.addEventListener('DOMContentLoaded', bindAll);
  document.addEventListener('pjax:end', bindAll);
  document.addEventListener('DOMContentLoaded', function () {
    var timer = null;
    new MutationObserver(function () { clearTimeout(timer); timer = setTimeout(bindAll, 50); }).observe(document.body, { childList: true, subtree: true });
  });
})();

/* ---- <div data-locale-switch data-base-locale="x"> (Form's translatable forms): the form shows the base language's inputs and, beside them, the language of
        the tab that is chosen. Every .locale-input-wrap[data-locale] of the form follows, the ones a script adds later too. ---- */
(function () {
  'use strict';
  function apply(form) {
    var base = form.dataset.baseLocale, active = form.dataset.activeLocale || base;
    form.querySelectorAll('.locale-input-wrap[data-locale]').forEach(function (wrap) {
      var show = wrap.dataset.locale === base || wrap.dataset.locale === active;
      if (wrap.hidden === show) wrap.hidden = !show;
    });
    form.dataset.localeSecond = active !== base ? '1' : '';
  }
  function init(bar) {
    var form = bar.closest('form');
    if (!form || form.__localeSwitch) return;
    form.__localeSwitch = true;
    form.classList.add('has-locale-tabs');
    form.dataset.baseLocale = bar.dataset.baseLocale;
    form.dataset.activeLocale = bar.dataset.baseLocale;
    apply(form);
    new MutationObserver(function () { apply(form); }).observe(form, { childList: true, subtree: true });
    bar.addEventListener('click', function (e) {
      var tab = e.target.closest('[data-locale]');
      if (!tab || !bar.contains(tab)) return;
      form.dataset.activeLocale = tab.dataset.locale;
      bar.querySelectorAll('[data-locale]').forEach(function (t) {
        t.classList.toggle('is-active', t === tab);
        t.setAttribute('aria-selected', t === tab ? 'true' : 'false');
      });
      apply(form);
    });
  }
  function bindAll() { document.querySelectorAll('[data-locale-switch]').forEach(init); }
  document.addEventListener('DOMContentLoaded', bindAll);
  document.addEventListener('pjax:end', bindAll);
  if (window.jQuery) window.jQuery(document).on('pjax:complete', bindAll);
})();


// ---- <x-panel.notification-preview live>: the phone card follows the form's fields (title, body, image, link) while the admin types.
(function () {
  function src(root, part) { var n = root.getAttribute('data-src-' + part); return n ? (document.querySelector('[name="' + n + '"]')) : null; }
  function set(root, part, text, hint) {
    var el = root.querySelector('[data-np="' + part + '"]'); if (!el) return;
    el.textContent = text || hint || ''; el.classList.toggle('is-hint', !text);
  }
  function refresh(root) {
    var t = src(root, 'title'), b = src(root, 'body'), i = src(root, 'image'), l = src(root, 'link');
    set(root, 'title', t ? t.value.trim() : '', root.getAttribute('data-hint-title'));
    set(root, 'body', b ? b.value.trim() : '', root.getAttribute('data-hint-body'));
    var img = root.querySelector('img[data-np="image"]');
    if (img && i && i.files && i.files[0] && /^image\//.test(i.files[0].type)) {
      if (img.__url) URL.revokeObjectURL(img.__url);
      img.__url = URL.createObjectURL(i.files[0]); img.src = img.__url; img.hidden = false;
    }
    var link = root.querySelector('[data-np="link"]');
    if (link && l) { var v = l.value.trim(); link.hidden = !v; var bdi = link.querySelector('bdi'); if (bdi) bdi.textContent = v; }
  }
  function all() { document.querySelectorAll('[data-notifprev]').forEach(refresh); }
  document.addEventListener('input', all, true);
  document.addEventListener('change', all, true);
  if (window.jQuery) window.jQuery(document).on('change', all);
  document.addEventListener('DOMContentLoaded', all);
})();

/* ---- <x-panel.variable-chips>: a click puts the chip's {variable} at the cursor of the last text field touched inside the same [data-var-scope] ---- */
(function () {
  var last = null;
  document.addEventListener('focusin', function (e) {
    var t = e.target;
    if (t && t.matches && t.matches('input[type=text],input:not([type]),textarea') && t.closest('[data-var-scope]')) last = t;
  });
  document.addEventListener('click', function (e) {
    var chip = e.target.closest && e.target.closest('[data-var-chips] .pnl-varchip');
    if (!chip) return;
    var scope = chip.closest('[data-var-scope]');
    var field = last && scope && scope.contains(last) ? last : (scope && scope.querySelector('textarea, input[type=text]'));
    if (!field) return;
    var text = chip.getAttribute('data-insert'), from = field.selectionStart, to = field.selectionEnd;
    if (typeof from !== 'number') { from = to = field.value.length; }
    field.value = field.value.slice(0, from) + text + field.value.slice(to);
    field.focus();
    field.setSelectionRange(from + text.length, from + text.length);
    field.dispatchEvent(new Event('input', {bubbles: true}));
  });
})();
/* end variable-chips */

/* ---- <x-panel.email-preview>: the server draws the email (subject + html) from the named form fields; refreshed shortly after each change ---- */
(function () {
  var timers = new WeakMap();
  /* the frame is as tall as the email in it (no scripts run in it; allow-same-origin only lets this page measure it) */
  function fit(frame) { try { var d = frame.contentDocument; var h = d && d.body ? d.body.scrollHeight + 2 * (parseInt(getComputedStyle(d.body).marginTop, 10) || 0) : 0; if (h > 0) frame.style.height = h + 'px'; } catch (err) {} }
  function frameOf(box) { return box.querySelector('[data-ep=frame]'); }
  function show(box, res) {
    var frame = frameOf(box), subject = box.querySelector('[data-ep=subject]');
    if (subject) subject.textContent = res.subject || '';
    if (frame) {
      frame.onload = function () { fit(frame); };
      frame.srcdoc = res.html || '';
      var field = box.getAttribute('data-logo-field'), input = field && document.querySelector('input[type=file][name="' + field + '"]');
      if (input && input.files && input.files[0]) {
        var url = URL.createObjectURL(input.files[0]);
        frame.onload = function () { var img = frame.contentDocument && frame.contentDocument.querySelector('img'); if (img) img.src = url; fit(frame); };
      }
    }
  }
  function refresh(box) {
    if (!window.jQuery || !box.getAttribute('data-url')) return;
    var data = {_token: window.LA ? LA.token : ''};
    box.getAttribute('data-fields').split(',').forEach(function (name) {
      var el = document.querySelector('[name="' + name + '"]');
      if (el) data[name] = el.value;
    });
    jQuery.ajax({method: 'POST', url: box.getAttribute('data-url'), data: data, success: function (res) { show(box, res || {}); },
      error: function () { if (window.adminToast) window.adminToast({type: 'error', message: box.getAttribute('data-error') || ''}); }});
  }
  function schedule(box) { clearTimeout(timers.get(box)); timers.set(box, setTimeout(function () { refresh(box); }, 350)); }
  function all() { document.querySelectorAll('[data-emailprev]').forEach(function (box) {
    var names = box.getAttribute('data-fields').split(',');
    if (!box.__ready) { box.__ready = true; refresh(box); }
    box.__names = names;
  }); }
  function onChange(e) {
    var name = e.target && e.target.name;
    if (!name) return;
    document.querySelectorAll('[data-emailprev]').forEach(function (box) {
      if ((box.__names || []).indexOf(name) >= 0 || name === box.getAttribute('data-logo-field')) schedule(box);
    });
  }
  document.addEventListener('input', onChange, true);
  document.addEventListener('change', onChange, true);
  /* a frame drawn inside a hidden tab has no height yet: measure it when a tab is opened */
  document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('.pnl-tab[data-pane]')) setTimeout(function () { document.querySelectorAll('[data-ep=frame]').forEach(fit); }, 50); });
  document.addEventListener('DOMContentLoaded', all);
  if (window.jQuery) window.jQuery(document).on('pjax:end', all);
})();
/* end email-preview */
/* ---- The cover carousel (x-panel.cover-carousel): the arrows and the dots scroll the track one picture at a time; the dots follow a swipe too. ---- */
(function () {
  'use strict';
  function track(box) { return box.querySelector('.pnl-cover__track'); }
  function index(t) { return Math.round(Math.abs(t.scrollLeft) / (t.clientWidth || 1)); }
  function show(box, i) {
    var t = track(box);
    var n = t.children.length;
    i = Math.max(0, Math.min(n - 1, i));
    var sign = getComputedStyle(t).direction === 'rtl' ? -1 : 1;
    t.scrollTo({ left: sign * i * t.clientWidth, behavior: 'smooth' });
  }
  document.addEventListener('click', function (e) {
    var go = e.target.closest('[data-cover-go]');
    var dot = e.target.closest('[data-cover-dot]');
    var btn = go || dot;
    if (!btn) return;
    var box = btn.closest('[data-pnl-cover]');
    if (!box) return;
    e.preventDefault();
    if (btn.getAttribute('aria-disabled') === 'true') return;
    show(box, go ? index(track(box)) + parseInt(go.getAttribute('data-cover-go'), 10) : parseInt(dot.getAttribute('data-cover-dot'), 10));
  });
  document.addEventListener('keydown', function (e) {
    var t = e.target.closest && e.target.closest('.pnl-cover__track');
    if (!t || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
    var rtl = getComputedStyle(t).direction === 'rtl';
    e.preventDefault();
    show(t.parentNode, index(t) + ((e.key === 'ArrowRight') !== rtl ? 1 : -1));
  });
  /* scroll does not bubble: listen in the capture phase */
  document.addEventListener('scroll', function (e) {
    var t = e.target;
    if (!t || !t.classList || !t.classList.contains('pnl-cover__track')) return;
    var i = index(t);
    var last = t.children.length - 1;
    t.parentNode.querySelectorAll('[data-cover-go]').forEach(function (g) {
      var off = parseInt(g.getAttribute('data-cover-go'), 10) < 0 ? i <= 0 : i >= last;
      if (off) g.setAttribute('aria-disabled', 'true'); else g.removeAttribute('aria-disabled');
    });
    t.parentNode.querySelectorAll('[data-cover-dot]').forEach(function (d, k) {
      d.classList.toggle('is-active', k === i);
      if (k === i) d.setAttribute('aria-current', 'true'); else d.removeAttribute('aria-current');
    });
  }, true);
})();
/* end cover-carousel */

/* ---- <x-panel.repeater>: the one add / remove / order of rows for the whole panel. A row is [data-repeater-row] inside [data-repeater-rows]; the row to add is the
   <template data-repeater-template> (its __INDEX__ becomes a number no other row has). After every change the names are renumbered name[0], name[1]... in the order on screen,
   so the server saves the order the admin sees, and a change event goes up so the form's save bar knows. Order: the handle (drag) or the two arrows (keyboard, touch). */
(function () {
  'use strict';
  function rowsOf(box) {
    return [].slice.call(box.querySelector('[data-repeater-rows]').children).filter(function (r) { return r.hasAttribute('data-repeater-row'); });
  }
  function sync(box) {
    var name = box.getAttribute('data-name'), rows = rowsOf(box);
    var min = parseInt(box.getAttribute('data-min'), 10) || 1, max = parseInt(box.getAttribute('data-max'), 10) || 0;
    rows.forEach(function (row, i) {
      row.querySelectorAll('[name]').forEach(function (f) {
        var n = f.getAttribute('name');
        f.setAttribute('name', name + '[' + i + ']' + n.slice(n.indexOf(']') + 1));
      });
      var up = row.querySelector('[data-repeater-up]'), down = row.querySelector('[data-repeater-down]'), del = row.querySelector('[data-repeater-remove]');
      if (up) up.disabled = i === 0;
      if (down) down.disabled = i === rows.length - 1;
      if (del) del.disabled = rows.length <= min;
    });
    var add = box.querySelector('[data-repeater-add]');
    if (add) add.disabled = max > 0 && rows.length >= max;
  }
  function changed(box) {
    sync(box);
    box.dispatchEvent(new Event('change', {bubbles: true}));
  }
  function addRow(box) {
    var tpl = box.querySelector('[data-repeater-template]'), list = box.querySelector('[data-repeater-rows]');
    var max = parseInt(box.getAttribute('data-max'), 10) || 0;
    if (max > 0 && rowsOf(box).length >= max) return;
    box._seq = (box._seq || rowsOf(box).length) + 1;
    var holder = document.createElement('template');
    holder.innerHTML = tpl.innerHTML.replace(/__INDEX__/g, 'n' + box._seq).trim();
    var row = holder.content.firstElementChild;
    list.appendChild(row);
    changed(box);
    var first = row.querySelector('input:not([type=hidden]), select');
    if (first) first.focus();
  }
  document.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('[data-repeater-add], [data-repeater-remove], [data-repeater-up], [data-repeater-down]');
    if (!t || t.disabled) return;
    var box = t.closest('[data-repeater]');
    if (!box) return;
    e.preventDefault();
    var row = t.closest('[data-repeater-row]');
    if (t.hasAttribute('data-repeater-add')) { addRow(box); return; }
    if (!row) return;
    if (t.hasAttribute('data-repeater-remove')) {
      if (rowsOf(box).length <= (parseInt(box.getAttribute('data-min'), 10) || 1)) return;
      row.remove();
    } else if (t.hasAttribute('data-repeater-up')) {
      if (row.previousElementSibling) row.parentNode.insertBefore(row, row.previousElementSibling);
    } else if (row.nextElementSibling) {
      row.parentNode.insertBefore(row.nextElementSibling, row);
    }
    changed(box);
  });
  // drag by the handle: only the handle makes the row draggable, so the text boxes inside keep their own selection
  var dragging = null;
  document.addEventListener('mousedown', function (e) {
    var h = e.target.closest && e.target.closest('[data-repeater-handle]');
    if (h) h.closest('[data-repeater-row]').draggable = true;
  });
  document.addEventListener('mouseup', function () {
    if (!dragging) document.querySelectorAll('[data-repeater-row][draggable=true]').forEach(function (r) { r.draggable = false; });
  });
  document.addEventListener('dragstart', function (e) {
    var row = e.target.closest && e.target.closest('[data-repeater-row]');
    if (!row || !row.draggable) return;
    dragging = row;
    row.classList.add('is-dragging');
    if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); }
  });
  document.addEventListener('dragover', function (e) {
    if (!dragging) return;
    var over = e.target.closest && e.target.closest('[data-repeater-row]');
    if (!over || over === dragging || over.parentNode !== dragging.parentNode) return;
    e.preventDefault();
    var r = over.getBoundingClientRect(), after = e.clientY > r.top + r.height / 2;
    over.parentNode.insertBefore(dragging, after ? over.nextElementSibling : over);
  });
  document.addEventListener('dragend', function () {
    if (!dragging) return;
    var box = dragging.closest('[data-repeater]');
    dragging.classList.remove('is-dragging'); dragging.draggable = false; dragging = null;
    if (box) changed(box);
  });
  function boot() { document.querySelectorAll('[data-repeater]').forEach(sync); }
  boot();
  document.addEventListener('DOMContentLoaded', boot);
  document.addEventListener('pjax:end', boot);
})();
/* end repeater */
/* person/flag cell: the full name and caption as the hover title (the cell cuts a long one with an ellipsis); textContent, so nothing is parsed */
(function () {
  'use strict';
  document.addEventListener('mouseover', function (e) {
    var t = e.target && e.target.closest ? e.target.closest('.pnl-ucell__name, .pnl-ucell__ids') : null;
    if (t && !t.hasAttribute('title')) t.setAttribute('title', t.textContent.trim());
  });
})();
