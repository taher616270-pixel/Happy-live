/*
 * Admin panel — drawer behavior (<=991px).
 * Complements css/admin-mobile.css. Desktop behavior is untouched.
 */
(function () {
    'use strict';

    var MOBILE_MAX = 991;

    function isMobile() {
        return window.innerWidth <= MOBILE_MAX;
    }

    function getSidebar() {
        return document.querySelector('.main-sidebar');
    }

    function ensureBackdrop() {
        var backdrop = document.querySelector('.mobile-nav-backdrop');
        if (!backdrop) {
            backdrop = document.createElement('div');
            backdrop.className = 'mobile-nav-backdrop';
            document.body.appendChild(backdrop);
            backdrop.addEventListener('click', closeDrawer);
        }
        return backdrop;
    }

    function isOpen() {
        var sidebar = getSidebar();
        return document.body.classList.contains('sidebar-open') ||
            document.body.classList.contains('mobile-nav-open') ||
            (sidebar && sidebar.classList.contains('active'));
    }

    function openDrawer() {
        ensureBackdrop();
        // Add BOTH classes: dynamic-style.blade.php reveals the drawer via
        // `.sidebar-open .main-sidebar { left:0 }` (higher specificity than
        // our own selectors), while our css keys the transform off
        // `mobile-nav-open`. Adding only one leaves the other cascade pinning
        // the sidebar off-screen — the LTR "backdrop shows, menu hidden" bug.
        document.body.classList.add('mobile-nav-open');
        document.body.classList.add('sidebar-open');
        var sidebar = getSidebar();
        if (sidebar) sidebar.classList.add('active');
    }

    function closeDrawer() {
        document.body.classList.remove('mobile-nav-open');
        document.body.classList.remove('sidebar-open');
        var sidebar = getSidebar();
        if (sidebar) sidebar.classList.remove('active');
    }

    function toggleDrawer() {
        if (isOpen()) {
            closeDrawer();
        } else {
            openDrawer();
        }
    }

    document.addEventListener('click', function (e) {
        if (!isMobile()) return;

        var toggle = e.target.closest && e.target.closest('.sidebar-toggle[data-toggle="offcanvas"]');
        if (toggle) {
            // Take full ownership of the toggle on mobile: AdminLTE's offcanvas
            // handler + the two inline listeners in index.blade.php fight each
            // other (they also shift content margins, which mobile CSS zeroes).
            e.preventDefault();
            e.stopImmediatePropagation();
            toggleDrawer();
            return;
        }

        // Navigating from the menu closes the drawer.
        var leaf = e.target.closest && e.target.closest('.main-sidebar a.crs-link.crs-leaf, .main-sidebar .sidebar-menu a[href]');
        if (leaf && isOpen()) {
            closeDrawer();
        }
    }, true);

    // ESC closes (hardware keyboards / accessibility).
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && isMobile() && isOpen()) closeDrawer();
    });

    // Leaving mobile width: clear drawer state so desktop layout is clean.
    window.addEventListener('resize', function () {
        if (!isMobile()) {
            document.body.classList.remove('mobile-nav-open');
        }
    });

    // pjax navigations keep the document alive — make sure the drawer closes.
    if (window.jQuery) {
        window.jQuery(document).on('pjax:start', function () {
            if (isMobile()) closeDrawer();
        });
    }
})();