# Colors, themes and images: the full map

Where every color, font, picture, icon and page shape comes from, and which one wins when there are two.
The table below says which file or which page of the panel to open; the rest of the paper is the reference behind it.

**How to read the paths.** `lib/`, `assets/`, `tools/` and `pubspec.yaml` are in the app. `app/`, `resources/`, `public/`, `config/`,
`database/` and `Modules/` are on the server. Paths marked (Themes) exist only after you install the Themes feature.

## I want to change X, open Y

"Build" says if the app needs a new build. A change in the panel needs none: open the app and close it twice to see it.

| # | I want to change | Open | Build |
|---|---|---|---|
| 1 | The colors of the app and of the panel | Panel: **Settings > App colors** (six colors) | no |
| 2 | The colors a new installation starts with | `database/data/panel-colors.json` (server) | no |
| 3 | How the other colors are worked out from the six | `app/Support/PanelPalette.php` (server) | no |
| 4 | The shape of all main pages at once | Panel: **Themes > New template** (Themes) | no |
| 5 | The shape of one page | Panel: **Themes**, edit the theme, pick a look for that page (Themes) | no |
| 6 | The picture behind the top bar | Panel: **Themes > Header file** (Themes); see [the limits](#pictures) | no |
| 7 | The picture behind the bottom bar | Panel: **Themes > Bottom bar file** (Themes); see [the limits](#pictures) | no |
| 8 | An icon of the bottom bar, or of a feature | Panel: **Settings > App icons**; see [the order](#icons) | no |
| 9 | The video behind the welcome page | Panel: **Settings > App Appearance > Login background video** | no |
| 10 | The loading icon | Panel: **Settings > App Appearance > Loading icon** | no |
| 11 | The name shown inside the app, and the panel's logo | Panel: **Settings > Brand settings** | no |
| 12 | The logo inside the app, the launcher icon, the start picture | `tools/apply-identity.sh`, `tools/brand/README.md` | yes |
| 13 | A text of the app | Panel: **Translations** | no |
| 14 | The font of the app | `pubspec.yaml` (family `AppFont`), `assets/fonts/app/`; see [Fonts](#fonts) | yes |
| 15 | The text sizes | `lib/src/core/ui/app_text.dart` | yes |
| 16 | Spaces, round corners, icon sizes | `lib/src/core/ui/app_tokens.dart` (`AppSpace`, `AppRadius`, `AppSize`) | yes |
| 17 | All buttons | `lib/src/core/ui/app_button.dart` | yes |
| 18 | All cards | `lib/src/core/ui/app_card.dart` | yes |
| 19 | All text fields | `lib/src/core/ui/app_text_field.dart` | yes |
| 20 | All sheets and dialogs | `lib/src/core/ui/app_bottom_sheet.dart`, `lib/src/core/ui/app_dialog.dart` | yes |
| 21 | All top bars | `lib/src/core/ui/app_top_bar.dart`; the page around it is `lib/src/core/ui/app_scaffold.dart` | yes |
| 22 | The bottom bar: its shapes and tabs | `lib/src/features/layout/layout_looks.dart`, shapes in `lib/src/features/layout/view/bars/` | yes |
| 23 | The welcome page | `lib/src/features/auth/presentation/welcome/view/welcome_page.dart` | yes |
| 24 | The "me" page of the base | `lib/src/features/layout/presentation/menu/menu_page.dart` | yes |
| 25 | The panel: one part, or all of it | `resources/views/components/panel/`, `public/css/panel-kit.css` (server); see [below](#the-admin-panels-own-look) | no |

Row 24: if the Profile feature is installed, it draws the "me" page and this file is not used.
A page of any other feature is in that feature's folder, `lib/src/features/<feature>/`.

## Five things that are all called "theme"

Most mistakes come from mixing these up.

| Name | What it is | Who sets it |
|---|---|---|
| **Colors** | six values; the server works out 58 color roles from them, for light and for dark | Panel: Settings > App colors |
| **Theme** | a list: one look for each page. A ready-made one can also bring its own colors | Panel: Themes |
| **Light or dark** | which of the two sets of colors is drawn now | the user, in the app: Settings > Appearance |
| **Flutter `ThemeData`** | defaults for Material widgets, filled from the colors above | `lib/src/core/constants/theme/light_theme.dart` |
| **Body theme** | an old setting that painted one picture or gradient behind every page | no screen of the base sets it now |

Three names in the code do not say what the thing does:

- `LightTheme` in `light_theme.dart` builds the dark `ThemeData` too.
- `lib/src/features/ui_theme/` is not the Themes feature. It is one small file that picks the welcome page, the shell and the "me" page.
- The "body theme" is drawn by `lib/src/core/widgets/body_theme_background.dart`. It can still be on for an old server that
  has its rows in the `settings` table. Then pages turn transparent, and text follows the server's value
  `is_dark_mode_enabled`, not the user's choice. Do not build on it.

## Colors

### The road of a color

1. The admin saves six colors. They are rows `palette_<role>` in the `settings` table, read by `app/Support/PanelColors.php`.
2. `app/Support/PanelPalette.php` works out 58 roles for light and 58 for dark, and keeps the text readable.
3. The app asks `GET /api/colors` (`app/Http/Controllers/Api/V1/ColorController.php`) and gets `palette.light` and `palette.dark`.
4. `lib/src/core/ui/panel_colors.dart` keeps them on the phone, so the next start is drawn before any request.
5. A page reads them by name from `AppRole`, in `lib/src/core/ui/app_tokens.dart`.

Dark is **worked out from the same six colors**. The admin does not choose dark colors, and dark is not one fixed set.

### Which color wins

1. **Light or dark**, in this order:
   a dark sheet that is open over a room or a video; then the user's choice; then the theme, if its look `themes.mode` is `light`;
   then the phone. Code: `lib/src/core/theme/app_theme_mode.dart`.
2. **The theme's own colors**, if the active theme has them. They replace 45 of the 58 roles.
   The other 13 (danger, success, gold and so on) still come from the panel.
3. **The panel's colors.**
4. If the answer of the server has no value for a role, the app uses the nearest role, from a table in `panel_colors.dart`.

While a theme with its own colors is active, **Settings > App colors is closed** and says so
(`app/Http/Controllers/PanelColorsController.php`). The panel itself keeps the six saved colors.

### Which class to use in code

| Class | File | Use it? |
|---|---|---|
| `AppRole` | `lib/src/core/ui/app_tokens.dart` | **Yes, always.** The one name for a color in a page |
| `ColorManager` | `lib/src/core/ui/color_manager.dart` | No. It works behind `AppRole` |
| `PanelColors`, `PanelPalette` | `lib/src/core/ui/panel_colors.dart` | No. They read the server's answer |
| `AppPalette` | `lib/src/core/ui/color_manager.dart` | No. It fills `ThemeData` |
| `LegacyColors`, `PinnedColors` | `lib/src/core/ui/legacy_colors.dart` | No. Old fixed values that some features still name |

**The same word is not the same color.** These do not follow the panel, light or dark:
`ColorManager.gold`, `ColorManager.orange`, `ColorManager.white`, `PinnedColors.gold`. These do: `AppRole.gold`, `AppRole.orange`.

**Top bar names.** `AppRole.bar` is the fill of the top bar and `AppRole.onBar` is the text on it.
`AppRole.header` is **not** a fill: it is the color of the text on the bar. Do not use it for a background.
`AppRole.headerBand` is the color that melts into the page under the bar.

**`AppRole.card` or `AppRole.surface`?** They are the same color, except when the old body theme is on. Use `card`.

### Fixed colors that are there on purpose

- `lib/src/core/boot/boot_screen.dart`: white or black. It is drawn before any color reaches the phone.
- The start picture of the phone system: the color is in `pubspec.yaml`, under `flutter_native_splash`.
- `fixedDark` pages (a player, a camera): dark in both looks, because a photo or a video is behind them.

## Fonts

- The app has one font family, `AppFont`. It is Noto Sans in three weights: 400, 500 and 700 (`pubspec.yaml`, `assets/fonts/app/`).
- **These files have no Arabic letters.** Arabic text is drawn with the phone's own Arabic font, so it can look different from
  phone to phone. To have one Arabic look everywhere, add a font that has Arabic letters.
- To change the font, put your files in `assets/fonts/app/` and keep the family name `AppFont`. Then no page needs a change.
- Weight 600 is used in the code and has no file. Flutter draws it with the nearest weight it has.
- There is no font setting in the panel.
- The sizes are steps in `lib/src/core/ui/app_text.dart`: heading 18, title 16, body 15, preview 13, caption 12, micro 12.
  Nothing in the kit is smaller than 12.
- The app ignores the text size setting of the phone (`lib/main.dart`).

## Pictures

### Behind the top bar

The app draws the first one that exists (`lib/src/core/ui/theme_header.dart`):

1. the **Header file** uploaded for the active theme in the panel;
2. the picture that the theme brings in the app;
3. a gradient of the theme's own colors;
4. the `header_band` color of the panel.

**Limit:** it is made for themes with their own colors. On a theme you made only from looks, the normal top bar has a solid color
and covers the file on most pages, and in dark most pages do not draw it at all.

### Behind the bottom bar

The **Bottom bar file** is the same idea (`lib/src/core/ui/theme_navbar_file.dart`).

**Limit:** only one bar shape draws it, the one in `lib/src/features/layout/view/bars/palette_nav_bar.dart`, and you get that shape only
from two of the ready-made templates. With Classic, icons only, compact, floating, or any other bar, the panel accepts the file and
nothing changes in the app.

### Other pictures

| Picture | Where it comes from |
|---|---|
| Logo inside the app, and on the splash page | `assets/images/logo.png`, named in `lib/src/core/constants/asset_manager.dart` |
| Launcher icon | `assets/images/app_icon.png`, then `tools/apply-identity.sh` |
| Small icon of a notification | made by `tools/gen-stat-icon.py` from `stat-icon.png` in your brand folder |
| Video behind the welcome page | Panel, kept on the phone by `lib/src/core/utils/login_video_store.dart` |
| Background of the welcome page with no video | drawn by `lib/src/features/auth/presentation/welcome/view/welcome_backdrop.dart` |
| A picture that belongs to a feature | `lib/src/features/<feature>/assets/`, listed in that feature's `assets.yaml` |
| Pictures users see as items (gifts, frames, backgrounds) | uploaded in the panel page of that feature |

## Icons

There are three kinds.

1. **Icons the admin can change.** The base names the tabs of the bottom bar, and each feature names its own in its `feature.json`.
   They are listed in **Settings > App icons**. In code: `lib/src/core/ui/app_feature_icon.dart`.
2. **Small line icons of the kit**: `assets/icons/kit/`, drawn by `lib/src/core/ui/app_svg_icon.dart`.
3. **Material icons**, drawn by `lib/src/core/ui/app_icon.dart`.

For kinds 2 and 3 there is nothing to upload: change them in code.

**Which icon wins for a tab of the bottom bar:**

1. the icon of the active theme: from its bar (`lib/src/core/base/nav_tab_art.dart`) or from its shell look (`tabIcons` in
   `lib/src/features/layout/layout_looks.dart`);
2. the icon uploaded in **Settings > App icons**;
3. the link that an older server sends by position;
4. the icon that comes with the app.

So **if you upload a tab icon and nothing changes, look at the active theme first**: some ready-made themes bring their own.

**Which icon wins anywhere else:** the upload, then the link of an older server, then the theme's icon, then the app's own.

## Page shapes: classic and themes

- Every page with more than one shape is a **point**, like `layout.bottom_bar`. Each shape is a **look** with an id.
- **Classic is not a look in the code.** It is what the page draws when nobody chose another one. The Themes feature is optional:
  without it, or with no active theme, or with the feature closed, every page is classic.
- The feature that owns a page draws all of its looks. Themes only says which one to use.
- If a look belongs to a feature that is closed, the page goes back to classic.

| Point | Page | Registered in |
|---|---|---|
| `layout.bottom_bar` | the bottom bar | `lib/src/features/layout/layout_looks.dart` |
| `layout.shell` | which tabs are shown and kept open | the same file, and the Themes feature |
| `auth.welcome` | the welcome page | `lib/src/features/auth/auth_looks.dart` |
| `themes.palette` | the theme's own colors | `lib/src/core/base/theme_palette.dart` (place), the Themes feature (colors) |
| `themes.mode` | "light unless the user chose dark" | `lib/src/core/theme/app_theme_mode.dart` |
| `sheet.scene` | sheets over a room or a video | `lib/src/core/ui/app_scene.dart` |
| any other | a page of a feature | `*_looks.dart` in that feature's folder, for example `profile_me_looks.dart` |

How it arrives: the answer of `/api/config/app-check` has `theme: {id, name, looks, images}`. The Themes feature gives `looks` to
`lib/src/core/base/look.dart` and `images` to `lib/src/core/base/theme_images.dart`. Both stay on the phone for the next start.

**Ready-made templates.** There are seven: Classic, which is empty, and six that bring their own colors, for light and for dark.
"Own colors", and a few looks made for one template, come only with the template. The form does not offer them one by one.

**Where the files of the base's theme code are:**

| Folder | What is there |
|---|---|
| `lib/src/core/base/` | the places a theme fills: `look.dart`, `theme_palette.dart`, `theme_roles.dart`, `theme_header_arts.dart`, `theme_navbar_arts.dart`, `theme_images.dart`, `nav_tab_art.dart` |
| `lib/src/core/ui/` | what is drawn: the kit, the colors, the header and the bars |
| `lib/src/core/theme/` | light or dark |
| `lib/src/core/constants/theme/` | Flutter's `ThemeData` |
| `lib/src/features/themes/` (Themes) | the colors, header pictures and tab pictures of the ready-made themes |

## The admin panel's own look

This part is about the dashboard, not the app.

**The panel has one theme, with two looks: light and dark.** There is no theme to choose for it. It wears the same six colors as the app,
so **Settings > App colors** changes both. The button in the top bar switches light and dark; the choice is kept in that browser,
and the first visit opens in dark.

The page **Themes** in the panel is about the app. It does not change the panel.

| File (server) | What it does |
|---|---|
| `app/Support/PanelTheme.php` | turns the palette into the panel's CSS values, for light and for dark. No other file makes a color |
| `resources/views/css/theme-token-values.blade.php` | prints those values, plus fonts, sizes and spaces |
| `resources/views/css/theme-tokens.blade.php` | puts them on the page, and holds the light and dark button |
| `public/css/panel-kit.css` | the kit: cards, tables, buttons, fields |
| `public/css/panel-shell.css` | the menu, the top bar, the page frame |
| `public/css/panel-engine.css`, `public/css/engine-skin.css` | the grids and forms that laravel-admin prints |
| `public/css/panel-widgets.css` | date pickers, switches, select lists and other widgets |
| `resources/views/components/panel/` | the kit's parts, used as `<x-panel.button>` |
| `docs/PANEL-UI-KIT.md` | the guide of the kit |

These are five stylesheets of **one** look, not five themes. After you change one of them, rebuild the bundles:
`tools/panel-assets/README.md`.

**Who uses them:** every page of the panel, and every panel page of every feature. The sign-in pages (`resources/views/panel/`), the public pages
(`resources/views/public/layout.blade.php`) and the e-mails (`resources/views/vendor/mail/html/themes/default.blade.php`) use the same colors.
Public pages follow the light or dark setting of the visitor's device. E-mails are always light.

The fonts of the panel are Inter for Latin and Cairo for Arabic (`public/vendor/fonts/`). The app does not use them.

**Old parts that do nothing, so you do not lose time on them:**

- `ADMIN_SKIN`, and the list of twelve skins in `config/admin.php`. They come from laravel-admin, and their stylesheets are not loaded.
  Another value gives you no new colors, and two rules of the real look stop matching. Leave it as it is.
- `public/vendor/select2-4.0.13/css/select2.min.css`, `public/vendor/intl-tel-input/css/intlTelInput.css` and
  `public/vendor/viewerjs/viewer.min.css`. Their rules are in `panel-widgets.css` now.
- The old panel color rows in `settings` (`panel_text_color`, `box_background_color` and others). An update deletes them.

To see every part of the kit in light and in dark, open **Kit library** in the panel (`admin/kit-library`).

## When something does not change

| What you see | Look here |
|---|---|
| I changed the colors and the app is the same | Is a ready-made theme active? Then its own colors win. If not, open and close the app twice |
| App colors is closed in the panel | The active theme has its own colors. Activate Classic, or a theme you made from looks |
| I uploaded a tab icon and the old one is still there | The active theme has its own icon for that tab |
| I uploaded a bottom bar file and nothing changed | That bar shape does not draw a file. See [the limit](#behind-the-bottom-bar) |
| The app stays light on a dark phone | The look `themes.mode`, or the user chose light in the app |
| Dark looks different from the colors I chose | Dark is worked out from them, so that text can be read |
| One page ignores all colors | It names an old fixed color. Look in that feature for `ColorManager.`, `PinnedColors.` or `Color(0x` |
| I changed a panel stylesheet and the panel is the same | The bundles were not rebuilt: `tools/panel-assets/README.md` |
