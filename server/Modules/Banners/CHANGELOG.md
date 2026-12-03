# Changelog

## [2.2.13] - 2026-11-25
- Bulk delete is all or nothing: a list that names a banner twice (`5,5,6`, or `5,05`) or one that does not exist is refused whole (422, nothing deleted, no image file lost). The panel deletes the list one id at a time and stops at the first it cannot find, so such a list used to delete some of the banners and leave the rest. A trailing comma still names nothing more. And on `GET api/home_carousels` a `display_at` of `"0"` is the same cache key as no place (the query already read it as none). No data change

## [2.2.12] - 2026-11-25
- Review fixes. (1) Two admins approving, at the same moment, two paid requests for the same banner and the same place no longer lose one of them: `putOnShow` locks the banner row and then its display row for that place (the request row was the only lock) before it reads the end it lengthens, so the second approval waits and lengthens from the end the first one wrote; a test with a second process pins it. (2) `GET api/home_carousels`: a `display_at` that is not a place this feature offers no longer enters the cache key as itself (any caller could fill the cache with keys of its own making); every unknown value is one fixed key, the answer is the same (nothing). (3) The comment of the `BannerMarketplace` port and FEATURE.md no longer say the caller gives the coins back on a rejection (owner rule 2026-11-12: no coin is ever given back); FEATURE.md counts 4 panel screens, not 3. No data change

## [2.2.11] - 2026-11-17
- Big numbers (owner rule 2026-11-16): what a country paid for a placement (`superadmin_banner_requests.coins_deducted`) holds up to 9x10^15, as every coin value does. The 32 bit `int` column widens to `bigint` (still not null, default 10) by a migration that keeps `id` and `coins_deducted` first in `superadmin_banner_requests_backup_20261117` when the table has rows, and is safe to run again; down() narrows the column back only when every value fits. Filing a request for more than 9x10^15 coins (or fewer than 0) is refused before anything is written. Nothing else changes: no coin moves here, the screens and the API read the number as they did

## [2.2.10] - 2026-11-13
- The charge-king replay (reference install only) no longer names a per-language column in code: the legacy `general_roles` text columns are reached as `desc_<language code>` from a table of split texts keyed by code. Same rows touched, same result, safe to run twice; a test pins the restore per language and that a text an admin edited stays. Nothing in this feature has a field that exists once per language: the banner text is one field, and the panel, the rules and the API carry no `*_en` / `*_ar`. No data change

## [2.2.9] - 2026-11-12
- Tests only: the show page of an own banner and of a foreign one are pinned as ordinary responses (200 and 404), with the permission `show-banner` granted to the test accounts (without it laravel-admin's `Permission::check` ends the request in `Pjax::respond`, an `exit` that is the framework's and not the screen's). Nothing of the screen changes

## [2.2.8] - 2026-11-12
- Security: the country portal's banner screen is closed (404) to an account that has no country (a manager that is gone and its assistant) before anything is read or written: index, show, edit, create, store, update and destroy. Such an account used to be able to create a banner, which was stored under country 0, the one "country" every account without a country shares, and to open a banner of country 0. No data change; banners already stored under country 0 stay, and no account reaches them from this screen

## [2.2.7] - 2026-11-12
- The country of the portal's banner screen is read with `AdminRecordScope::accountScope()['area_ids']` (the signed-in account's territory), not `lookupAccount()`, which the port keeps for searching another account (a ratchet limits its callers). Same answer, same first positive id. No data change

## [2.2.6] - 2026-11-12
- Security (IDOR): the country portal's banner screen takes its country from the scope port (`AdminRecordScope::lookupAccount(auth id)['area_ids']`, the first positive id) and from nothing else. An assistant works in its manager's country (it used to read its own column, the country it was made with, so it could list, edit and delete the banners of a country its manager had left), and an account whose manager is gone has no country and reaches no banner. No country id of the request is read. No data change

## [2.2.5] - 2026-11-12
- The banner strip declares its look point `banners_splash.carousel` (`slots.theme_looks`): `classic` (default) and `compact`. Names are translation keys of this feature. No data change

## [2.2.4] - 2026-11-12
- `BannerRequestRejecting` (fired inside the rejection's transaction so that the payer could write down a refund owed) is gone: nothing listens to it now that a rejection gives no coin back. The rejection is the status flip with its decided_at/decided_by and the after-commit `BannerRequestRejected`. The words that still spoke of an owed or given-back coin (the controller, the event, the entity) are gone. No data change

## [2.2.3] - 2026-11-12
- The «Banners & Splash» row of the country portal's sidebar is this feature's own: it registers it in the `portal.menu` slot (portal `country`, order 5, no anchor: the rewards row of the portal anchors on its title; its link `/home-carousel` asks the permission `banner`), under its own key `country/banners_splash`, so the positions feature, which draws the sidebar, no longer names the banners. The row follows the feature: it is not drawn while the feature is closed. No data change

## [2.2.2] - 2026-11-12
- The bell of the account that filed a banner request is rung by the banners through the feature call `country.notify` (one array: account, type, title, message, link, data; see `Support/CountryBell`), after the commit of an approval or a rejection, instead of the positions feature listening to the banners' events by name. Nobody owns the call: nothing rings, the decision is untouched. The texts are this feature's strings (ar/en). No data change

## [2.2.1] - 2026-11-12
- A rejected banner request gives no coin back, to anybody (owner decision): the words that said it refunds are gone from the strings, the events' notes and the doc, and the tests that built on the refund (the refund job, its redispatch command, the double-credit and the wrong-wallet cases) are replaced by tests that a rejection, a replay of its event, a failed placement and a race of rejections leave the wallets and the ledger as they were. The listener that still refunds is the positions feature's to remove. No data change

## [2.2.0] - 2026-11-12
- The country portal's banner screen is this feature's: `slots.panel_screens` declares `country-home-carousel` (`portals.country`, resource `home-carousel`, every verb as before) with `Admin/Controllers/CountryHomeCarouselController` and `Concerns/CountryBannerScreenTrait` (moved from AdminPositions, with their tests under `Tests/Feature/Country`). The scope guard is unchanged (every id of a batch must be a banner of the account's country, a banner shared with another country is refused, #456). The form offers the announced event kinds like the admin form and no room type any more. No `requires` on the country portal: the screen shows where that portal is installed. No data change

## [2.1.0] - 2026-11-10
- The kinds of event a banner can open are announced by the features that own the pages: `App\Support\BannerEventTargets::announce(key, owner, label, surfaces:, url:, pair:)`. The forms (carousel and opening banner) offer the announced kinds and no event choice when none is announced; the link of a banner is built by the owner of its kind (`OWN_URL`, a closure, or none); a pair of winners is carried by the kinds that say so. This feature names no kind any more: `weekly_star`, `charge_event`, `event_period`, `weekly_cp`, `cp_event`, the `generalRole` relation (its null twin `Config/null_relations.php` is gone) and nine kind labels are out of it
- Until the events feature (and CP for its pair) announce their kinds, the forms show no event choice and an event banner is served with no link. Ship this version together with the announcements
- A banner whose kind nobody announces (its feature is off) stays and is served, with an empty link; it no longer takes the typed link of a banner of kind `event` for every `event_type`

## [2.0.5] - 2026-11-10
- `GET api/home_carousels` asks one thing, `display_at`. The `type` and `category` filters and the `country_id` answer of the older apps are gone: the app never sends them and no feature or page of this server links to them (grep of app, Modules, routes and the app's lib). Asking with them is the same as asking without. No data change

## [2.0.4] - 2026-11-10
- Panel kit: the empty cell of an image column is the kit dash (`KitCell::trunc(null)`), not a hand-made muted span; the hidden element that hands the words and the address to the panel scripts is the view `banners::scriptConfig`, not HTML written in the controllers; the clock under a placement switch is a `pnl-hint`. No behaviour change
- Texts only: five texts nothing reads any more are gone from en and ar (the old pending-request and already-displayed refusals, `Enter value`, `Banners are not available.`)

## [2.0.3] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of reject, months, Action completed successfully!, Are you sure you want to approve this request?, Are you sure you want to reject this request?, label_unknown, Inactive, Owner, Pending, Country. The panel and the API read the same texts from the base. No behaviour change

## [2.0.2] - 2026-11-10
- `BannerMarketplace::refusal`, `latestRequest`, `lockRejected` and `reopen` are gone (the port, its service and the closed-feature port): no feature that sells places calls them any more, banners of a country are free and use `showInCountry`. `file()` stays. The tests that tested only them went with them
- Tests only: the race worker announces its two places after a `StripPlaces::flush()`, so a feature that announces a country place in the same process does not make it throw

## [2.0.1] - 2026-11-10
- Texts only: the keys that several features carried with the same text (and the same spelling mistakes) are defined once, right, in the base (resources/lang); this feature drops its copy of Resend. The panel and the API read the same texts from the base. No behaviour change

## [2.0.0] - 2026-11-09
- Breaking: a banner shows in the list pages that installed features announce (`App\Support\StripPlaces`), not in the four fixed places any more. `Placements::ALL` is gone (`Placements::ids()` reads the announced places); the panel offers them, the API serves `display_at=<announced place>` and anything else (an older app's `home_top`, `home_middle`, `discover`, `country_id`) serves nothing. A banner kept for countries is shown to the users of those countries in every place it shows in; the picker no longer needs a country place
- `home_carousel_displays.display_type` is a string, not an ENUM. Migration `2026_11_09_100000` moves the rows of `home_top`, `home_middle` and `country` to `rooms_list` (a banner that held several keeps one row that lasts as long as the longest), follows the waiting and approved country requests (`notes`), leaves `discover` as data nobody serves, and copies everything it changes to `home_carousel_displays_backup_20261109` and `superadmin_banner_requests_backup_20261109` first
- The market text (twelve languages) and the module description no longer name the four old places: they say the banners appear above the list pages that other installed features announce
- The market text (twelve languages) says a country manager adds banners for his country free of charge (shown at once or after approval by a setting), and no longer says a country pays coins for a place
- Rollout order: this version must go out together with the features that announce the places (`StripPlaces::announce`: the page owners) and with the app version that asks for `banners.strip`. Until they are there the panel offers no place and the API serves nothing. The migration moves the rows of the old `live` place to `live_list` too
- Approving a request for a place no installed feature announces (a retired one such as `discover`, or one whose feature is not installed) is refused: the request is rejected and the payer is refunded through the rejection, instead of being approved for a time nobody sees
- Showing a country manager's banner in the country place never shortens or rewrites a row that is already there (an admin's banner with no end stays with no end; a shorter one is lengthened)
- The restore touches a row only while it is exactly as the migration left it (same banner, the moved place, the end, duration, unit and status of the backup): a row changed or deleted since (a paid extension, a switch-off) is counted in `skipped` and left alone, and a row the merge removed comes back only while the row it was merged into is unchanged. Both backup tables are written first and either one that cannot hold everything stops the migration with an exception before any row changes
- `home_carousel_displays.booked_country_id` (migration `2026_11_09_200000`, which replaces the yes/no `country_booked` the first migration of 2.0.0 added): the country whose manager's booking created the row. A booking rewrites a row only when it is that country's own and has an end; an admin's row, a row another country booked, a row an admin edited since (the panel empties the column) and a row with no end are never written, the banner is only added to the country. A row that carried the old mark becomes nobody's
- `Modules/Banners/Database/Scripts/restore_places_20261109.php` (dry run unless `--apply`) puts the rows and the request notes back from the two backup tables; `down()` still deletes nothing
- The country manager's banner and its approval request go to the place announced with `country: true`; no place announced = the banner is kept for the country and shown nowhere yet
- The answer of the API drops `display_discover`, `display_home_top`, `display_home_middle` and `display_country`; `countries` comes with every banner kept for countries. The carousel settings page says where banners appear
## [1.7.7] - 2026-11-09
- The splash create page opens when the events feature is installed (the event choice is a select, the panel's radio cannot drive a cascade); the event choice names are the feature's own text (الأحداث with its hamza)
## [1.7.6] - 2026-11-09
- The banner requests page title comes from the translation (it was the English key in the page head); "Publish Now" reads النشر الآن in Arabic
## [1.7.5] - 2026-11-08
- The carousel switch column is titled "Status" (Arabic: الحالة)
## [1.7.4] - 2026-11-08
- The carousel settings section carries the same name as its menu item and page ("Carousel Settings"); the panel-text test checks it
## [1.7.3] - 2026-11-08
- Panel audit: the banner requests page is titled "Banner Requests" (Arabic: طلبات البنرات) in the page, the menu and the keys instead of the class name; the carousel settings text, the paid-banner refusals and the market text are standard Arabic with no dialect and no English name inside a sentence; Splash and the home carousel each keep one Arabic name; the grid column of the carousel switch has its own key ("Banner enabled")
## [1.7.2] - 2026-11-06
- A request that names no place and no country serves the banners that show in at least one place this feature offers (a banner an old server kept only for a place that is gone is not served)
## [1.7.1] - 2026-11-06
- Tests only: the two checks that the places of an old server are served nowhere moved into the no-voice-place guard test
## [1.7.0] - 2026-11-06
- `home_carousels.owner_id` is gone: the answer of the API no longer carries `owner_id` (the app reads it with a default of 0) and a migration drops the column after copying the values it holds to `home_carousels_backup_20261106`. The `home_carousel_displays.display_type` values `room` and `in_room` stay as data and are neither served nor offered (a `display_at` the places do not list serves nothing)
## [1.6.0] - 2026-11-06
- The banners know no live broadcast either: the live placement and its "Live Tab" and "Display Live" names, `display_live` of the answer and of the requests grid are gone; the "Party Tab" names became "Home Tab"; no home tab is named any more: the home placements follow the tabs `HomeTabs` reports open. The paid country request tests wait for admin_positions (the screen that filed a paid request was removed there)
## [1.5.0] - 2026-11-06
- The banners know no room: the in-room placement, the banner type that opens a room (and the room card, `isLocked`, `display_in_room` of the answer), the PK event banner type, the owner picker and every room word of the strings and the docs are gone; the `home_carousels` and `home_carousel_displays` rows that already hold them are left to the migrations
## [1.4.1] - 2026-11-06
- Tests only: the home carousel form tests moved in from the daily-prize reward forms test (the url is drawn for the link type alone where Events is not installed; a duration past its unit ceiling is refused in words)
## [1.4.0] - 2026-11-05
- The tabs' placements (Party Tab Top/Middle, Live Tab, Discover Tab) are offered only while a feature draws that tab (`HomeTabs`); the "Banner Requests" menu row shows only where the countries answer (`menu.row_gate`); rows already saved are kept
- The banners are free: the "Price for 1 day" fields of Carousel Settings and `BannerMarketplace::hourlyPrice` are gone (the old `live`, `home_top`, `home_middle`, `discover` settings rows stay in the table, unread). Carousel Settings is now the last item of the section
- `GET api/home_carousels` takes the country of the signed-in account, never the `country_id` the client sends (that parameter only asks for the country carousel); a banner kept for some countries is served, in every place, only to the users of those countries
- Carousel Settings has a switch for the banner a country manager saves: Automatic (default, as before) or Needs approval (the banner stays his and goes on show only when an admin approves the request it files, for no coins)
## [1.3.7] - 2026-11-05
- The in-room placement (panel grid, form, `display_in_room` in the API) belongs to the voice rooms feature: it is offered and served only where `rooms.banner_room_cards` answers; rows already saved for it are kept
- The panel menu titles "Banners & Splash" and "Banner Requests" have their Arabic (they showed in English)
- Migrations checked: none seeds banner content (the one that writes `home_carousel_displays` only mirrors rows that already exist)
## [1.3.6] - 2026-11-03
- A delete whose id is not plain digits ("969abc", "+972", "973.0", "974e0", "979%20": MySQL reads them as an id) is refused before the panel removes the image, like a banner that cannot go
- A save of a paid running placement cannot give it an end before what was paid for (`paid_until`), also when it had no end
- Tests: the controller's 422 on a failed approval, the read-back of what an approval wrote, a lifetime placement that was off, and the duration default as a SET DEFAULT on a column that lost it
## [1.3.5] - 2026-11-03
- The duration default (2026_11_03_100000) is now `ALTER COLUMN input SET DEFAULT 0`: the type and the stored values are not rewritten (it was a MODIFY, which the installer counts as destructive and stopped the install). A server that already ran it is unchanged
- Approving a request on a placement that has no end (lifetime, running) leaves it with no end; before, the approval turned it into the paid hours and shortened what the admin had set. The request still records `paid_until`, so it protects the placement only for the paid hours
## [1.3.4] - 2026-11-03
- A delete of a banner that carries a running paid placement, or whose paid request is waiting, is refused BEFORE the panel removes the image file (the refusal used to come after: the banner stayed and its image was gone, and the answer said "Delete succeeded"); a batch with one such banner deletes nothing. The same question is on the marketplace port (`deletionRefusal`) for the country portal's own form
- An approval lengthens a running placement from its current end by exactly the paid hours, whatever unit the admin counted it in (a placement of months was recomputed from its start, came out shorter, was refused by the placement guard in silence and the approval committed with the coins taken). What was written is read back; when it does not land the approval is rolled back and the request is rejected and refunded, and the panel answers 422
- A request records `paid_until` (2026_11_03_110000, the end of the placement its approval put on show; approved rows that exist get the decision plus the paid hours): a placement is protected only until then, so a request approved months ago no longer locks a placement the admin put in the same slot since
## [1.3.3] - 2026-11-03
- One rule for a placement a country paid for and that is still running: it is never shortened, switched off, hidden or deleted, from any door (the form, the grid switch, the display switch, the delete, a script that saves the model); lengthening it to a date is the only change
- Switching a paid placement on only switches it on (it no longer rewrites its time from the banner duration); an approval always puts the placement on show (status on), also over one the admin had switched off
- A paid placement is not turned into a lifetime one by an edit, and one that has no end is still held while what was paid for has not passed
- A banner that carries a running paid placement cannot be deleted or switched off (form, grid switch, or a direct save); a country placement that is paid for keeps its time when the banner is shown in a country again
- home_carousels.input gets its default (0) back (2026_11_03_100000): a row written without a duration is no longer refused by the database
## [1.3.2] - 2026-11-03
- The grid switch of a placement refuses (422, with a message naming it) to turn off a placement a country paid for and that is still running; turning it on, a free placement, and a paid one whose time is over are unchanged
## [1.3.1] - 2026-11-03
- Editing a banner no longer shortens or removes a placement a country paid for and that is still running: the edit keeps its time and may only lengthen it; taking it off the banner is refused with a message naming the placement and nothing is saved. A paid placement that has ended, and every free placement, are set by the edit as before
## [1.3.0] - 2026-11-03
- Tests only: every api asked the way the app asks it (with the rooms, the events and the countries absent and answering), the marketplace service, and the banner texts through the Arabic bundle; the install/remove trial's menu control opens the scratch switch
- No longer requires profile: the countries of the banner form and of the per-country placement come from the profile feature's FeatureCalls (countries.enabled, countries.names) when it is installed; without it the Country placement and picker are not offered
- One list of placements and duration units (Support/Placements) shared by the panel grid, the form, the switch and the entities; the panel's placement cell is a kit view with no inline style
- A link the app opens from a banner is http or https only (the form refuses other schemes; the API serves anything else as no link)
- The banner requests and splash grids draw kit badges and kit images (no bootstrap text colours, no inline style, no emoji)
- The banner form saves exactly the placements chosen (the legacy per-placement request keys nobody posts are gone)
## [1.2.45] - 2026-11-01
- Code only: the follow, UID and country classes it names moved into the profile module (renamed namespaces, same behaviour). It requires profile@^2 (the profile 2.0.0 holds personal data, follow and the UID).

## [1.2.44] - 2026-10-30
- Panel scripts moved into the feature's own files (slots.panel_assets): no Admin::script/style from PHP, no script loaded from outside; the carousel placement switches use the kit switch
- The banner tests that need another feature's tables (country coin purchase, rooms) skip on a server without it; a stray inventory test left the module
- Feature name and description texts (en, ar), the Arabic app texts, the banner requests menu row, the two backup tables declared, the old Arabic wording of the request message, a stray key of another feature removed

## [1.2.43] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.2.42] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.2.41] - 2026-10-29
- Base-clean round 11: single-feature helpers and statistics sections moved in from the base, neutral language keys and comments; no behaviour change.

## [1.2.40] - 2026-10-29
- Neutral wording and comment cleanup from the final base review; no behaviour change.

## [1.2.39] - 2026-10-29
- Base clean-up round 7: wording, helpers and wire keys the base owned, moved into the features

## [1.2.38] - 2026-10-28
- Base-clean: test helpers only this feature's tests use live in its Tests/Support

## [1.2.37] - 2026-10-28
- Base-clean: the admin_users / user_settings columns this feature owns are added by its own guarded migration; base text and lang cleanups

## [1.2.36] - 2026-10-28
- Base-clean: the base lists no reward type or retired gate of its own (registered here), generic panel class names, tests moved in

## [1.2.35] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.2.34] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.2.33] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.2.32] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.2.31] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.2.30] - 2026-10-27
- The BannerMarketplace port moved in from the base (no behaviour change).
- Base clean: public calls and slots in place of base-owned user-hub code (badge.grant, balance column and card, events winner card, no-family filter, level image)
- The event winner card call is named event_spotlight.previous_winner_card
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.
- Base cleanup: BD questions are feature calls, positions part of the panel-account screen, portal registry (login gate and sidebar), regions asked as feature calls
- User hub cleanup 10-27: macros, statistics, rooms tab and list slots moved to their features; call sites and tests follow

## [1.2.24] - 2026-10-27
- The user switch show_announcement of the close-effect screen is registered from here (RoomEffectSwitches).

## [1.2.23] - 2026-10-27
- PackageReward (the package_rewards rows) lives in Inventory; the features that register a relation on it or read it require inventory.

## [1.2.22] - 2026-10-27
- Tests of this feature moved in from tests/ (names unchanged)

## [1.2.21] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.2.20] - 2026-10-27
- The test no longer expects a base fallback for the banner URLs.

## [1.2.19] - 2026-10-30
- Its words (lang keys) moved here from the base language files.

## [1.2.18] - 2026-10-30
- The default winner picture is avatars/ (the uploads folder rename).

## [1.2.17] - 2026-10-30
- The imagePath form field moved here from the base; registers its upload folder.

## [1.2.16] - 2026-10-30
- The race-test worker scripts and fixtures of this feature moved from tests/ into Modules/Banners/Tests (same file names; only the paths changed).

## [1.2.15] - 2026-10-30
- Tests helpers that named this feature moved into Modules/Banners/Tests (names identical; namespace and paths only).

## [1.2.14] - 2026-10-30
- The feature's tests moved from tests/ into Modules/Banners/Tests (file names and test names identical; only the namespace and paths changed).

Every released version of this module, newest first. The date is the day the version was released; the notes are what a buyer reads.

## [1.2.13] - 2026-10-26
- The API replies carry uid and id only (public_id / base_id are gone); the draw of the UID belongs to the UID add-on.

## [1.2.12] - 2026-10-27
- Tells appgo:smoke-webviews where its banner and carousel pages are (SmokeProbes); the command names no banners.

## [1.2.11] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.2.10] - 2026-10-27
- The seeder block that dropped the dead Offers leaf is this feature migration now: 2026_10_29_100600.
- Carousel settings, banner list and request screens use the kit: form section and fields, badges, product image, user cell and kit buttons; no style tags or inline styles.

## [1.2.9] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.2.8] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.2.7] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.2.6] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).
- Tests of this feature that failed on a base installed alone moved into the module (Modules/Banners/Tests) and follow the code where it is now; no code change.

## [1.2.5] - 2026-10-25
- Tests of this feature that failed on a base installed alone moved into the module (Modules/Banners/Tests) and follow the code where it is now; no code change.

## [1.2.4] - 2026-10-25
- Its tests moved into the module (Modules/Banners/Tests) from the base's tests/ folder; same tests, no code change.

## [1.2.3] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.2.2] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.2.1] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.2.0] - 2026-10-21
- Stands alone: the room a banner opens is asked of the voice rooms feature through the base's FeatureCalls (`rooms.banner_room_cards`, and `rooms.audio_room_id` for the owner picker) and an event banner needs the events feature. Where either feature is not installed its banners are not served, and the panel does not offer the choice. No class of either feature is named any more.
- Dead code removed: `BannerServices`, the unrouted `BannerController::index` and its cache, `HomeCarouselDisplay::addDuration` / `getRemainingTime`, the unused hooks and accessors of `HomeCarousel`, the never-called `scripts()` of the splash screen, the upload callback of the carousel form that stored nothing, and the placement setters nothing called. The two copies of the end-time arithmetic of a display are one.
- The splash "Publish now" switch no longer reads the request inside a model hook: toggling `is_active` in the grid used to un-publish the banner.
- Dead columns dropped (their values are copied to `home_carousels_backup_20261021` / `banners_backup_20261021` first): `home_carousels.display_*` (5), `display_at`, `contents`, `duration`; `banners.sort`, `created_by`, `updated_by`. The unused `room` value of `home_carousel_displays.display_type` goes too when no row holds it, and the `room` price default with it. No table is dropped: the six tables are all in use.
- Behaviour of both API URLs is unchanged on a full build.

## [1.1.2] - 2026-10-21
- Round 2 gate: the changelog listed a 1.0.0 that was never signed or released (the first release is 1.1.0); its notes are kept below and the entry is gone. Behaviour is unchanged.
- First release as a module of its own: the home banners and splash screens, switchable from the panel like any other feature.

## [1.1.1] - 2026-10-20
- Names the rooms' classes by their new place (the rooms feature moved them from `app/` into its modules; the old names still resolve, but a type-hint or a container key is read as written).
- Behaviour is unchanged.

## [1.1.0] - 2026-10-20
- Separated into its own feature (code, panel, switch and migrations move with it); see FEATURE.md.
