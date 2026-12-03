# Changelog: themes

## [1.18.1] - 2026-11-29
- The Themes page is a gallery. "New template" opens every ready-made template with its pictures (the gallery always shows all of them, whatever the admin deletes); the active theme comes first and the ones used before are kept below; deleting a theme takes only the admin's copy (its edits and the pictures it uploaded), never the template.
- Every page of a theme has the picture of its look beside it (light and dark, small, opens full size), or says "No screenshot". `Services/ThemeShots` (`for`, `forTemplate`, `pick`, `builtInHeader`) and the partials `admin/shot`, `admin/header_state`; `ThemeTemplates::looksOf`.
- The header file shows what the app draws now: the uploaded one ("Uploaded", with the way back to the default) or the one built into the app ("Default from the app").
- Pictures taken from the app itself: `Resources/public/theme-shots` (the app's goldens, one per page and look) and `Resources/public/shots/<template>/<page>-<light|dark>.webp` (the whole app per template: menu and colours, bottom bar, me, rooms home, gift sheet, ranking, room), made by the app's screenshot tools (`test/features/themes/theme_shots_*_tool_test.dart`); pages that sit inside one screen share its picture.
- Tests: `ThemesGalleryPageTest`; `ThemesPanelShotsToolTest` is a gated tool (does nothing without `PANEL_SHOTS`).

## [1.18.0] - 2026-11-29
- A second file per theme: the "Bottom bar file" (`navbar_image` slot of `f_themes__theme_images`, the header file's own table: no new table or column, so no migration and no upgrade task). It takes the same kinds and goes through the same checks as the header file (`HeaderFile::inspect`: Lottie, picture, animated WebP, still SVG). The app is told it under `images.navbar_image` (one link for both looks) and draws it behind the bottom bar, to the bottom edge of the screen.
- The Naddy Star (`nuo`) template picks `ranking.board` = `naddy` (the Naddy Star ranking page, declared by the ranking feature; a server whose ranking does not offer it yet drops the pick, as for any look not offered).
- Two panel routes: `themes/{id}/navbar` and `themes/{id}/navbar/remove`; `ThemeBook::removeNavbarFile`. Removing the theme still removes the file with it.

## [1.17.3] - 2026-11-27
- A new shell look `party` (`layout.shell`): the rooms tab of the bottom bar is called the party ("حفلة"), the opened tabs stay alive and the games tab leaves the bar; the live is a tab of its own that the live feature puts in the bar. The Nuo, V-One, Naqi, Asri and Zujaji templates pick it (Asri and Zujaji had `keep_alive`, which it includes). Mico keeps `audio_social`: its Home is the live page.

## [1.17.2] - 2026-11-27
- The V-One (`snapy`) template names the ranking page: `ranking.board` = `classic` (the owner did not like V-One's own ranking page). Before, it said nothing and took the page's default.

## [1.17.1] - 2026-11-27
- One "Header file" per theme (the panel's field, replacing the light and dark pair): the file the top of every page is drawn with, made by the admin's own designer. It can be a Lottie animation (`.json`), a picture (png, jpg, webp: an animated WebP moves) or a still SVG. The app is told it under `images.header_image` for both looks.
- The kind is read from the content, not from the name. A Lottie is checked before it is stored: valid, at most 300 KB, 20 seconds, 60 frames per second and 100 layers, and with no expressions, no effects, no pictures or fonts (nothing that is fetched or embedded); a pre-composition is fine. An SVG must be still: an animated one (`animate`, `animateTransform`, `set`, CSS animation) is refused with a message that says so, and one with a script, an event handler, `foreignObject`, a DTD or a link to the outside is refused.
- The older pair (`light` and `dark`) is still read; the one file replaces it. Removing takes every row and file of the slot away.
- New `Services/HeaderFile`: the one place that judges a header file.
- An SVG that points to the outside is refused wherever the link hides: `url(...)` in any attribute (`fill`, `filter`, `mask`, `clip-path`...), in a `<style>` or in a `style`, and any processing instruction (`<?xml-stylesheet ...?>`); a `url(#id)` to the file's own parts stays.
- A Lottie header file is for the current app: a build older than the theme header that is told a theme's rooms header image by the `voice_rooms.header_image` look (only the Naddy Star template) draws a `.json` or `.svg` link as a broken picture in the rooms home. Nothing else reads that slot there.
- The client templates are named after the app they follow: the `snapy` template is "V-One" (its key and its looks stay: themes were made with them), as the `nuo` one is "Naddy Star"; the labels of their looks in the panel say the same, in Arabic and in English, the name only (no "made for ...": the templates are public).
- Every template is public: every server offers all of them (Mico, Naddy Star, V-One and the rest), none is kept for a client. Gone: `only_for` of the presets, `ThemeTemplates::onlyFor()` and `forThisClient()` (the panel reads `all()`), the setting `themes_client` (a row left on a server does nothing; no migration deletes it).

## [1.16.9] - 2026-11-27
- The migration inventory lists the theme images table migration (inventory only, no migration changed).

## [1.16.8] - 2026-11-25
- The Snapy template picks the Snapy top bar, comments and bottom bar of the room and the Snapy gift sheet.

## [1.16.7] - 2026-11-25
- The Mico template picks the Mico top bar, comments and bottom bar of the room.

## [1.16.6] - 2026-11-25
- The Zujaji template picks the Zujaji top bar, comments and bottom bar of the room and the Zujaji gift sheet (`gifts.sheet` = `zujaji`, in place of `modern`).

## [1.16.5] - 2026-11-25
- The Naqi template picks the Naqi top bar, comments and bottom bar of the room.

## [1.16.4] - 2026-11-25
- The Asri template picks the Asri top bar, comments and bottom bar of the room.

## [1.16.3] - 2026-11-25
- The Nuo template picks the Nuo gift sheet (`gifts.sheet` = `nuo`).

## [1.16.2] - 2026-11-25
- The Nuo template picks the Nuo top bar and the Nuo comments of the room (`voice_rooms.top_bar`, `voice_rooms.comments`).

## [1.16.1] - 2026-11-25
- The header picture: a picture of more than four million pixels is refused (the panel's own icons keep the same ceiling); the files of a deleted theme go after the delete is committed, not inside its transaction. Tests: an SVG (named like a picture or not) is refused, a staff member without `themes.manage` gets 403 on the two picture routes (by the middleware and by the controller's own guard).

## [1.16.0] - 2026-11-25
- The pictures a theme brings: a table `f_themes__theme_images` (one picture per slot and look), the slot `header_image` in the light and the dark look, uploaded in the themes page (the button Header picture of each theme) and stored with the theme: the config answer carries them under `theme.images` (an empty object when none), a new upload replaces the old file, Remove takes one look away, and deleting the theme deletes its files. The Nuo template picks the Nuo home and header looks and the header picture. Texts in Arabic and English.

## [1.15.1] - 2026-11-24
- `ThemeTemplates::palette()` can read a palette file given to it (tests); the codes shown beside a template are in capitals whatever the file writes, and an explicit `classic` palette is not a fixed-colour theme (two tests).

## [1.15.0] - 2026-11-24
- The Mico template picks `themes.palette` = `mico`. The drawer of the ready-made templates shows the colours beside each one (the main roles with their codes, light and dark): a named theme shows its own fixed ones (`Resources/palettes`, the same as the app's), the default theme shows the panel's colours as they are, so the admin can use the same shades in the designs inside the app. Texts in Arabic and English.

## [1.14.0] - 2026-11-24
- The call `themes.fixed_colors_active` (true while the theme in force names a palette of its own: its colours are fixed and the panel's do not reach the app) and the text `themes::colors.locked` (Arabic and English) for the panel's colours page, which asks it and locks its fields and its save with that text.

## [1.13.0] - 2026-11-24
- The templates Naqi, Asri and Zujaji pick `themes.palette` = their own fixed palette (a package look, `preset_only`): a theme that has a name keeps its own colours and the panel colours do not reach it (owner decision 2026-11-24). Texts in Arabic and English.

## [1.12.0] - 2026-11-24
- The Snapy template picks the `snapy` look of the rooms home, card and header (the page of the reference app V-One). The Nuo template is named «Naddy Star» (the reference app it follows). Texts unchanged.

## [1.11.0] - 2026-11-24
- The new point `themes.mode` (looks `follow` = the default, and `light`): what the app draws until the user picks an appearance. `light` makes the app light on a phone set to dark; a pick of the user in the settings still wins. A choice of the form (any theme may use it); the templates `nuo` and `snapy` pick `light` (their reference apps are light only). Texts in Arabic and English.

## [1.10.1] - 2026-11-24
- Arabic texts for the mico Explore tab and the page of a country (voice rooms tab, empty states).

## [1.10.0] - 2026-11-24
- The shell look `audio_social` of `layout.shell` (a package look, `preset_only`): the bottom bar is Home, Audio, Social and Me. Audio is the voice rooms as a list; Social is one page holding the chat, moments and reels pages of the features that are open. The template `mico` picks it. Texts in Arabic and English.

## [1.9.0] - 2026-11-24
- `sheet.scene` gains the look `asri`, and the asri template picks it (khaled, approved 2026-11-24): the sheets over a room are a near-black purple surface with 20 dp top corners; the handle, the title bar and the barrier are the base's.

## [1.8.0] - 2026-11-24
- The theme made for Snapy Live: the template `snapy`, the same way as Nuo's (a package of `preset_only` looks: `themes.palette`, `profile.me` and `layout.bottom_bar` = `snapy`; offered only on the server whose `themes_client` is `snapy`). Texts in Arabic and English.

## [1.7.0] - 2026-11-24
- The theme made for Nuo Live: the template `nuo` (and the machinery a client's theme needs). A look can now be `preset_only` in `base_looks.json`: the theme form never offers it and a post of it is refused, a theme saved from the form keeps the preset-only looks it already has, and a page left with nothing to choose is not shown (so the new point `themes.palette`, the theme's own fixed colours, and the `nuo` looks of `profile.me` and `layout.bottom_bar` are not choices of the admin: they come with the template, as one package). A template can say `only_for` a client: it is offered only on the server whose setting `themes_client` names that client (set once, by a one-off script), so Nuo's template does not appear at any other customer. Texts in Arabic and English.

## [1.6.0] - 2026-11-24
- The new point `sheet.scene` (looks `classic` = the default, and `mico`): how the sheets that open over a room or a broadcast are drawn (the base's own sheet, which reads the look chosen). The mico template picks `mico`: a black sheet at 98%, 12 dp corners, a clear barrier (the room is not darkened behind it), no handle, no title bar (the content brings its own section title); the values are the app's, from the spec of the real Mico (khaled, 2026-11-23). Texts in Arabic and English. Every other template keeps `classic`.

## [1.5.2] - 2026-11-20
- Tests only, no behaviour change: a theme that stored a look of a feature that is then locked or removed is proved to give the classic page (the look is not sent, the stored row stays, the empty theme shape when it was the only look), and the controller's own guard `authorizeManager()` is proved on every action called directly, apart from the panel middleware.

## [1.5.1] - 2026-11-20
- The page Settings > App appearance no longer stores the two retired fields (the stored look and the old new-theme flag): a post that still carries them is saved without them. The orphan text of the removed palette check is gone from the language files. The migration test now plants the themes switch row, the active theme, a theme with a look and the old mico switch row and proves the first four stay while the old mico row is copied and deleted (and put back by down).

## [1.5.0] - 2026-11-19
- The old way of choosing a look is removed (owner, 2026-11-19: the clients take the classic one and then pick one of the themes that exist, no tails). Gone: the add-ons theme_1, theme_2 and theme_3 (their modules, switches and market pages), the stored look settings.app_ui_variant and the old new-theme flag (app-check no longer sends either), the UiVariants port with its catalogue and registry, `APP_EXTRA_UI_VARIANTS`, the Theme Settings page and its menu item, the command `themes:convert-legacy`, and the column themes.legacy_variant. The five templates (Classic, Naqi, Asri, Zujaji, Mico) stay, without legacy_variant.
- Migration 2026_11_19_100000 cleans a server that had them: it deletes (for real) the app_features rows theme_1, theme_2, theme_3 and theme_mico, the settings rows app_ui_variant and is_new_theme_enabled, the Theme Settings menu row (with its role links and its feature_panel_rows record) and drops the column legacy_variant. Every row (and every legacy_variant value) is copied whole first into f_themes__legacy_backup_20261119, and down puts them all back. A server that wore only the old look draws the classic one until the customer picks a theme; the active theme is not touched.
- The three retired slugs stay in app/Features/reserved-slugs.json on purpose: the list only grows, so a name that was used is never given to another module by someone outside. Nothing reads them as a feature.

## [1.4.2] - 2026-11-19
- The mico template picks the mico look of the rooms home, card and header (the rooms owner registered them in the app, M2 mico home) and waits for nothing: `convert-legacy` no longer refuses a mico client without `--force`, and the client keeps its home, cards and header.

## [1.4.1] - 2026-11-18
- Theme Settings: the Save button is the panel save bar (full width on a phone, like the other settings pages) and the card is titled "Theme selection" (designer review).

## [1.4.0] - 2026-11-18
- The look picker ("اختر الثيم", `settings.app_ui_variant`) moved out of Settings > App Appearance into its own page, Themes > Theme Settings (`themes/settings`, permission `themes.manage`, the last item of the Themes section). Same stored value and the same refusal of a look that is not offered (re-posting the stored one always passes). Nothing is stored or migrated: a server picks up the menu row with `feature:upgrade --apply`. The `appearance.section` slot registration is gone from this feature, so App Appearance no longer shows the picker.

## [1.3.24] - 2026-11-15
- The panel permission `themes.manage` has an Arabic name in the feature `ar.json` ("Manage the themes" => "إدارة الثيمات"), so the roles screen no longer shows it in English.

## [1.3.23] - 2026-11-14
- The panel permission is named by one translation key (`themes::feature.permission_manage`) with its text in the ar and en files; the `name_ar` field is gone (owner rule: no field per language).

## [1.3.22] - 2026-11-12
- The English text of the "Deletion done" key is now "Deleted", the same as the customer service module (the key had two different texts).

## [1.3.21] - 2026-11-12
- The rooms owner registered the header looks in the app: the second old look picks `voice_rooms.header=bar_games`, the third `slim`, and they wait for nothing (the 1.3.20 waiting entries are gone; `convert-legacy` no longer refuses them).

## [1.3.20] - 2026-11-12
- The second and third old looks wait on `voice_rooms.header` (they drew a header of their own, bar_games and slim, that the rooms owner has not registered in the app yet): `themes:convert-legacy` warns and refuses `--apply` without `--force`, and the page is back in `WHAT_THE_OLD_LOOK_CHANGED` (a page is covered by a look or by the waiting list).

## [1.3.19] - 2026-11-12
- Review fixes: mico picks `ranking.board=unified`; the second old look no longer names `voice_rooms.controls=extra_emoji` (its flags were empty in the old code: it drew the classic controls) nor `voice_rooms.header` (the second and third look wait for the rooms owner to confirm by the old lines); a test writes out every template page by page, so a swap of one look for another fails; the test refuses to run with a clear message when the module is refused for a broken signature.

## [1.3.18] - 2026-11-12
- The mico template picks `profile.me=mico` (the look the profile feature registered); mico waits now only on the home, card and header of the rooms.

## [1.3.17] - 2026-11-12
- The gift button is `gifts.button` (declared by the gifts feature): the first old look wore the picture one (its tokens had icon_controls on); the others, mico included (tego resolves tokens as theme_1 or base), the classic one, which is the default and is not named.

## [1.3.16] - 2026-11-12
- The ranking page is `ranking.board` (declared by the ranking feature): the second and third old looks wore the unified one, the others the classic one (the default, so the first look and the classic template name nothing; mico names `unified`: in the code of tego `isOldRankingUI` is true only for default and theme_1, so mico drew the unified one).

## [1.3.15] - 2026-11-12
- The rooms pages are `voice_rooms.*` (declared by the rooms feature): the templates pick their looks there (home, card, controls, visitors; header and the extra-emoji controls for the second old look, the slim header for the third; mico picks `voice_rooms.room_layout=mico`). `SLUG_NOT_YET` is gone. Mico still waits on profile.me and the home, card and header of the rooms.

## [1.3.14] - 2026-11-12
- `themes:convert-legacy` warns (dry-run and apply) about the pages of the old look that are not moved yet (`waiting` in the template: mico lists profile.me and rooms.home/card/header) and refuses `--apply` while any waits, unless `--force`; mico is a look every admin sees (no client-only mark, asserted); the slug test also checks that the feature whose slug a point starts with is the one that declares it.

## [1.3.13] - 2026-11-12
- The point of the gifts page is `gifts.sheet` (a point starts with the slug of its feature, `gift.sheet` was rejected by DeclaredLooks): the three templates, the lists of the tests, and a test that every point a template names starts with a feature slug.

## [1.3.12] - 2026-11-12
- Mico is a theme like the others: `layout.bottom_bar` offers the `mico` look (registered by the app) and the ready-made template `mico` (the second-hand legacy look `theme_mico` of tego) picks it. The pages mico changed whose mico look is not registered yet (profile.me, rooms.home/card/header) wait outside the template.

## [1.3.11] - 2026-11-12
- The name of the moments is not a look: `moments.wording` leaves the templates and the lists of the tests (the name is written inside the moments feature).

## [1.3.10] - 2026-11-12
- The list and the grid of the Live tab are looks of `live.list` (the live feature), no longer of the rooms home: the templates of the second and third old looks pick them there.

## [1.3.9] - 2026-11-12
- A look's `preview` is a webp, png or jpg path under the module's `Resources/public` (the panel draws it from the public folder); a path outside it, an absolute path or a URL is refused by the validator.

## [1.3.8] - 2026-11-12
- Note for the merge of the feature owners: `PENDING_PAGES` in `Tests/Feature/ThemeLooksTest.php` lists the pages whose owners have not merged their `slots.theme_looks` yet (`moments.wording`, `live.controls`, `live.profile_card`, `banners_splash.carousel`, `gift.sheet`, `rooms.*`); each owner's merge takes his pages out of the list (the test says so).

## [1.3.7] - 2026-11-12
- The template of the first old look (`naqi`) carries the stream buttons with pictures (`live.controls`, `live.profile_card` = `picture_icons`); a test checks every template made from an old look picks a look for every page that look changed.

## [1.3.6] - 2026-11-12
- A test checks every look a template picks is one its page declares (a look id typo would be dropped silently when the theme is made).

## [1.3.5] - 2026-11-12
- The profile page of the app (`profile.me`: classic, header_art, grid, chips) is declared with the pages of the app itself; the templates carry the profile each old client wore.

## [1.3.4] - 2026-11-12
- The templates name the pages as their features declared them (`banners_splash.carousel`, `moments.wording`); a test checks every page a template names is declared.

## [1.3.3] - 2026-11-12
- The templates no longer name `lives.page`: the list / grid of the Live tab are looks of the rooms home.

## [1.3.2] - 2026-11-12
- `theme_looks` is an official slot of the base: a feature declares its looks and is built without this feature (they are ignored); the detailed rules stay here.
- `themes:convert-legacy --apply` completes a theme made by an earlier run with the pages declared since (never changes a look already picked); the declared looks are read once per state of the switches; making a theme active takes the lock deleting takes.

## [1.3.1] - 2026-11-12
- The pages of the app itself (its shell, its sign-in screens, its own profile) are declared in `Resources/base_looks.json`, in the shape a feature uses under `slots.theme_looks`; a feature cannot declare a point the app owns.

## [1.3.0] - 2026-11-12
- The panel page "Themes": create a theme by name, pick a look for each page a feature declared (grouped by feature, with the preview), create one from a ready-made template, make it active or turn it off, delete it (the active one cannot be deleted); warnings for a look that is no longer offered and for an untested mix. Permission `themes.manage`.

## [1.2.1] - 2026-11-12
- The config answer's `theme` is never null: an empty theme (`{id: 0, looks: {}}`) when none is active or the themes switch is closed, so an app tells "no theme" from "an older server".

## [1.2.0] - 2026-11-12
- A theme is a name and a look per page: two new tables (`f_themes__themes`, `f_themes__theme_looks`), the slot `slots.theme_looks` a feature declares its pages and looks in, the active theme (`settings.active_theme_id`) in the config answer (`theme`, `themes_version`), ready-made templates, and `themes:convert-legacy` (dry-run unless --apply) that turns a stored look into a named theme.
- Requires only `base:settings`: each feature declares its own pages.

## [1.1.21] - 2026-11-10
- The empty live list uses the new texts: "No live broadcast right now" and "When someone starts broadcasting it will appear here".

## [1.1.20] - 2026-11-09
- Arabic text for the empty rooms list title ("No available rooms !!").

## [1.1.19] - 2026-11-03
- The empty palettes() answer leaves the catalogue: the looks port no longer has that question.

## [1.1.18] - 2026-11-03
- Corrects 1.1.17: only the shipped palette cards leave; the picker texts and the look names are unchanged.

## [1.1.17] - 2026-11-03
- A look carries no colours: the picker no longer fills the panel's colour fields (the shipped palette cards, `data-preset-*`, `palettes()` data and the client-exclusive `extra_presets` are gone); its texts say themes, not colour palettes.

## [1.1.16] - 2026-10-31
- Requires voice_rooms and login_phone only for now: reel cannot be installed yet (its own contract fails); the screens still draw reels, see the themes ports backlog

## [1.1.15] - 2026-10-31
- Declares what its screens draw: requires voice_rooms, login_phone, reel

## [1.1.14] - 2026-10-31
- Close wave: feature texts (en/ar), the panel line says "لوحة التحكم", app Arabic texts in Resources/i18n/app

## [1.1.13] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.1.12] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.1.11] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.1.10] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.1.9] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).

## [1.1.7] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.1.6] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.1.5] - 2026-10-27
- The look picker of Settings > App Appearance ("السمات (Themes)" / "اختر الثيم", the screens each look restyles, the colour set each one fills) moved here from the base's `admin/settings/app.blade.php`, unchanged: this feature registers it in the new `appearance.section` place (`PanelSlots`), drawn inside the appearance form so it saves with it. A base without this feature shows the colours only; saving the form without the block works (SettingsController keeps a stored look when the field is absent).

## [1.1.4] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).

## [1.1.3] - 2026-10-25
- Its tests moved into the module (Modules/Themes/Tests) from the base's tests/ folder; same tests, no code change.

## [1.1.2] - 2026-10-24
- A look can carry its own palette (the panel's shipped list names none of the looks); same behaviour.

## [1.1.1] - 2026-10-21
- The client-exclusive Mico preset is labelled `Mico` (no Arabic literal in PHP). Behaviour is unchanged.
- The catalogue answers `palettes()` (look id -> shipped palette, plus the client-exclusive presets of `app_ui.extra_presets`), so the base's panel and app-check name no theme. The duplicate `config/app_ui.php` of the base is gone; this module's config is the only one.
Clean separation audit (owner order 10-21): nothing removed, nothing to cut.
- Checked: no class, route, view, config, seeder or language key without a caller; no table of its own (nothing to drop); no `use` of another feature in the three add-ons or here (the add-ons reach only this feature's `VariantRegistry`; the base reaches the feature through the `UiVariants` port and its Null, bar the two base spots listed in the hand-off to the base owner).
- New test: an add-on that is not installed leaves no trace in the catalogue (not listed, not accepted, answered `default`).


## [1.0.0] - 2026-10-20
First version as a feature (the theme list and the stored look were base code before).
- New port `App\Contracts\UiVariants`: the base binds `NullUiVariants` (one look, `default`); this feature binds `ThemeCatalog`, which lists the registered, switched-on looks and the client-exclusive ones from `APP_EXTRA_UI_VARIANTS`.
- `app-check` tells the app the stored look only while it is on offer, otherwise `default`; the old new-theme flag counts only while `theme_1` is on.
- The panel saves `app_ui_variant` against that list (re-posting the stored one always passes), instead of storing any posted string.
- `config/app_ui.php` moved into the feature (`Modules/Themes/Config/app_ui.php`, merged by its provider).
- The three looks are add-ons: `theme_1`, `theme_2`, `theme_3`.
