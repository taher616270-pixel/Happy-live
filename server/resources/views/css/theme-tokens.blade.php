{{-- ============================================================
     UNIFIED ADMIN THEME — single source of truth
     Loaded LAST in <head> so it wins the cascade over the legacy
     dynamic-style / dark_mode / admin.css layers. Light and dark
     are the SAME selectors reading the SAME tokens; only the token
     values change between modes. Toggle persists in localStorage.
     ============================================================ --}}

@include('css.theme-token-values')

{{-- Apply saved theme synchronously (before paint) to avoid a flash. --}}
<script>
    (function () {
        try {
            var saved = localStorage.getItem('admin-theme');
            if (!saved) { saved = 'dark'; } // preserve current default
            var root = document.documentElement;
            if (saved === 'dark') { root.classList.add('dark-mode'); }
            else { root.classList.remove('dark-mode'); }
        } catch (e) { document.documentElement.classList.add('dark-mode'); }
    })();
</script>

<style>
    /* ==================================================================
       CORE SURFACES — token-driven, work identically in both modes
       ================================================================== */
    body,
    .skin-black-light .wrapper,
    .skin-black-light .content-wrapper {
        background-color: var(--app-bg) !important;
        background-image: none !important;
        color: var(--text-primary) !important;
    }

    /* Cards / boxes — the scaffold (AdminLTE) + Bootstrap ships many card-like
       component classes each with a hardcoded white. Normalize them ALL here in
       one place so any page — present or future — inherits the themed surface
       instead of leaking white. This is the general layer the panel needs. */
    .box,
    .card,
    .panel,
    .panel-default,
    .well,
    .list-group,
    .list-group-item,
    .modal-content,
    .popover,
    .nav-tabs-custom {
        background: var(--surface) !important;
        color: var(--text-primary) !important;
        border-color: var(--border) !important;
        box-shadow: var(--shadow-card) !important;
    }
    .card-header,
    .card-footer,
    .panel-heading,
    .panel-footer,
    .list-group-item {
        background: var(--surface-raised) !important;
        color: var(--text-primary) !important;
        border-color: var(--border) !important;
    }
    .card-body,
    .card-title,
    .card-text,
    .panel-body,
    .panel-title { color: var(--text-primary) !important; background: transparent !important; }
    .box .box-header,
    .box .box-header .box-title { color: var(--text-primary) !important; }
    .box-header.with-border { border-bottom: 1px solid var(--border) !important; }
    .box-footer { border-top: 1px solid var(--border) !important; background: transparent !important; }

    /* ==================================================================
       TABLES
       ================================================================== */
    /* One table. `.data-table` is the panel's own (profile pages, widgets, detail tables, the settings pages); `.table` is Bootstrap's and
       `.grid-table` laravel-admin's. They share the colours; `.data-table` also carries the geometry. A screen that needs a table uses
       these classes. It does not add a `.xx-table` of its own: NoLocalTableStylesTest counts the local table rules per file and the
       count only goes down. Tokens only, so light/dark follow the theme; `start` and the logical margin keep it right in RTL. */
    .table,
    .grid-table,
    .data-table {
        background: var(--surface) !important;
        color: var(--text-primary) !important;
        box-shadow: none !important;
    }
    .table > thead > tr > th,
    .table thead th,
    .grid-table thead th,
    .data-table th {
        background: var(--table-head-bg) !important;
        color: var(--text-primary) !important;
        border-bottom: 1px solid var(--border) !important;
    }
    .table > tbody > tr > td,
    .table tbody td,
    .data-table td { color: var(--text-primary) !important; border-top: 1px solid var(--border) !important; }

    .table-striped > tbody > tr:nth-of-type(odd),
    .table tbody tr:nth-child(odd),
    .table tbody tr:nth-child(odd) > td { background: var(--row-odd) !important; }
    .table-striped > tbody > tr:nth-of-type(even),
    .table tbody tr:nth-child(even),
    .table tbody tr:nth-child(even) > td { background: var(--row-even) !important; }

    .table-hover > tbody > tr:hover,
    .table tbody tr:hover,
    .table tbody tr:hover > td { background: var(--row-hover) !important; color: var(--text-primary) !important; }

    .data-table { width: 100%; border-collapse: collapse; }
    .data-table th,
    .data-table td { padding: 12px 16px; text-align: start; vertical-align: middle; }
    .data-table th { font-size: 12px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; white-space: nowrap; }
    .data-table th i { margin-inline-end: 6px; font-size: 13px; }
    .data-table td { font-size: 13px; }
    .data-table tr:first-child > td { border-top: 0 !important; }
    .data-table tbody tr { transition: background .15s; }
    .data-table tbody tr:nth-child(odd) > td { background: var(--row-odd) !important; }
    .data-table tbody tr:nth-child(even) > td { background: var(--row-even) !important; }
    .data-table tbody tr:hover > td { background: var(--row-hover) !important; }

    /* The empty state of a table: an icon and a line of text in the middle of the box. */
    .empty-table {
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px;
        margin: 15px 0; padding: 30px;
        background: var(--surface); color: var(--text-secondary); border-radius: var(--radius-sm);
    }
    .empty-table i { font-size: 40px; }
    .empty-table p { margin: 0; font-size: 14px; }

    .table-responsive { border-color: var(--border) !important; }

    /* ==================================================================
       FORMS & INPUTS
       ================================================================== */
    form,
    .form-horizontal,
    .box-body { background: transparent !important; color: var(--text-primary) !important; }

    .form-control,
    input[type="text"], input[type="password"], input[type="email"],
    input[type="number"], input[type="search"], input[type="url"],
    input[type="tel"], input[type="date"], input[type="datetime-local"],
    textarea, select {
        background-color: var(--input-bg) !important;
        color: var(--input-text) !important;
        border: 1px solid var(--input-border) !important;
    }
    .form-control:focus,
    input:focus, textarea:focus, select:focus {
        border-color: var(--accent-edge) !important;
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent-edge) 22%, transparent) !important;
    }
    ::placeholder { color: var(--placeholder) !important; opacity: 1; }
    .control-label, label, .form-group > label { color: var(--text-primary) !important; }
    .help-block, .text-muted, small { color: var(--text-secondary) !important; }

    /* Native <select> + its OPTIONS (the open list). The browser renders
       <option> from UA/select colors — it does NOT reliably inherit — so the
       open list showed black-on-dark and unselected options were invisible. Legacy dynamic-style also ships a rule that gave the options
       a fixed text colour, which stayed the same in dark. Set BOTH select and option explicitly from the tokens so
       the list is readable in both modes. Loaded last → wins the cascade. */
    select,
    select > option,
    select optgroup {
        background-color: var(--input-bg) !important;
        color: var(--input-text) !important;
    }

    /* ==================================================================
       TABS
       ================================================================== */
    .nav-tabs-custom,
    .nav-tabs-custom > .tab-content,
    .tab-content { background: var(--surface) !important; color: var(--text-primary) !important; }
    .nav-tabs { border-bottom: 1px solid var(--border) !important; }
    .nav-tabs > li > a { color: var(--text-secondary) !important; }
    .nav-tabs > li.active > a,
    .nav-tabs > li.active > a:focus,
    .nav-tabs > li.active > a:hover {
        background: var(--surface) !important;
        color: var(--text-primary) !important;
        border-color: var(--border) var(--border) transparent !important;
    }
    .nav-tabs-custom > .nav-tabs > li.active { border-top-color: var(--accent-edge) !important; }

    /* A field inside a fieldset (Form::fieldset wraps its fields in .collapse) is not a child of .col-md-12, so the
       two-column grid rules of the legacy layer never reached it: the text input kept the 185px table width of its
       input-group while the textarea beside it filled the column (seen on the official messages form). Every
       field of a horizontal form fills its column, whatever wraps it. */
    .form-horizontal .fields-group .form-group .input-group { display: flex !important; width: 100% !important; }
    .form-horizontal .fields-group .form-group .input-group > .form-control { flex: 1 1 auto; width: auto !important; min-width: 0; }
    .form-horizontal .fields-group .form-group .input-group > .input-group-addon,
    .form-horizontal .fields-group .form-group .input-group > .input-group-btn { flex: 0 0 auto; width: auto; display: flex; align-items: center; }
    .form-horizontal .fields-group .form-group > [class*="col-sm-"] > .form-control,
    .form-horizontal .fields-group .form-group > [class*="col-sm-"] > .select2-container { width: 100% !important; }
    .form-horizontal .fields-group .form-group { min-width: 0; }

    /* ==================================================================
       PAGINATION / DROPDOWNS / MODALS
       ================================================================== */
    .pagination > li > a,
    .pagination > li > span {
        background: var(--surface) !important;
        border: 1px solid var(--border) !important;
        color: var(--text-primary) !important;
    }
    .pagination > li > a:hover { background: var(--row-hover) !important; }
    .pagination > .active > a,
    .pagination > .active > a:focus,
    .pagination > .active > a:hover,
    .pagination > .active > span {
        background: var(--btn-accent-bg) !important;
        border-color: var(--btn-accent-bg) !important;
        color: var(--on-btn-accent) !important;
    }

    .dropdown-menu {
        background: var(--surface) !important;
        border: 1px solid var(--border) !important;
        box-shadow: var(--shadow-card) !important;
    }
    .dropdown-menu > li > a { color: var(--text-primary) !important; }
    .dropdown-menu > li > a:hover { background: var(--row-hover) !important; }
    .dropdown-menu .divider { background-color: var(--border) !important; }

    .modal-content { background: var(--surface) !important; color: var(--text-primary) !important; }
    .modal-header, .modal-footer { border-color: var(--border) !important; }

    /* ==================================================================
       CUSTOM / JS DROPDOWNS — select2, bootstrap-select, generic .dropdown.
       These render their own popup DOM (often appended to <body>, outside
       .content-wrapper) so they must be themed globally, not page-scoped,
       or the open list leaks its scaffold colors.
       Navbar select2 stays handled by select_menu_style.
       ================================================================== */
    .select2-container--default .select2-selection--single,
    .select2-container--default .select2-selection--multiple {
        background: var(--input-bg) !important;
        border: 1px solid var(--input-border) !important;
        color: var(--input-text) !important;
    }
    .select2-selection__rendered,
    .select2-selection__placeholder,
    .select2-results__option { color: var(--input-text) !important; }
    .select2-dropdown,
    .select2-search--dropdown { background: var(--surface) !important; border: 1px solid var(--border) !important; }
    .select2-search__field { background: var(--input-bg) !important; color: var(--input-text) !important; border: 1px solid var(--input-border) !important; }
    .select2-results__option[aria-selected="true"] { background: var(--accent-pill) !important; color: var(--text-primary) !important; }
    .select2-container--default .select2-results__option--highlighted[aria-selected] { background: var(--accent) !important; color: var(--accent-contrast) !important; }

    /* bootstrap-select + generic Bootstrap .dropdown popups */
    .bootstrap-select .dropdown-menu,
    .dropdown-item {
        background: var(--surface) !important;
        color: var(--text-primary) !important;
    }
    .dropdown-item:hover,
    .dropdown-item:focus,
    .bootstrap-select .dropdown-menu li a:hover { background: var(--row-hover) !important; color: var(--text-primary) !important; }
    .dropdown-item.active,
    .dropdown-item:active { background: var(--accent) !important; color: var(--accent-contrast) !important; }

    /* ==================================================================
       CUSTOM SETTINGS PAGES (cp-settings / *-settings shared vocabulary)
       These blades ship page-embedded style blocks with hardcoded white cards
       and dark text and NO .dark-mode coverage, so their cards stayed
       white-on-dark. Fixing the shared class names
       here (theme-tokens loads last) covers every settings page at once
       instead of patching them one by one.
       ================================================================== */
    .settings-content,
    .settings-sidebar,
    .field-card,
    .feature-description-container,
    .settings-page-card {
        background: var(--surface) !important;
        border-color: var(--border) !important;
        color: var(--text-primary) !important;
        box-shadow: var(--shadow-card) !important;
    }
    /* Inner surfaces sit one step down from the card */
    .settings-content form,
    .field-card-icon {
        background: var(--surface-raised) !important;
        border-color: var(--border) !important;
    }
    .settings-content h2,
    .settings-section h2,
    .field-card-header label,
    .feature-description-container h4 { color: var(--text-primary) !important; }
    .section-desc,
    .feature-description-container .external-content,
    .settings-content .external-content { color: var(--text-secondary) !important; }
    /* Settings side menu buttons follow the theme; active keeps the accent */
    .settings-menu button {
        background: var(--surface-raised) !important;
        border-color: var(--border) !important;
        color: var(--text-primary) !important;
    }
    .settings-menu button:hover { background: var(--row-hover) !important; }
    .settings-menu button.active {
        background: var(--accent) !important;
        border-color: var(--accent) !important;
        color: var(--accent-contrast) !important;
    }

    /* ==================================================================
       DASHBOARD WIDGETS
       ================================================================== */
    .small-box { background: var(--surface) !important; color: var(--text-primary) !important; border: 1px solid var(--border) !important; box-shadow: var(--shadow-card) !important; }
    .small-box h3, .small-box p { color: var(--text-primary) !important; }
    .small-box .icon { color: var(--text-muted) !important; opacity: .5; }
    .info-box { background: var(--surface) !important; color: var(--text-primary) !important; box-shadow: var(--shadow-card) !important; }
    .info-box-content { color: var(--text-primary) !important; }

    /* ==================================================================
       BUTTONS — accent-consistent
       ================================================================== */
    /* Every button that used to take the legacy --primary-color (the old brand colour: the dashboard filter funnel, btn-info, the
       social-named grid buttons, row actions) now follows the accent; text is the on-colour token of its fill. */
    /* .btn.btn-x (0,2,0) as well as .btn-x: `.dark-mode label` and `.dark-mode .btn:hover` out-rank a bare class and painted the
       filter label and the hovered buttons with the body text colour on the accent fill. */
    .btn-success, .btn.btn-success, .btn-primary, .btn.btn-primary, .btn-info, .btn.btn-info, .btn-dropbox, .btn.btn-dropbox, .btn-twitter, .btn.btn-twitter, .btn-instagram, .btn.btn-instagram, .btn-action, .btn.btn-action {
        background: var(--btn-accent-bg) !important; border-color: var(--btn-accent-bg) !important; color: var(--on-btn-accent) !important;
    }
    .btn-success:hover, .btn.btn-success:hover, .btn-primary:hover, .btn.btn-primary:hover, .btn-info:hover, .btn.btn-info:hover, .btn-dropbox:hover, .btn.btn-dropbox:hover, .btn-twitter:hover, .btn.btn-twitter:hover, .btn-instagram:hover, .btn.btn-instagram:hover, .btn-action:hover, .btn.btn-action:hover, .btn-success:focus, .btn.btn-success:focus, .btn-primary:focus, .btn.btn-primary:focus, .btn-info:focus, .btn.btn-info:focus, .btn-dropbox:focus, .btn.btn-dropbox:focus, .btn-twitter:focus, .btn.btn-twitter:focus, .btn-instagram:focus, .btn.btn-instagram:focus, .btn-action:focus, .btn.btn-action:focus, .btn-success.active, .btn.btn-success.active, .btn-primary.active, .btn.btn-primary.active, .btn-info.active, .btn.btn-info.active, .btn-dropbox.active, .btn.btn-dropbox.active, .btn-twitter.active, .btn.btn-twitter.active, .btn-instagram.active, .btn.btn-instagram.active, .btn-action.active, .btn.btn-action.active {
        background: var(--btn-accent-hover) !important; border-color: var(--btn-accent-hover) !important; color: var(--on-btn-accent) !important;
    }
    .btn-warning, .btn.btn-warning { background: var(--btn-warning-bg) !important; border-color: var(--btn-warning-bg) !important; color: var(--on-btn-warning) !important; }
    .btn-warning:hover, .btn-warning:focus, .btn.btn-warning:hover, .btn.btn-warning:focus { background: var(--btn-warning-hover) !important; color: var(--on-btn-warning) !important; }
    .btn-danger, .btn.btn-danger { background: var(--btn-danger-bg) !important; border-color: var(--btn-danger-bg) !important; color: var(--on-btn-danger) !important; }
    .btn-danger:hover, .btn-danger:focus, .btn.btn-danger:hover, .btn.btn-danger:focus { background: var(--btn-danger-hover) !important; color: var(--on-btn-danger) !important; }
    /* A bare <button class="btn"> (no variant) is accent-filled by the plain `button` rule, so its hover is the accent pair too. */
    button.btn:not(.btn-default):not(.btn-secondary):not(.btn-success):not(.btn-primary):not(.btn-info):not(.btn-danger):not(.btn-warning):not(.btn-link):hover,
    button.btn:not(.btn-default):not(.btn-secondary):not(.btn-success):not(.btn-primary):not(.btn-info):not(.btn-danger):not(.btn-warning):not(.btn-link):focus {
        background: var(--btn-accent-hover) !important; color: var(--on-btn-accent) !important;
    }

    /* A button a feature paints inline with the raw tone (style="background-color: var(--success)") takes the AA pair of that tone: the raw green and amber
       were 3.2:1 under white text. Colours stay in the tokens; the feature's markup is untouched. */
    .btn[style*="var(--success)"] { background-color: var(--btn-success-bg) !important; border-color: var(--btn-success-bg) !important; color: var(--on-btn-success) !important; }
    .btn[style*="var(--warning)"] { background-color: var(--btn-warning-bg) !important; border-color: var(--btn-warning-bg) !important; color: var(--on-btn-warning) !important; }

    /* The one gap between neighbours, also for the markup laravel-admin still draws itself (form buttons, tab lists, button rows) */
    .btn + .btn, a.btn + a.btn, .btn + a.btn, a.btn + .btn { margin-inline-start: var(--gap-inline); }
    .btn-group > .btn + .btn, .btn-group > .btn + .btn-group, .btn-group-vertical > .btn + .btn, .input-group-btn > .btn + .btn, .grid-toolbar .btn + .btn, .dropdown-menu .btn + .btn { margin-inline-start: 0; }
    .nav-tabs { display: flex; flex-wrap: wrap; gap: var(--gap-inline); }
    .nav-tabs > li { float: none; }

    /* Neutral buttons: .btn-default, .btn-secondary and a bare .btn. The hover text is the same token as the resting text
       (the legacy black and grey hover colours are gone, and ButtonTextContrastTest keeps them out). */
    .btn-default, .btn.btn-default, .btn-secondary, .btn.btn-secondary {
        background: var(--btn-neutral-bg) !important;
        border: 1px solid var(--border-strong) !important;
        color: var(--on-btn-neutral) !important;
    }
    .btn-default:hover, .btn.btn-default:hover, .btn-secondary:hover, .btn.btn-secondary:hover,
    .btn-default:focus, .btn.btn-default:focus, .btn-secondary:focus, .btn.btn-secondary:focus { background: var(--btn-neutral-hover) !important; color: var(--on-btn-neutral) !important; }

    /* Sane, quiet scrollbars everywhere (kills the neon animated 24px bar) */
    * { scrollbar-width: thin; scrollbar-color: var(--border-strong) transparent; }
    ::-webkit-scrollbar { width: 10px !important; height: 10px !important; }
    ::-webkit-scrollbar-track { background: transparent !important; box-shadow: none !important; border: none !important; margin: 0 !important; }
    ::-webkit-scrollbar-thumb { background: var(--border-strong) !important; border-radius: 8px !important; box-shadow: none !important; animation: none !important; }
    ::-webkit-scrollbar-thumb:hover { background: var(--text-muted) !important; }

    /* ==================================================================
       LETTER AVATAR (Task B) — first initial on a stable colored circle
       ================================================================== */
    .letter-avatar {
        background: var(--bg);
        display: inline-flex !important;
        align-items: center;
        justify-content: center;
        color: var(--on-color) !important;
        font-weight: 700;
        text-transform: uppercase;
        border-radius: 50%;
        line-height: 1;
        overflow: hidden;
        vertical-align: middle;
    }
    .user-image.letter-avatar { width: 30px; height: 30px; font-size: 13px; }
    .user-header .letter-avatar,
    .sidebar .user-panel .letter-avatar,
    img.img-circle.letter-avatar { width: 90px; height: 90px; font-size: 36px; }

    /* ==================================================================
       Universal text safety net for DARK (scoped; never touches light)
       Legacy dark_mode already forces white on most nodes; keep parity
       for late-loaded nodes without leaking into light mode.
       ================================================================== */
    .dark-mode .box-title,
    .dark-mode .box-header,
    .dark-mode h1, .dark-mode h2, .dark-mode h3,
    .dark-mode h4, .dark-mode h5, .dark-mode label { color: var(--text-primary) !important; }

    /* A heading in a filled box, alert or callout is printed in the text of that fill (the engine sets it on the box; the rules above would give
       it the page's text colour), and the active item of a dropdown in the text of the accent. */
    .box.box-solid.box-primary > .box-header, .box.box-solid.box-primary > .box-header .box-title { color: var(--on-accent) !important; }
    .box.box-solid.box-info > .box-header, .box.box-solid.box-info > .box-header .box-title { color: var(--on-info) !important; }
    .box.box-solid.box-success > .box-header, .box.box-solid.box-success > .box-header .box-title { color: var(--on-success) !important; }
    .callout h4, .alert h4, .dark-mode .callout h4, .dark-mode .alert h4 { color: inherit !important; }
    .dropdown-menu > .active > a, .dropdown-menu > .active > a:hover, .dropdown-menu > .active > a:focus { background: var(--accent) !important; color: var(--on-accent) !important; }

    /* ==================================================================
       MENU ORDER (admin/auth/menu, laravel-admin's nestable tree): a row per item
       on the raised surface, the title readable, the uri as a secondary line that
       truncates, the edit/delete icons visible in both schemes ("the links are not visible in dark").
       ================================================================== */
    .dd { max-width: none; }
    .dd-list .dd-list { padding-inline-start: 28px; }
    .dd-item > .dd-handle {
        display: flex !important; align-items: center; gap: 8px; min-height: 44px; margin: 4px 0; padding: 8px 12px !important;
        background: var(--surface-raised) !important; color: var(--text-primary) !important;
        border: 1px solid var(--border) !important; border-radius: var(--radius-sm); cursor: move; font-size: var(--fs-sm);
    }
    .dd-item > .dd-handle:hover { border-color: var(--border-strong) !important; background: var(--row-hover) !important; }
    .dd-item > .dd-handle > i.fa:first-child { flex: 0 0 20px; text-align: center; color: var(--text-secondary); }
    .dd-item > .dd-handle > strong { color: var(--text-primary); font-weight: var(--fw-semibold); white-space: nowrap; }
    .dd-item > .dd-handle > a.dd-nodrag { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text-secondary) !important; font-size: var(--fs-xs); direction: ltr; unicode-bidi: isolate; text-align: start; }
    .dd-item > .dd-handle > a.dd-nodrag:hover { color: var(--accent-text) !important; text-decoration: underline; }
    .dd-item > .dd-handle > .pull-right.dd-nodrag { flex: 0 0 auto; display: inline-flex; gap: 4px; margin-inline-start: auto; float: none !important; }
    .dd-item > .dd-handle > .pull-right.dd-nodrag a { display: inline-grid; place-items: center; width: 32px; height: 32px; border-radius: var(--radius-sm); color: var(--text-secondary) !important; }
    .dd-item > .dd-handle > .pull-right.dd-nodrag a:hover { background: var(--tint-2); color: var(--text-primary) !important; }
    .dd-item > .dd-handle > .pull-right.dd-nodrag a.tree_branch_delete:hover { color: var(--danger-text) !important; }
    .dd-item > button { position: absolute; top: 12px; inset-inline-start: -2px; width: 20px; height: 20px; margin: 0; background: transparent; color: var(--text-secondary); }
    .dd-item > button + .dd-handle { padding-inline-start: 26px !important; }
    .dd-placeholder, .dd-empty { background: var(--accent-soft); border: 1px dashed var(--accent); border-radius: var(--radius-sm); }
    .dd-dragel > .dd-item > .dd-handle { box-shadow: var(--shadow-pop); }
    @media (max-width: 720px) {
        .dd-item > .dd-handle > a.dd-nodrag { display: none; }
        .dd-list .dd-list { padding-inline-start: 16px; }
    }

    /* ==================================================================
       GRID (laravel-admin) ON THE KIT: vendor/admin/grid/table.blade.php draws every grid as a flush kit card (toolbar,
       filter, rows, foot). These rules dress what laravel-admin prints inside (its buttons, filter fields, paginator) in the
       kit's shapes, so a grid screen needs no CSS of its own. Zebra rows are retired: hairlines + hover.
       ================================================================== */
    .grid-box { margin-bottom: 24px; }
    .grid-toolbar { gap: 8px 12px; }
    .grid-toolbar .pnl-card__title { margin-inline-end: 8px; }
    .grid-toolbar__tools, .grid-toolbar__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .grid-toolbar .btn, .grid-toolbar .btn-group > .btn {
        display: inline-flex; align-items: center; gap: 8px; height: var(--ctl-h); padding: 0 14px; border-radius: var(--radius-sm) !important;
        font-size: var(--fs-md); font-weight: var(--fw-semibold); line-height: 1; border: 1px solid var(--border-strong) !important;
        background: var(--surface) !important; color: var(--text-primary) !important; box-shadow: none !important; text-shadow: none !important;
    }
    .grid-toolbar .btn:hover { background: var(--surface-sunken) !important; }
    .grid-toolbar .btn-success, .grid-toolbar .btn-primary {
        background: var(--btn-accent-bg) !important; color: var(--on-btn-accent) !important; border-color: transparent !important;
    }
    .grid-toolbar .btn-success:hover, .grid-toolbar .btn-primary:hover { background: var(--btn-accent-hover) !important; }
    .grid-toolbar .btn-danger, .grid-toolbar .btn-warning { background: var(--surface) !important; color: var(--danger-text) !important; border-color: var(--border-strong) !important; }
    .grid-toolbar .btn-danger:hover, .grid-toolbar .btn-warning:hover { background: color-mix(in srgb, var(--danger) 10%, transparent) !important; }
    .grid-toolbar .btn-sm, .grid-toolbar .btn-xs { height: var(--ctl-h-sm); padding: 0 10px; font-size: var(--fs-sm); }
    .grid-toolbar .btn-group:not(.pnl-batch-btn) { display: inline-flex; gap: 0; }
    .grid-toolbar .pnl-batch-btn { display: none; gap: 0; }   /* the batch group shows only once a row is ticked (laravel-admin sets display:block inline) */
    .grid-toolbar .pnl-batch-btn[style*="block"] { display: inline-flex !important; }
    .grid-toolbar .btn-group > .btn + .btn { margin-inline-start: -1px; }
    .grid-toolbar .dropdown-menu { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-md); box-shadow: var(--shadow-pop); padding: 6px; }
    .grid-toolbar .dropdown-menu > li > a { color: var(--text-primary) !important; border-radius: 6px; padding: 8px 10px; font-size: var(--fs-sm); }
    .grid-toolbar .dropdown-menu > li > a:hover { background: var(--row-hover) !important; }
    /* the rows */
    .grid-box .pnl-table thead th { background: var(--table-head-bg) !important; color: var(--text-secondary) !important; font-size: var(--fs-xs); font-weight: var(--fw-semibold); text-transform: none !important; letter-spacing: 0; padding: 10px 16px; border-bottom: 1px solid var(--border) !important; border-top: 0 !important; }
    .grid-box .pnl-table thead th a, .grid-box .pnl-table thead th i { color: var(--text-secondary) !important; }
    .grid-box .pnl-table tbody td { padding: 12px 16px; border-top: 0 !important; border-bottom: 1px solid var(--border) !important; vertical-align: middle; font-size: var(--fs-sm); }
    .grid-box .pnl-table tbody tr:last-child td { border-bottom: 0 !important; }
    .grid-box .pnl-table tbody tr:nth-child(odd) > td, .grid-box .pnl-table tbody tr:nth-child(even) > td { background: transparent !important; }
    .grid-box .pnl-table tbody tr:hover > td { background: var(--row-hover) !important; }
    .grid-box .pnl-table .btn-xs, .grid-box .pnl-table .btn-sm { height: var(--ctl-h-sm); display: inline-flex; align-items: center; gap: 6px; padding: 0 10px; border-radius: var(--radius-sm); font-size: var(--fs-xs); font-weight: var(--fw-semibold); }
    .grid-box .empty-table, .grid-box .empty-grid { padding: 40px 20px; }
    /* the foot: count, per-page, pager as the kit's pager */
    .grid-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
    .grid-foot .pull-right, .grid-foot .pull-left { float: none !important; }
    .grid-foot .control-label { margin: 0 !important; font-weight: var(--fw-regular) !important; color: var(--text-secondary); display: inline-flex; align-items: center; gap: 6px; }
    .grid-foot select.input-sm { height: var(--ctl-h-sm); border: 1px solid var(--input-border); border-radius: var(--radius-sm); background: var(--input-bg); color: var(--input-text); padding: 0 8px; font-size: var(--fs-sm); }
    .grid-foot .pagination { display: inline-flex; gap: 4px; margin: 0 !important; }
    .grid-foot .pagination > li > a, .grid-foot .pagination > li > span {
        display: grid; place-items: center; min-width: var(--ctl-h-sm); height: var(--ctl-h-sm); padding: 0 8px; margin: 0; border-radius: var(--radius-sm) !important;
        border: 1px solid var(--border) !important; background: var(--surface) !important; color: var(--text-primary) !important; font-size: var(--fs-sm); font-weight: var(--fw-semibold); float: none;
    }
    .grid-foot .pagination > li > a:hover { background: var(--row-hover) !important; }
    .grid-foot .pagination > .active > span { background: var(--btn-accent-bg) !important; border-color: var(--btn-accent-bg) !important; color: var(--on-btn-accent) !important; }
    .grid-foot .pagination > .disabled > span { opacity: .45; }
    @media (max-width: 720px) {
        .grid-toolbar { padding: 12px; }
        /* a phone packs the toolbar: the search box takes its own row, the tools, the Filters button and the actions share the next one */
        .grid-toolbar__tools { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .grid-toolbar__tools .btn-group { flex: 0 0 auto; }
        .grid-toolbar__tools .btn-group { margin: 0 !important; }
        .grid-toolbar__sp, .pnl-toolbar__sp { display: none; }
        .grid-toolbar__actions { display: flex; gap: 8px; flex: 1 1 auto; }
        .grid-toolbar__actions .btn-group, .grid-toolbar__actions .column-selector { float: none !important; margin: 0 !important; }
        .grid-toolbar__actions .grid-create-btn { margin-inline-start: auto !important; }
        .grid-box .pnl-table--stack thead { display: none; }
        .grid-box .pnl-table--stack, .grid-box .pnl-table--stack tbody, .grid-box .pnl-table--stack tr, .grid-box .pnl-table--stack td { display: block; width: 100%; }
        .grid-box .pnl-table--stack tr { padding: 12px 16px; border-bottom: 1px solid var(--border); }
        .grid-box .pnl-table--stack tbody tr:last-child { border-bottom: 0; }
        .grid-box .pnl-table--stack tbody td { border-bottom: 0 !important; }
        .grid-box .pnl-table--stack td { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 6px 0 !important; border: 0 !important; text-align: end; }
        .grid-box .pnl-table--stack td[data-label]:not([data-label=""])::before { content: attr(data-label); flex: 0 0 auto; font-size: var(--fs-xs); color: var(--text-secondary); text-align: start; }
        .grid-box .pnl-table--stack tbody tr:hover > td { background: transparent !important; }
        .grid-box .pnl-table--stack td.column-__row_selector__, .grid-box .pnl-table--stack td.column-id { justify-content: flex-start; text-align: start; }
        /* the row's actions sit at the row's corner, on the first line, with no label (the kit's .w-act rule, for the grid's own actions cell) */
        .grid-box .pnl-table--stack td.column-__actions__ { position: absolute; top: 8px; inset-inline-end: 8px; width: auto; padding: 0 !important; }
        .grid-box .pnl-table--stack td.column-__actions__::before { display: none; }
        .grid-box .pnl-table--stack tr:has(> td.column-__actions__) > td:first-child { padding-inline-end: 48px !important; }
        .grid-box .pnl-table--stack tr:has(> td.column-__actions__) > td:first-child:not(.column-id):not(.column-__row_selector__) { justify-content: flex-start; text-align: start; }
        .grid-box .pnl-table--stack tr:has(> td.column-__actions__) > td:first-child:not(.column-id):not(.column-__row_selector__)::before { display: none; }
        .grid-foot { justify-content: center; }
    }
</style>

{{-- Toggle behaviour: flip class, persist, keep icon in sync. Rebinds on pjax. --}}
<script>
    (function () {
        function currentIsDark() { return document.documentElement.classList.contains('dark-mode'); }
        function apply(theme) {
            var root = document.documentElement;
            if (theme === 'dark') { root.classList.add('dark-mode'); }
            else { root.classList.remove('dark-mode'); }
            try { localStorage.setItem('admin-theme', theme); } catch (e) {}
        }
        function bind() {
            var btn = document.getElementById('theme-toggle-btn');
            if (!btn || btn.__bound) return;
            btn.__bound = true;
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                apply(currentIsDark() ? 'light' : 'dark');
            });
        }
        if (document.readyState !== 'loading') { bind(); }
        else { document.addEventListener('DOMContentLoaded', bind); }
        document.addEventListener('pjax:complete', bind);
    })();
</script>

@include('css.panel-table')
