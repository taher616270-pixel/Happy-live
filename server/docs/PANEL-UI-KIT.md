# Panel UI Kit

> Design rule: the panel is built from **one component per concern, with declared variants**. A feature uses the component by name from Blade, with no CSS of its own and no component of its own. The tokens live in `resources/views/css/theme-token-values.blade.php`, the CSS in `public/css/panel-kit.css` (the `css-ui` bundle), and the only script is `public/js/panel-kit.js` (the `body-js` bundle).

**Rules:** the panel wears the app palette (the six colours of Settings > App colors, light and dark, App\Support\PanelTheme); no colour is typed in a view, stylesheet or script of the panel, nor in one of a feature that is open; a closed feature has the number written for it in PanelHasNoFixedColorsTest, and the numbers only go down (the test reads `*.blade.php`, `*.css`, `*.js` and `*.html` files: a hex, rgb()/hsl()/lab()/oklch()/color(), a keyword such as red, a system colour such as Highlight, a fixed-colour class such as bg-white, in the value of a colour property or in the expression that sets one; **PHP is not read**: a colour typed in a `.php` file that prints a page, a style or an e-mail is seen by no guard). One reader decides what a colour is, `Tests\Support\FixedColours` (its header lists what it reads and what it leaves); a feature's own guard should call it instead of keeping a list of names and functions of its own, and until it does it reads its own list as well. Fonts are Inter (Latin) and Cairo (Arabic). Sizes: 12 (label/hint/th/badge) · 13 (table cell/description) · 14 (body/field/button/tab) · 16 (card title) · 20 (h1) · 28 (stat value) — nothing below 12. All directions use logical properties (RTL is automatic). Acceptance: a screenshot at 390 / 768 / 1366 in light and dark, no horizontal scroll, tables become cards under 720px, forms are a single column on mobile.

**Text on a flat fill** is the token of that fill, never one constant: `--on-accent` on the brand colour, `--on-success` / `--on-danger` / `--on-warning` / `--on-info` on a tone, `--surface` on a grey or ink fill (a default badge, a `kbd`); `--on-color` is the near-white of the app's dark surfaces only (an avatar, a scrim). The fill with the pointer over it or pressed is a token as well (`--btn-accent-hover`, `--btn-accent-active`, `--btn-danger-hover`, `--btn-warning-hover`): it moves away from its text (PanelTheme::away), so the pair never reads worse than at rest. A tone or the brand colour written as text is `--accent-text`, `--success-text`, `--danger-text`, `--warning-text`, `--info-text` (moved until it reads on every surface and on its own tint). PanelStylesheetsReadTheTextOfEachFillTest and PanelTokensReadForAnySixTest keep the rules and the numbers; the guard PanelHasNoFixedColorsTest also refuses `rgb()`, `hsl()` and a colour name. **A gradient** starts at a fill and ends at that tone's `--accent-strong` / `--success-strong` / `--info-strong` / `--danger-strong` / `--warning-strong` (a value of PanelTheme: the deeper tone while the text on the fill still reads on it, else moved away from the text): the text of the fill reads at every point of the line (PanelGradientsReadTheirTextTest). **The brand colour** is what the fills, pills, lines and active texts are drawn with (`--accent`, `--accent-soft`, `--accent-text`, `--accent-edge`): the palette's own, unless it cannot be told from the page and the card (a colour difference under 20: white on white), and then the text colour carries it, so an active item, a tab and the primary button are always seen, whatever primary is typed (PanelBrandIsSeenForAnySixTest). **The item the admin is on** (the page of the menu, a tab, a selected card or row, a chosen option) is a line, a pill and a text of its own tokens: `--accent-edge` (3:1 on the page: the brand colour, or its edge colour when it is too pale to be a line), `--accent-pill` (`--accent-pill-tone` at `--accent-pill-share`: the soft tint, stronger until it is seen on its surface, 1.12:1) and `--active-text` (7:1 on the pill and not paler than the secondary text). A state is never drawn with the raw `--accent`, `--accent-soft` or `--accent-text` (PanelActiveItemIsSeenForAnySixTest reads the rules and measures them for any six). `color-scheme` is declared with the tokens, one per look, and it is what the surfaces of the look are, not its name (`--scheme`, worked out in PanelTheme: the light look of a night-blue page is dark), so the controls the browser draws itself (a radio, a checkbox, a date picker, a scrollbar) follow the look (PanelLooksAreToldToTheBrowserTest).

Components are called as `x-panel.<name>` (the `panel` namespace is `resources/views/components/panel/`). The components (table below):

| Component | Variants (props) | Slots |
|---|---|---|
| `button` | `variant` primary\|secondary\|ghost\|danger · `size` sm 32\|default 36\|lg 44\|icon · `block` · `icon` · `href` · `type` · `loading` · `disabled` | the text |
| `badge` | `tone` neutral\|accent\|success\|danger\|warning\|info · `dot` · `variant` pill\|overlay\|corner · `href` | the text |
| `stat-card` | `label` · `value` · `tone` accent\|success\|warning\|danger\|info\|neutral (colours the icon only, the number stays neutral) · `icon` or `image` · `variant` card\|chip · `size` default\|lg (spans two columns, one per page) · `:spark="[…]"` (7–30 numbers, a small trend line in the tail) · `:bars="[…]"` (2–30 numbers, small columns in the same place; wins over spark) · `periods` + `icon` (the icon leads the label) · inside `stat-grid`: `dense` (6 cards or more: two columns on mobile) · `delta` (+12 / -3) · `invert` · `hint` · `href` · `more` · `loading` · `value-id`/`value-class`/`value-attrs` | the value (instead of `value`) |
| `card` | `title` · `subtitle` · `icon` · `flush` · `variant` default\|muted\|interactive (+`href`: the whole card is a link) · `tone` accent\|success\|warning\|danger (a 3px bar on the start edge for an alert) · `title-for` | `lead` (instead of the icon) · `actions` · the body · `foot` |
| `empty` | `title` · `icon` · `variant` none\|filtered (+`clear`, a link that clears the filters)\|error (+`retry`, a retry link) — the states of an empty list | the text · `action` |
| `page-head` | `title` · `description` · `:crumbs="['Users' => url, 'Create']"` | `actions` |
| `tabs` + `tab` | tabs: `label` · `variant` underline (pages and settings) | pill (switching a view inside a page only, not navigation) · `wrap` (many tabs fold into rows instead of scrolling sideways).\| pill (switching a view inside a page only, not navigation). tab: `href` (a link) or `pane` (the id of the pane it opens) · `icon` · `active` · `badge` | the text |
| `tab-page` | `place` (a PanelSlots place whose entries are feature tabs) · `base` (`key => ['label','icon']`, the page's own tabs) · `label` — the strip and the body of the tab named by `?tab=`; no strip while only one tab exists | the body of the page's own tabs |
| `table` | `title` · `density` default\|compact · `mobile` stack\|scroll | `toolbar` · `actions` · the body (`<table class="pnl-table">` with `<td data-label>`) · `foot` |
| `user-cell` | `user` · `href` · `uid` | — |
| `menu` | `label` · `up` · `size` | `trigger` (kebab by default) · the `<a>`/`<button>` items (+ `class="danger"` and `<hr>`) |
| `form-section` | `title` · `description` · `icon` · `columns` 1\|2 — one card at the column width, the settings page too (no side column for the title and description) | the fields · `foot` |
| `field` | `label` · `for` · `hint` · `error` · `required` · `span` | the control (`<input class="pnl-input">` / `<div class="pnl-selectwrap"><select class="pnl-select">` / `<textarea class="pnl-textarea">`) |
| `switch-item` | `id` · `label` · `description` · `checked` · `name` · `value` · `disabled` | — |
| `save-bar` | `cancel` (a link) · `message` · `more` true\|false\|`['edit','new']` (after-save 1\|2) · `attached` (the bar closes the card right before it: a settings form = a card + its bar) — "unsaved changes" / "saving…" and the leave warning come for free | — |
| `error-summary` | `items` `[['message','target']]` — above the form after a failed save, links to the fields and focus on the first error | — |
| `alert` | `tone` info\|success\|warning\|danger (the icon follows the tone: info = an info icon) · `icon` | the text; it has 16px under it (none inside a form grid, whose gap is the room, nor as the last thing of a box), so a page writes no margin of its own |
| `drawer` | `id` · `title` · `size` sm\|md · `open` — opened by any element with `data-drawer="id"` | the body · `foot` |
| `chart-card` | `title` · `canvas` · `height` sm\|md\|lg · `icon` · `subtitle` | `header` (control) · `legend` |
| `data-table` | `columns` (`key => label` or `['label','num','class','sort','trunc']`: `trunc` => true or a number of characters cuts a long text with an ellipsis on one line) · `rows` (a list or a Laravel paginator: the pager draws itself) · `per-page` `[20,50,100]` · `density` · `mobile` stack\|scroll · `empty-title`/`empty-text`/`empty-icon` | `toolbar` · `actions` · `empty` · `foot` · the body (instead of `columns`: write `<thead>/<tbody>` by hand) |
| `pagination` | `paginator` · `per-page` — "Showing 21 to 40 of 248" + rows per page + a pager (7 items at most) | — |
| `detail-list` | `items` (`[label, value, kind]`; kind: text\|number\|id (copy)\|badge `[text, tone]`\|link `[text, url]`\|bool\|long) · `columns` 1\|2\|3 — empty shows "—" | extra rows |
| `profile-header` | `variant` a free modifier name (`square` is the one the kit draws) · `cover` · `avatar` · `title` · `verified` · `meta` `[[icon, text, ltr]]` · `badges` `[[text, tone]]` · `number` (ID) · `identity` `[[label, value]]` · `covers` (a list, drawn as `cover-carousel`) · `stats` (4 at most) | `actions` · `meta-items` · `badge-items` |
| `user-identity` | `id` (the ID) · `extra` `[[label, value]]` (the lines an add-on gives, from the slot `profile.identity`) | - |
| `cover-carousel` | `images` (a list of links, each through `SafeUrl`) · `alt` | - |
| `timeline` | `items` (`time`, `title`, `body`, `tone` accent\|success\|warning\|danger\|neutral, `by`, `avatar`) — grouped by day · `more` (a "show older" link) · `empty-title` | — |
| `code` | `text` (or the slot) · `block` · `lang` (JSON, .env, cURL) · `copy` · `wrap` — always LTR and mono | the text |
| `lang-tabs` | `name` (`name[code]`) · `label` · `languages` (default: the enabled languages by name) · `values` · `errors` `[code => message]` · `names` `[code => field name]` (when the table has a column per language) · `hint` — for long content only; each textarea takes the direction of its language | `tools` (an AI translate button) |
| `color-field` | `name` · `value` (#RGB / #RRGGBB) · `label` · `presets` `[hex => name]` · `hint` · `error` · `required` · `placeholder` (the colour shown while the field is empty) · `contrast` (false for a colour that carries no text: a page, a border, a gradient dot — no verdict and no preview button) · `label-for` (the field name when there is no label) · slot (a button beside the hex) — the contrast verdict is mandatory (light text ≥ 4.5 / dark text / rejected) from `AccentButton::verdict()`, judged by the two texts of the palette (`PanelTheme::textOnFill()`: the text-on-colour role and the text colour of Settings > App colors; no colour is typed in the field) | — |
| `file-field` | `name` · `label` · `image` · `accept` · `multiple` · `max` (bytes, checked before upload) · `hint` (the limits) · `files` (a link, or link => delete button name) · `error` · `required` — replaces `image-upload` | — |
| `bubble` | `side` in\|out (the other party on the start side, us on the end side in the accent colour) · `author` · `time` · `image` (opens in a tab) — one message of a conversation; inside `.pnl-thread__messages` | the text (escaped) |
| `choices` + `option-card` | choices: `name` · `options` `[value => label]` or `[value => [label, description]]` · `value` · `type` radio\|checkbox · `cards`. option-card: `name` · `value` · `title` · `description` · `type` · `checked` · `icon` | — |
| `image-slot` | an image the admin can replace: `label` · `name` (the file field name) · `is-default` (a "default" badge until they upload their own) · `reset-form` (the id of a form that restores the default, after a confirmation) · `hint` · `sr-label`; the slot = the current image; several of them inside `.pnl-imgslots` | — |
| `fold` | a row that opens to show its fields (`<details>`): `title` · `open`; the slot = the body | — |
| `repeater` | the ONE way to take "many rows of the same thing" (the fields of a method, the levels of a target, the sections of a form): `name` (letters, digits, `_`: rows post as `name[0][key]`, `name[1][key]`... in screen order) · `fields` (`key`, `type` text\|number\|select\|hidden, `label`, `options`, `default`, `maxlength`, `min`, `max`, `step`, `required`, `translate` `[table, field]` = the link to the translation page of a saved row, which needs `id`) · `rows` (the saved rows; old input wins) · `min` (default 1: starts with one row, the last cannot be removed) · `max` · `addLabel` · `label` · `hint`. Add, remove, move up/down and drag by the handle are in panel-kit.js. Save with `App\Support\Panel\RepeaterRows::from($request->input('name'), [keys], 'decidingKey')` (order kept, empty rows dropped; the deciding key is the first key that is not `id`, and `id` itself is refused). **The `id` of a row comes from the browser: always pass the rows through `RepeaterRows::own($rows, $idsOfThisEntity)` before saving, or a posted id of another entity's row updates that row (IDOR).** No page writes its own add-row or `BLANK_*` rows: `PanelRepeaterRatchetTest` | — |
| `copy-field` | a read-only value + a copy button (a link/webhook/key handed to another place): `value` · `label` · `hint` · `id` — the button is `[data-copy-from]` (panel-kit.js); and a switch that saves its form when it changes: `data-autosubmit` on the input | — |
| `remote-select` | pick one out of thousands (a user/account/record), searching a URL while you type: `url` · `name` · `id` · `placeholder` · `query` (the search parameter name, default q) · `params` (fixed parameters) · `min` · `selected` (`[id, text]`) — run by `panel-kit.js`, and inside a modal the list opens within it; `window.PanelRemoteSelect.reset(el)` / `.set(el, id, text)` | — |
| `user-picker` | choose a user by the **UID the app shows** (the admin never sees `users.id`): `name` (the hidden field that posts `users.id`; the typed UID posts as `{name}_uid`) · `id` · `placeholder` · `selected` (a User or a user id the form starts with) · `required` · `url` — shows the picture, name and UID of the person found, or says none; run by `panel-kit.js` against `GET admin/panel-user-lookup?uid=` (panel accounts only, throttled, returns `id,name,uid,avatar`). **The server must validate it**, see below | — |
| `color-input` | a colour as a **HEX code**: `name` · `id` · `value` · `placeholder` · `required` — the code is always in view and takes a paste (`#RGB`, `RGB`, `#RRGGBB`, `RRGGBB`), the swatch opens the kit's picker (colour square, hue slider, HEX field, eyedropper where the browser has one), never the browser's RGB one; both follow each other and the posted value is `#RRGGBB`. `color-field` (contrast verdict, presets, alpha) opens the same picker. Validate with `new \App\Admin\Rules\PanelHexColor()` | — |
| `range-field` | a number with a slider (a percentage/strength): `label` · `name` · `id` · `min` `max` `step` `value` · `unit` · `hint`; the number is what is sent and the two follow each other (`[data-range-for]` in panel-kit.js); slot `note` = a line under the field that the page script fills | — |
| `chip-group` | `chips` `[[label, value, remove link]]` · `clear` (a "clear all" link) — the row of active filters | — |
| `steps` | a form in steps: `steps` `[[label, hint, pane]]` (or labels) · `current` (1-based, 0 = none under way) · `stacked` (one under the other, text in full: instructions) · `label` — without panes the server draws one step per request; with a pane id per step the kit's script shows that pane and hides the others (`data-steps-next` / `data-steps-back` buttons inside `.pnl-stepsform`, a done step is clickable, an invalid field stops the move forward) | — |
| `progress` | a measured bar (a quota, an upload, completeness): `value` 0–100 · `label` · `tone` accent\|success\|warning\|danger · `hint` · `show-value` | — |
| `find` | **search and filter in one place per table**: `action` · `search` (the search box name; null = no search) · `value` · `placeholder` · `chips` · `clear` · `keep` (screen parameters that stay on submit) · `id` — a search box + a "Filters" button (with the active count), the filter fields in a panel that opens under it with "Apply" and "Reset" buttons, and the active filters as removable chips. The search box belongs to the filters form (`form=`) so one submit sends both. A laravel-admin grid draws it by itself from `quickSearch()` and `filter()` (`vendor/admin/grid/table.blade.php` + `App\Admin\Support\GridFind`) — a screen writes no search bar and no second filter; a Blade screen puts the fields in the slot | the fields (`.filter-field` or any field) |

**An amount in a table cell:** `KitCell::amount($n, $iconUrl = null, $alt = '')` draws the number in Latin digits with thousands separators (always left to right) and, when `$iconUrl` passes `SafeUrl`, a small currency icon on the same line (the icon the height of the digits). No icon, or an unsafe address = the number alone; `$alt` is the icon's text for a screen reader (empty = decorative); a value that is not a number shows a dash. Everything is escaped; the class is `pnl-amount` (panel-kit.css). A table cell that holds only an amount is aligned to the end of the cell (digits tabular), so rows with and without an icon line up by place; give its `<th>` the class `num` to align the header the same way.

**A switch in a table cell that saves by itself:** `KitCell::toggle($checked, $url, $label, $field = 'enable', $method = 'PUT')` draws the kit switch with `data-ajax-toggle` (panel-kit.js). A change sends `<field>=1|0` and the CSRF token to `data-url` (`data-method`, PUT by default); the reply `{status, message}` is shown as the panel toast, and when the request fails (or `status` is false) the switch goes back to its old state and the toast says why. A feature never writes its own `Admin::script` for this.

**A page inside another page (`?embed=1`):** any panel page opened with `?embed=1` gets the class `pnl-embed` on `body` (`vendor/admin/index.blade.php`), and the kit (`panel-kit.css`) hides the sidebar, header, footer, `.content-header` and `#totop` and zeroes the margin of `.content-wrapper`. Only the value `1` counts. It changes the look only: the route, the middleware and the permission check are the same as without it. A feature never writes CSS for this, and links it builds for a frame add `embed=1` themselves.

**A submit button that makes a request:** `data-busy` on the button disables it from the moment of submit until the response returns (a plain form: until the page loads; a form whose script sends the request: `PanelBusy.run(event.submitter, () => fetch(...))`) and any second submit during the request is dropped. Required for every button that moves value.

## Asking for a user in a form (`user-picker`) — how a feature uses it

The panel's people know a user by the UID the app shows; the server stores and acts on `users.id` only. So a form never asks for an "Owner ID":

```blade
<x-panel.field label="{{ __('Owner') }}" for="owner_id" :error="$errors->first('owner_id')">
    <x-panel.user-picker name="owner_id" :selected="$agency->owner_id" required />
</x-panel.field>
```

and the controller validates with the rule that turns the typed UID back into the id (an id posted by hand, with no UID or another person's UID, is refused):

```php
$data = $request->validate(['owner_id' => ['required', new \App\Admin\Rules\PanelUser()]]);
$ownerId = (int) $data['owner_id'];   // users.id, proven to be the person whose UID was typed
```

- The form posts two fields: `owner_id` (id, hidden) and `owner_id_uid` (the typed UID). `new PanelUser('other_field')` reads the UID from another field.
- To resolve a UID in your own code: `\App\Admin\Support\PanelUserLookup::find($uid)` returns the `User` or null (exact UID; a number a feature lets people wear is asked through the `DisplayId` port, the base names no such feature; an account scoped to areas finds its own areas' users only).
- Store and compare `users.id` only. The UID is for the screen.
- Works inside `admin` routes (the lookup route is in the admin group). A role portal that has its own sign-in needs the same route on its group before it can use the picker; ask the base owner.
- Mobile: the card drops under the input. Light/dark follow the tokens.

## Colours: HEX first, one picker for the whole panel

The browser's own colour picker (`<input type="color">`) opens on RGB and cannot be styled; the panel never uses it. Two pieces draw a colour: `<x-panel.color-input>` (a code and a swatch) and `<x-panel.color-field>` (the same plus presets, the contrast verdict, alpha). Both open the kit's picker (`public/js/panel-kit.js`, `[data-color-pick]`; no library, nothing from a CDN).

- **A feature's laravel-admin form:** keep `$form->color('column', 'Label')`. The base registers `color` on the kit input (`App\Admin\Fields\Color`), so it shows the code, takes a paste, saves `#RRGGBB` (upper case) and refuses what is not a colour. `->hex()/->rgb()/->rgba()` are accepted and ignored.
- **A custom form (Blade):** `<x-panel.color-input name="color" :value="$row->color" />` inside `<x-panel.field>`, and validate with `new \App\Admin\Rules\PanelHexColor()`; store `PanelHexColor::normalize($value)`.
- **Never** write `type="color"` in a view. A field that cannot use the component (a different markup) takes the swatch button `<x-panel.color-pick>` next to its text input marked `data-hex-input`, inside an element with `data-color-input`.
- Mobile: the picker is a bottom sheet. Light/dark follow the tokens.

## Numbers are Latin (0-9) in every field

A browser draws `<input type="number">` in the language of its own interface (an Arabic browser shows ٣٠ whatever the page says), so the kit never uses `type=number`: `range-field` and the form engine's `number` stepper are text inputs with `inputmode` and `data-numeric`. A field a feature prints as `type=number` is turned into the same by `panel-kit.js` when the page loads (add `data-keep-number` to opt out). The script changes **only the digits** of what is typed (Hindi/Persian digits become 0-9). It never trims, clamps or drops a character: a value that is not a number (`1e5`, `5-`), a minus where `min` is 0 or more, or a number outside `min`..`max` is marked `is-invalid` with a message under the field and the form does not submit until it is right (a money field never sends a number the person did not see). The server receives the same text it always did.

## A table's batch actions

The batch group (the count and the drop-down beside the search) is drawn only when the grid has batch actions this account may use, and stays hidden until a row is ticked.

## An empty table guides the admin

`resources/views/vendor/admin/grid/empty-grid.blade.php` says "Nothing here yet" with a line and the create button's link for every table that has a create button (permission-aware: no create button, no link), "No results match these filters" with a clear link when the request filters or searches, and the plain "No data available" for a table with neither. A screen that wants its own words, in its grid:

```php
\App\Admin\Grid\KitEmpty::set($grid, __('No gifts yet'), __('Add a gift and it shows here.'), $addUrl, __('Add a gift'));
```

(text, url and label optional; the url must be a panel url, `SafeUrl` is applied where it is drawn).

## The kit library (panel elements)
The `admin/kit-library` page (the "For Developers" section, platform admin only) shows every element of the kit live, light and dark, with its name, when to use it, the code to copy, the number of screens that use it and their names ("Not used" if none), and the tokens table (colours/fonts/spacing/shadows). Each element is a file in `resources/kit-library/<name>.kit` (name, group, when, then the examples separated by `---`); **every new component in `components/panel` must be added here or `KitLibraryTest` fails**, and every example is rendered in the test. The usage counter is a built file: `php tools/panel-assets/kit-usage.php` (not in the repository: it is written when required and missing).

## Implementation notes
- Numbers, dates and identifiers inside a table cell: `<bdi dir="ltr">` inside the cell — not the `pnl-ltr` class on the `<td>` itself (it breaks the row border).
- `save-bar` must sit inside the page content (sticky with a negative margin); outside `.pnl-content` it breaks the layout. On a settings page (`<div class="pnl-settings">`: one centred column of width `--form-max`) the `attached` bar comes right after the form card.
- The switch markup is fixed: `<label class="pnl-switch"><input type="checkbox"><i></i></label>` — the `switch-item` component draws it.
- No look is added from a feature: a new look is designed and enters the kit.

## Examples

```blade
{{-- a feature page --}}
<x-panel.page-head :title="__('Items')" :description="__('Items of the app')" :crumbs="[__('Home') => admin_url('/'), __('Items')]">
    <x-slot:actions><x-panel.button variant="primary" icon="fa fa-plus" :href="admin_url('items/create')">{{ __('New item') }}</x-panel.button></x-slot:actions>
</x-panel.page-head>

{{-- statistics --}}
<div class="pnl-stats">
    <x-panel.stat-card :label="__('Users')" :value="number_format($users)" icon="fa fa-users" :href="admin_url('users')" />
    <x-panel.stat-card :label="__('New today')" :value="$today" tone="success" icon="fa fa-user-plus" delta="+12" :hint="__('vs yesterday')" />
    <x-panel.stat-card :label="__('Errors')" :value="$errors" tone="danger" icon="fa fa-bug" delta="-2" invert />
    <x-panel.stat-card :label="__('Online')" loading />
</div>

{{-- a table --}}
<x-panel.table :title="__('Items')" mobile="stack">
    <x-slot:toolbar>
        <div class="pnl-search"><i class="fa fa-search"></i><input type="search" class="pnl-input" name="q" placeholder="{{ __('Search') }}"></div>
    </x-slot:toolbar>
    <table class="pnl-table">
        <thead><tr><th>{{ __('User') }}</th><th>{{ __('Status') }}</th><th class="w-act"></th></tr></thead>
        <tbody>
        @forelse ($rows as $row)
            <tr>
                <td class="cell-user"><x-panel.user-cell :user="$row->user" /></td>
                <td data-label="{{ __('Status') }}"><x-panel.badge tone="success" dot>{{ __('Active') }}</x-panel.badge></td>
                <td class="w-act"><x-panel.menu><a href="{{ $row->url }}"><i class="fa fa-eye"></i>{{ __('View') }}</a><hr><button type="button" class="danger" data-drawer="ban-{{ $row->id }}"><i class="fa fa-ban"></i>{{ __('Ban') }}</button></x-panel.menu></td>
            </tr>
        @empty
            <tr><td colspan="3"><x-panel.empty :title="__('No items yet')" icon="fa fa-users">{{ __('Items appear here.') }}</x-panel.empty></td></tr>
        @endforelse
        </tbody>
    </table>
    <x-slot:foot>{{ $rows->links() }}</x-slot:foot>
</x-panel.table>

{{-- a form --}}
<form method="post" class="pnl-form">
    @csrf
    <x-panel.form-section :title="__('Profile')" icon="fa fa-user" :description="__('What other users see')">
        <x-panel.field :label="__('Name')" for="f-name" required :error="$errors->first('name')">
            <input id="f-name" name="name" class="pnl-input @error('name') is-invalid @enderror" value="{{ old('name') }}">
        </x-panel.field>
        <x-panel.field :label="__('Country')" for="f-country" :hint="__('Used for the flag')">
            <div class="pnl-selectwrap"><select id="f-country" name="country_id" class="pnl-select">...</select></div>
        </x-panel.field>
        <x-panel.field :label="__('Photo')" span><x-panel.image-upload name="avatar" :images="[$url => 'remove_avatar']" /></x-panel.field>
    </x-panel.form-section>
    <x-panel.form-section :title="__('Account')" icon="fa fa-shield" columns="1">
        <x-panel.switch-item id="is_active" name="is_active" :label="__('Active account')" :description="__('An inactive user cannot sign in.')" :checked="$user->is_active" />
    </x-panel.form-section>
    <x-panel.save-bar :cancel="admin_url('users')" />
</form>

{{-- tabs with panes --}}
<x-panel.tabs>
    <x-panel.tab pane="tab-system" icon="fa fa-lock" active>{{ __('System') }}</x-panel.tab>
    <x-panel.tab pane="tab-custom" icon="fa fa-pencil">{{ __('Custom') }}</x-panel.tab>
</x-panel.tabs>
<div id="tab-system">...</div>
<div id="tab-custom" hidden>...</div>

{{-- a drawer --}}
<x-panel.drawer id="ban-7" :title="__('Ban user')" size="sm">
    ...the fields...
    <x-slot:foot><x-panel.button data-drawer-close>{{ __('Cancel') }}</x-panel.button><x-panel.button variant="danger" type="submit" form="ban-form">{{ __('Ban user') }}</x-panel.button></x-slot:foot>
</x-panel.drawer>
```

```blade
{{-- many rows of the same thing: ONE field, the admin adds more --}}
<x-panel.repeater name="fields" :label="__('Fields the user fills')" :add-label="__('Add a field')" :rows="$method->fields->toArray()" :fields="[
    ['key' => 'id', 'type' => 'hidden'],
    ['key' => 'name', 'type' => 'text', 'label' => __('Field name'), 'translate' => ['table' => 'withdrawal_method_fields', 'field' => 'name']],
    ['key' => 'type', 'type' => 'select', 'label' => __('Kind of value'), 'options' => ['text' => __('Text'), 'int' => __('Digits only')], 'default' => 'text'],
]" />
{{-- the controller: --}}
$rows = \App\Support\Panel\RepeaterRows::from($request->input('fields'), ['id', 'name', 'type']);
$rows = \App\Support\Panel\RepeaterRows::own($rows, $method->fields()->pluck('id')); // never trust a posted id
```

## The transient notification (toast) — one for the whole panel
`window.adminToast({type, message, title?, timeout?})` from any JS: `type` = success | error | warning | info (a bare string = info). It appears at the bottom on the end edge (RTL is automatic), for 4.5 seconds (7 for an error or a warning), pauses on hover, follows light/dark through the tokens, and uses `role=alert` for an error. **toastr is routed to it automatically** (`toastr.success(...)` and the session flash come out in the same look) — so no feature needs a new swal/alert/toastr. From the server: `admin_toastr()`/`admin_toast()` or a JSON answer `{status, type, code, message}` from ajax.

## Other looks without a component (CSS + behaviour in panel-kit.js)
- **The inbox** (`.pnl-inbox` > `.pnl-inbox__list` + `.pnl-inbox__pane`, state `is-open`): the conversations on the start side and the open one in the main part; on mobile the list comes first and the conversation is full screen with a back arrow (`.pnl-thread__back`). The conversation is `.pnl-thread` (a head, `.pnl-thread__messages`, a reply box `.pnl-thread__reply`). First use: tickets (`admin/tickets`).
- **Refresh without realtime** (`data-refresh="<url>"` + `data-refresh-every="20"`): the element fetches itself again every N seconds while the page is visible, and does nothing while it is hidden; the answer is read as a document and its nodes replace the element's nodes (no innerHTML).
- `.pnl-stack` a column of short items in a cell; `.pnl-textarea--fit` a textarea as tall as its rows (`rows`).

## The home page = statistics sections
The home overview collects **sections**: the base's users section (`admin.dashboard.sections.users`, the same one as on the user statistics page), and any feature adds its section from the `dashboard.section` slot (`view` + optionally `label`, `icon`, `order` and `visible`) — the base names no feature. Each admin presses "Customise" and shows/hides and orders the sections by dragging or with arrows, and the choice is saved for them alone (`admin_dashboard_sections`, `App\Admin\Support\DashboardSections`). A section is built from `stat-grid` and `chart-card` only.

## What a feature contributes to the structure (not components)
The sidebar and the header are the base's structure: a feature adds menu items (a Font Awesome icon + text + children) from `feature.json`, a tab on the home page from the `dashboard.tab` slot, and a section in the settings from the `settings.section` slot — with no CSS and no component of its own. (`app/Admin/Support/PanelSlots.php`.)

## Asking for a new look
No look is added from a feature. If a feature needs a look that does not exist: the look is designed and enters the kit here, with its row in the table.

## The form engine (laravel-admin on the kit)
Every Create/Edit page in laravel-admin is drawn by the kit from one place, not page by page: `resources/views/vendor/admin/form.blade.php` (one card + a two-column grid + `error-summary` + `save-bar`), and `vendor/admin/form/*` (each field inside `x-panel.field` with the help of `App\Admin\Form\KitField`), and `App\Admin\Form\KitTools` (view/delete with the kit's buttons, no list button: the breadcrumb goes back), and the fields registered in `app/Admin/bootstrap.php` (radio/checkbox/switch/number/html/divider + file upload through `RendersUploadOnTheKit` = `file-field`). The widget form and the Box are the kit card too. A feature that needs a new field adds it here for everyone.

## Grid chrome on the kit
The create button, the Export menu, the row-actions menu, the pager (`x-panel.pagination`), a `label()` cell (a kit badge, `App\Admin\Grid\KitLabel`), the form tools (View / Delete with the panel's confirm) and the menu editor's tree (`vendor/admin/tree.blade.php`) are drawn from the kit in `resources/views/vendor/admin/` and `App\Admin\Form\KitTools`; no screen draws them again. The Notification Templates edit page uses the same `compose` + `notification-preview` layout as Send Notification. The Notification Templates list keeps the three switches (enabled, in the app, email) as `KitCell::toggle` columns that save by themselves (a mandatory one is drawn locked with a tooltip); the edit page is text only: a tab per channel, the variables as `x-panel.variable-chips` above the fields, and under the email tab an `x-panel.email-preview` (the server draws the email with sample values while the admin types).

## What stays the engine's, and why
- **select2** is the behaviour of the kit's select when a list needs searching, several choices or ajax (filters, forms, the header): the kit draws it (tokens, light/dark, RTL; its vendor stylesheet is not loaded). A plain select is `pnl-select`; a record picked out of thousands is `remote-select`. A grid filter with an operator list (contains / equals / starts with, before or after a date) draws the operator as a kit select posted as `{id}_group`; a text, date or range filter is `pnl-input`.
- **Inline edit** (`vendor/admin/grid/inline-edit/*`) and the **belongs-to / row-action modals** run on the Bootstrap popover/modal plugins and jQuery that laravel-admin's PHP API (`Actions`, `->modal()`, `->editable()`, `Selectable`) prints: 69 feature files call that API, and a feature may not be touched from the base. Their fields are kit inputs and the plugins are skinned by the kit; the day the API is replaced by a kit one (a base-side change plus each feature's call), these go with it.


## The identity of a user, the cover and the terms that are not translated

- **The base knows the ID only.** Wherever the panel shows who a user is (the profile head, the cells of a list, the portals' page) it draws `x-panel.user-identity`: the ID, and under it the lines of the slot `profile.identity` (`ProfileFacts::IDENTITY`, `ProfileFacts::identity($user, $screen)`; screens `profile`, `portal-profile`, `card`). An add-on that has a number of its own registers a line with its own label and value (`'label' => fn () => __('UID')`, `'value' => fn (User $u) => $u->uid`); the base never names it. The grid's ID column is a narrow column (`th/td.column-id`, one rule in `resources/views/css/panel-table.blade.php`), the user cell shows the add-on lines under the name.
- **The cover is a carousel.** `profile.cover` takes `'urls' => fn (User $u): array` (the links, the one to open on first) or the older `'url'` (one link); `ProfileFacts::covers()` returns the safe ones and `x-panel.profile-header :covers` draws them with `x-panel.cover-carousel` (arrows, swipe, dots; one picture has no controls; none keeps the default background). A feature never draws the pictures again somewhere else on the page.
- **Terms that are not translated** (`Glossary::KEEP_TECHNICAL`): ID, URL, API, OTP, PIN, QR, PDF, CSV, IP, MAC, SMS, VIP, PK are English in every language; `GlossaryTest` fails when a base lang file translates one. An add-on with a term of its own passes it as `$extra` to `Glossary::translatedTerms()`.

## The edit form of a user: a fixed order of sections

`UserFormFields::SECTIONS`: `media` (the picture: the narrow column at the physical left, `pnl-fcols--aside`, one column under 720px) -> `identity` (the name, then what says who he is: the bio) -> `contact` (the email, then what reaches or finds him: a number, a phone) -> `security` (the password) -> `details` (the default: the gender and the rest) -> `profile` (the pictures and the long things, last). A field of an add-on says its place with `'section' => ...` in its `users.form_field` entry and its `order` inside the section; with no section it is in `details`. The base draws its own fields of a section first. The edit page has no "View" button (it only goes back). `UserFormFields::layout()` draws the whole form; `apply()` still draws the entries alone (other screens).
