{{-- Theme token VALUES only: the light and dark :root blocks. No rule that styles an element. css/theme-tokens.blade.php includes this and
     adds the rules that apply the tokens to the panel; a page that is a whole document of its own (it cannot take the panel stylesheet)
     includes just this, so the components that read the tokens (<x-panel.*>) resolve them without the panel's body/table/button rules
     landing on it.
     Every colour here is the app's palette: the six colours of Settings > App colors, worked out by App\Support\PanelPalette and named
     for the panel by App\Support\PanelTheme (the one place that does it). This file holds no colour value: a colour is emitted from
     PanelTheme, or it is a mix of two tokens written with color-mix(). --}}
@php
    $theme = \App\Support\PanelTheme::tokens();
    $emit = fn (array $set): string => collect($set)->map(fn (string $v, string $k): string => $k . ': ' . $v . ';')->implode("\n        ");
@endphp

<style>
    /* ---------- LIGHT values (default); .light-mode is the same scheme on one element, for a light sample on a dark page (the kit library) ---------- */
    /* color-scheme is the look the browser draws what the page does not style with: a radio or a checkbox that is not checked is a white disc on a dark
       page unless the browser is told the page is dark; the date picker, the autofill, the scrollbar and the native select list follow it too. Each look says
       what its surfaces are (--scheme, worked out in PanelTheme): the light look of a night-blue page is dark, so it is not told by the name of the look */
    :root, .light-mode {
        color-scheme: var(--scheme);
        {!! $emit($theme['light']) !!}
    }

    /* ---------- DARK values (same variables, redefined) ---------- */
    html.dark-mode, .dark-mode {
        color-scheme: var(--scheme);
        {!! $emit($theme['dark']) !!}
    }

    /* ---------- everything worked out from the values above ----------
       Declared on every element that wears a look (the page, a .light-mode sample, a .dark-mode sample), not only on the page: a custom property
       that is a var() of another is worked out where it is declared and its children inherit the answer, so a dark sample inside a light page
       would otherwise read the page's light tints, hovers and chips. */
    :root, .light-mode, .dark-mode {
        --accent-soft:       color-mix(in srgb, var(--accent) 12%, transparent);
        /* the pill of the item the admin is on (the page of the menu, a selected card or row, a chosen option): the brand colour at the share PanelTheme works out so
           the pill is seen on its surface (--accent-pill-share: the 12% of --accent-soft, 18% in the dark look, more for a pale brand; --accent-pill-tone: the brand
           colour, or its edge colour for a brand so pale that no tint of it is seen) */
        --accent-pill:       color-mix(in srgb, var(--accent-pill-tone) var(--accent-pill-share), transparent);

        /* Tone AS TEXT (--accent-text, --success-text, --danger-text, --warning-text, --info-text) is a value above: moved until it reads on every surface. */
        --focus:             var(--accent-text);

        /* Type: Inter for Latin, Cairo for Arabic (Inter has no Arabic glyphs, so Arabic falls through by itself); three weights; nothing under 12px */
        --font-sans:         'Inter', 'Cairo', system-ui, -apple-system, 'Segoe UI', sans-serif;
        --font-mono:         ui-monospace, 'SFMono-Regular', Consolas, monospace;
        --fs-xs: 12px; --fs-sm: 13px; --fs-md: 14px; --fs-lg: 16px; --fs-xl: 20px; --fs-2xl: 28px;
        --fw-regular: 400; --fw-semibold: 600; --fw-bold: 700;
        --lh-tight: 1.25; --lh-body: 1.5; --lh-ar: 1.7;

        /* Spacing (4px grid) and control sizes */
        --sp-1: 4px; --sp-2: 8px; --sp-3: 12px; --sp-4: 16px; --sp-5: 20px; --sp-6: 24px; --sp-8: 32px;
        --ctl-h: 36px; --ctl-h-sm: 32px; --ctl-h-touch: 44px;
        --gap-tabs: var(--sp-6);   /* between two tabs of a strip */
        --z-pop: 1050; --z-drawer: 1100; --z-modal: 1110; --z-toast: 2000; /* one ladder above the shell (header 1030, mobile menu 1040) */
        --gap-inline: var(--sp-2);   /* between any two neighbours: buttons, tabs, filters, badges (nothing sits stuck together) */
        --gap-block: var(--sp-4);

        /* chart palette (six hues of the brand, 3:1 against --surface in both looks) and the avatar fills (the palette's own, the light text on each) */
        --chart-grid: var(--border); --chart-axis: var(--text-secondary);
        --header-h: 60px; --sidebar-w: 256px; --sidebar-w-rail: 72px; --content-max: 1320px; --form-max: 960px;
        --radius-pill:       999px;

        --shadow-card:       0 1px 3px color-mix(in srgb, var(--shadow-ink) 8%, transparent), 0 1px 2px color-mix(in srgb, var(--shadow-ink) 4%, transparent);
        --shadow-pop:        0 10px 24px -6px color-mix(in srgb, var(--shadow-ink) 18%, transparent), 0 2px 6px color-mix(in srgb, var(--shadow-ink) 8%, transparent);

        /* ==============================================================
           DERIVED TOKENS for the standalone profile family
           (entity / user / space profiles). Every value points at a
           BASE token above, so recoloring the panel = editing the base
           tokens only. These are additive and never override the base.
           They resolve correctly in dark automatically, because the base
           tokens they reference are redefined under .dark-mode below.
           ============================================================== */
        --radius:            16px;
        --radius-sm:         8px;
        --radius-md:         12px;
        --radius-lg:         16px;
        --shadow-sm:         0 1px 2px 0 color-mix(in srgb, var(--shadow-ink) 5%, transparent);
        --shadow-md:         0 4px 6px -1px color-mix(in srgb, var(--shadow-ink) 10%, transparent), 0 2px 4px -1px color-mix(in srgb, var(--shadow-ink) 6%, transparent);
        --shadow-lg:         0 10px 15px -3px color-mix(in srgb, var(--shadow-ink) 10%, transparent), 0 4px 6px -2px color-mix(in srgb, var(--shadow-ink) 5%, transparent);

        --page-bg:           var(--app-bg);
        --profile-hairline:  var(--border);
        --profile-subtle-bg: var(--surface-raised);

        --profile-heading:   var(--text-primary);
        --meta-value:        var(--text-primary);
        --meta-label:        var(--text-secondary);
        --profile-muted:     var(--text-secondary);
        --profile-faint:     var(--text-muted);
        --empty-state-fg:    var(--text-muted);

        --meta-chip-bg:      var(--surface-sunken);
        --on-accent:         var(--accent-contrast);
        /* Text that sits on a saturated colored fill (info/success/danger
           badges, brand banner). Near-white in BOTH modes on purpose —
           it's a contrast constant, not a brand identity color. */

        /* Buttons: a fill and the text on it chosen so the pair reaches 4.5:1 (WCAG AA) in this mode. */
        --btn-accent-bg:     var(--accent);
        --row-odd:           var(--surface);
        --row-even:          color-mix(in srgb, var(--surface) 97%, var(--text-primary));
        --row-hover:         var(--app-bg);
        --btn-neutral-bg:    var(--surface-raised);
        --btn-neutral-hover: var(--row-hover);
        --on-btn-neutral:    var(--text-primary);

        /* Brand banner + decorative gradients — all accent-driven so the
           whole profile family carries ONE brand color from one place.
           The info/success variants stay distinct on purpose: they mark
           dashboard stat semantics, not arbitrary rainbow decoration. */
        --profile-banner: linear-gradient(135deg, var(--accent), var(--accent-strong));
        --gradient-1:     linear-gradient(135deg, var(--accent), var(--accent-strong));
        --gradient-2:     linear-gradient(135deg, var(--accent), var(--accent-strong));
        --gradient-3:     linear-gradient(135deg, var(--info), var(--info-strong));
        --gradient-4:     linear-gradient(135deg, var(--success), var(--success-strong));
        --gradient-5:     linear-gradient(135deg, var(--accent), var(--accent-strong));
        --gradient-danger:  linear-gradient(135deg, var(--danger), var(--danger-strong));
        --gradient-warning: linear-gradient(135deg, var(--warning), var(--warning-strong));
        /* the far end of each (--accent-strong, --success-strong ...) is a value of PanelTheme: the text on the fill reads at every point of the line */

        /* Soft semantic chip fills (money / status pills). bg + matching fg. */
        --chip-success-bg: color-mix(in srgb, var(--success) 15%, transparent);
        --chip-success-fg: var(--success-text);
        --chip-danger-bg:  color-mix(in srgb, var(--danger) 15%, transparent);
        --chip-danger-fg:  var(--danger-text);
        --chip-warning-bg: color-mix(in srgb, var(--warning) 16%, transparent);
        --chip-warning-fg: var(--warning-text);
        --chip-info-bg:    color-mix(in srgb, var(--info) 15%, transparent);
        --chip-info-fg:    var(--info-text);
        --chip-neutral-bg: var(--surface-sunken);
        --chip-neutral-fg: var(--text-secondary);

        /* Sidebar follows the theme: light surface in light mode, dark slate in
           dark mode (redefined under .dark-mode below). product decision:
           the menu must be light in light mode like every other surface. */
        --sidebar-border:    var(--border);
        --sidebar-hover:     color-mix(in srgb, var(--sidebar-text) 7%, transparent);
        --sidebar-submenu-bg:var(--surface-sunken);

        /* ---- Legacy variable names: the panel theme. This is the only place these names are defined; the
           header, menu and dynamic-style partials used to repeat the same block and
           the later copy always won, so what is below is what reached the screen.
           Each is a token above, so they follow the six colours in both looks. ---- */
        /* The legacy 'primary' IS the theme accent, in both modes: every consumer of --primary-color (header icons, select2 chips,
           tabs, badges, ~270 rules) follows the six colours and the dark toggle. */
        --primary-color:        var(--accent);
        --text-primary-color:   var(--text-primary);
        --text-secondary-color: var(--text-secondary);
        --box-background-color: var(--surface);
        --primary-hover-alpha:  color-mix(in srgb, var(--accent) 12%, transparent);
        --white:                var(--surface);
        --off-white:            var(--surface-raised);
        --gradient-primary:     linear-gradient(90deg, var(--secondary-color) 0%, var(--primary-color) 100%);
        --gradient-vertical-primary: linear-gradient(180deg, var(--primary-color) 0%, var(--secondary-color) 100%);

        /* Layout constants */
        --sidebar-width:   280px;
        --header-height:   70px;
        --transition:      all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        --crs-transition:  320ms;
        --crs-ease:        cubic-bezier(0.25, 0.8, 0.25, 1);
        --crs-font:        "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;

        /* ---- Aliases for names the dashboard family already USES but that
           nobody ever defined. Before this block every rule that read one of
           them was invalid-at-computed-value-time, so the browser dropped the
           whole declaration: the dashboard "premium" cards rendered with no
           background, no border and no shadow. They are aliases on purpose —
           every one points at a base token above, so the six colours
           still drive them and dark mode still inverts them. Nothing new is
           introduced to the palette. ---- */
        --border-light:    var(--border);
        --gradient-accent: linear-gradient(135deg, var(--accent), var(--accent-strong));
        --shadow-soft:     var(--shadow-card);
        --shadow-glow:     0 0 0 3px var(--accent-soft);
        --shadow-danger:   0 6px 20px color-mix(in srgb, var(--danger) 28%, transparent);

        /* ---- Inverting tints. Screens written for a dark canvas painted
           their soft fills as a white at 6% and their hairlines as
           a black at 8%. Neither inverts: the white one is invisible on a
           light surface and the black one is invisible on a dark one. These
           three are built from --text-primary, which IS the thing that flips,
           so one declaration reads correctly in both modes. ---- */
        --tint-1:          color-mix(in srgb, var(--text-primary)  5%, transparent);
        --tint-2:          color-mix(in srgb, var(--text-primary)  9%, transparent);
        --tint-3:          color-mix(in srgb, var(--text-primary) 15%, transparent);
    }

    /* the few of them that differ in the dark look (declared after the block above: the same specificity, the later wins) */
    html.dark-mode, .dark-mode {
        --accent-soft:       color-mix(in srgb, var(--accent) 18%, transparent);

        --shadow-card:       0 1px 3px color-mix(in srgb, var(--shadow-ink) 40%, transparent), 0 1px 2px color-mix(in srgb, var(--shadow-ink) 30%, transparent);
        --shadow-pop:        0 12px 28px -6px color-mix(in srgb, var(--shadow-ink) 60%, transparent), 0 2px 6px color-mix(in srgb, var(--shadow-ink) 40%, transparent);

        /* the sidebar hover follows the text colour, a step stronger than in the light look */
        --sidebar-hover:     color-mix(in srgb, var(--sidebar-text) 9%, transparent);
    }

    /* Touch: controls grow on a phone-width screen */
    @media (max-width: 720px) {
        :root { --ctl-h: 44px; --ctl-h-sm: 40px; }
    }
</style>
