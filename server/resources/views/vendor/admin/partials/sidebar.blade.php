<aside id="main-sidebar" class="main-sidebar">
    <script src="{{ asset_versioned('js/admin-menu.js') }}"></script>
    <section class="sidebar">
        @php
            use Illuminate\Support\Str;
            $menu = Admin::menu();
            // Hide a panel's own rows (the uri prefix its registration names) from anyone whose account type that panel does not own.
            //
            // `panelOwnsType` asks the routing registry instead of respelling a panel's type.
            $filteredMenu = collect($menu)->filter(function ($item) {
                // a '*' row was never listed to anyone but a panel actor, and a panel actor never sees this tree
                if (($item['uri'] ?? '') === '*') {
                    return false;
                }
                foreach (\App\Http\Middleware\AuthenticateWeb::menuPrefixes() as $portal => $prefix) {
                    if (Str::startsWith($item['uri'] ?? '', $prefix) && !\App\Http\Middleware\AuthenticateWeb::panelOwnsType($portal, Admin::user()->type)) {
                        return false;
                    }
                }
                return true;
            })->values()->all();

            // A closed feature's screens leave the admin menu too (config/feature_screens.php).
            $filteredMenu = app(\App\Features\FeatureScreens::class)->pruneMenuTree($filteredMenu);

            // Helper closures (Octane-safe: variables, not global functions)
            $hasPermission = function($permission) {
                if (Admin::user()->can('*')) {
                    return true;
                }

                if (is_null($permission)) {
                    return true;
                }

                return Admin::user()->can('browse-' . $permission);
            };

            $hasVisibleChildren = function($children) use ($hasPermission) {
                foreach ($children as $child) {
                    if ($hasPermission($child['permission'] ?? null)) {
                        return true;
                    }
                }
                return false;
            };
        @endphp

        <ul class="crs-menu">

            @foreach(app(\App\Admin\Menu\PortalMenu::class)->sections(Admin::user()->type) as $section)
                @include('vendor.admin.partials.portal-menu', ['portal' => $section['portal'], 'items' => $section['items']])
            @endforeach

            @php
                // Feature portal types (post 2026_08_13_120000 unified tokens):
                // these accounts never see the admin_menu tree.
                $adminTypes = \App\Http\Middleware\AuthenticateWeb::registeredTypes();
            @endphp

            @if (!in_array(Admin::user()->type, $adminTypes))
                @each('vendor.admin.partials.menu', $filteredMenu, 'item')
            @endif
        </ul>


    </section>

    <script>
        /*
         * Keep the sidebar visually stable across full page loads.
         * Under Octane the panel navigates with full reloads (X-PJAX is stripped),
         * so the menu re-renders from scratch on every click: scroll resets to top,
         * entry animations replay, then a delayed scrollIntoView jumps back down.
         * This inline block runs synchronously right after the menu markup — before
         * first paint of the content — restoring open sections and scroll position
         * so the user never sees the menu move.
         */
        (function () {
            'use strict';

            var KEY = 'crsMenuState:' + (location.pathname.split('/')[1] || '');
            var aside = document.getElementById('main-sidebar');
            if (!aside) return;

            var section = aside.querySelector('.sidebar');

            function openTreeSilently(tree) {
                tree.classList.add('crs-open');

                var toggle = tree.querySelector(':scope > .crs-toggle');
                if (toggle) toggle.setAttribute('aria-expanded', 'true');

                var submenu = tree.querySelector(':scope > .crs-submenu');
                if (submenu) {
                    submenu.style.transition = 'none';
                    submenu.style.maxHeight = 'none';
                    submenu.style.opacity = '1';
                    submenu.style.transform = 'none';
                }

                var arrow = toggle ? toggle.querySelector('.crs-arrow') : null;
                if (arrow) arrow.style.transition = 'none';

                return { submenu: submenu, arrow: arrow };
            }

            var raw = null;
            try { raw = sessionStorage.getItem(KEY); } catch (e) { /* storage blocked */ }

            if (raw) {
                try {
                    var state = JSON.parse(raw);
                    var trees = aside.querySelectorAll('.crs-tree');
                    var suppressed = [];

                    aside.classList.add('crs-nav-restore');

                    // One section open at a time. The page's own section (the shared matcher in admin-menu.js) is the one
                    // that opens; the sections left open on the previous page are NOT restored next to it. Without a
                    // matching link, at most one saved section per nesting level comes back.
                    var active = window.CrsMenu && window.CrsMenu.findActiveLink ? window.CrsMenu.findActiveLink() : null;
                    var toOpen = [];

                    if (active) {
                        for (var t = active.closest('.crs-tree'); t; t = t.parentElement ? t.parentElement.closest('.crs-tree') : null) {
                            toOpen.push(t);
                        }
                    } else {
                        var seenLevel = {};
                        (state.o || []).forEach(function (index) {
                            var tree = trees[index];
                            if (!tree) return;
                            var level = 0;
                            for (var p = tree.parentElement; p; p = p.parentElement) {
                                if (p.classList && p.classList.contains('crs-submenu')) level++;
                            }
                            if (seenLevel[level]) return;
                            seenLevel[level] = true;
                            toOpen.push(tree);
                        });
                    }

                    toOpen.forEach(function (tree) {
                        suppressed.push(openTreeSilently(tree));
                    });

                    var top = state.s || 0;
                    aside.scrollTop = top;
                    if (section) section.scrollTop = top;

                    window.__crsScrollRestored = true;

                    // Re-enable transitions after the restored frame has painted,
                    // so manual open/close keeps its normal animation.
                    requestAnimationFrame(function () {
                        requestAnimationFrame(function () {
                            suppressed.forEach(function (parts) {
                                if (parts.submenu) parts.submenu.style.removeProperty('transition');
                                if (parts.arrow) parts.arrow.style.removeProperty('transition');
                            });
                        });
                    });
                } catch (e) { /* corrupt state: fall back to default behaviour */ }
            }

            function saveState() {
                var top = Math.max(aside.scrollTop || 0, section ? (section.scrollTop || 0) : 0);
                var open = [];
                var trees = aside.querySelectorAll('.crs-tree');
                for (var i = 0; i < trees.length; i++) {
                    if (trees[i].classList.contains('crs-open')) open.push(i);
                }
                try {
                    sessionStorage.setItem(KEY, JSON.stringify({ s: top, o: open }));
                } catch (e) { /* storage blocked */ }
            }

            // Covers every navigation away from the page (menu links, content links,
            // refresh) and is bfcache-safe.
            window.addEventListener('pagehide', saveState);

            // Menu-link clicks: save immediately and mark the position as known so
            // the active-item auto-centering (admin-menu.js) does not move the menu
            // — also covers the pjax case where the document is kept alive.
            aside.addEventListener('click', function (e) {
                if (e.target && e.target.closest && e.target.closest('a.crs-link.crs-leaf')) {
                    window.__crsScrollRestored = true;
                    saveState();
                }
            }, true);
        })();
    </script>
</aside>
