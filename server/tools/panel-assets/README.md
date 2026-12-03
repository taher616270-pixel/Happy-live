# panel-assets

Builds the admin panel's static CSS/JS into six bundles, written to
`public/build/panel/` and **committed**: the production image has no node.

| bundle     | what                                                                       | where the layout prints it |
|------------|----------------------------------------------------------------------------|----------------------------|
| `css-pre`  | `css/engine-skin.css` (the engine's own skin)                                    | where the first of them was in `Admin::css()` |
| `css-base` | `css/panel-engine.css` (the Bootstrap 3 / AdminLTE vocabulary the engine prints, in tokens), Font Awesome (FA6 + the FA4 font), `css/panel-widgets.css` (date picker, grid switch, menu tree, colour picker, dual list box, inline edit, viewer, check boxes, progress bar) | where `bootstrap.min.css` was |
| `css-ui`   | panel-kit, panel-shell    | after the inline theme styles |
| `head-js`  | jQuery 2.1.4, jquery-ui, panel-lazy, select2, firebase, pusher, viewer, intl-tel-input, admin-utils | `<head>` |
| `body-js`  | bootstrap, slimscroll, AdminLTE app, pjax, nprogress, nestable, toastr, editable, swal, laravel-admin, laravel_admin.js, admin-mobile | end of `<body>` |
| `form-js`  | every form widget's js (laravel-admin registers them all on every page)    | right after `body-js` |

What goes in each bundle is declared once, in `assets.json` (ordered; a CSS
entry can carry a `media`). `App\Admin\Support\PanelAssets` reads the same file
and prints the tags, so no template repeats a file list. Anything a page
registers that no bundle declares keeps loading as a separate file.

## Rebuild

After editing any file listed in `assets.json`, or `assets.json` itself:

    cd tools/panel-assets
    npm install      # first time only
    npm run build    # then commit public/build/panel

`tests/Feature/Admin/PanelAssetsBundleTest.php` fails with the file name when a
source changed without a rebuild. The build is deterministic (content-hash file
names, LF-normalised sources, no timestamps): building twice changes nothing.

JS is minified with esbuild unless the file is already `*.min.js`; CSS likewise,
with `url(...)` re-based to the bundle's folder. `@import` is inlined (and the
imported file is hashed into the manifest too); a remote `@import` is an error. A missing bundle file makes `PanelAssets::tag()` fall back to the
individual files, so a forgotten build is slow, not broken.

## Order matters

Bundles replace files at the position the first of them occupied, so cascade
and script order are unchanged. Do not move a file between bundles without
checking what sat between them in the page.

## No vendor CSS

The panel loads no stylesheet from AdminLTE, Bootstrap or the laravel-admin plugins. What their markup needs is `public/css/panel-engine.css` and
`public/css/panel-widgets.css`, both on the theme tokens (light and dark). A vendor stylesheet that laravel-admin still registers is listed under
`dropped` in `assets.json` with the reason, and `PanelAssets::arrange()` leaves it out. A plugin's script stays in `form-js` while a field of the
engine can still call it; its stylesheet is replaced by a section of `panel-widgets.css`. Changing the Font Awesome files: `node fa6-panel.mjs`.
