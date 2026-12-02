# TGParty feature manifest registry index

Source: `taher616270-pixel/TGParty@main`. These JSON files are extracted from each module's `feature.json` manifest. They capture declared dependencies, owned tables, admin screens, portal scopes, menu entries and permission keys.

## Registry batches

- `tgparty-screen-registry-01.json`: AdvancedLogin, AnimatedMedia, Banners, Chat, DailyPrize.
- `tgparty-screen-registry-02.json`: Emoji, Events, Gifts, Levels, Live.
- `tgparty-screen-registry-03.json`: Mall, Moment, Music, PaymentGateways, Profile.
- `tgparty-screen-registry-04.json`: Ranking, Rewards, SwitchAccount, Themes, VoiceRooms, Wallet, WordFilter.

## Manifest totals

- 22 module directories inventoried.
- 79 module-declared admin screens across the 22 manifests.
- 248 declared module permission keys.
- 20 modules have source migrations; 2 do not.
- Counts describe manifest declarations only. They do not prove that routes are currently active, that the controller is reachable, or that the screen is safe to expose in Happy Live.

The base Laravel Admin platform screens are separate from these module-owned screens and are inventoried in `TGPARTY_ADMIN_PANEL_AUDIT.md`. Some module controllers and route declarations exist outside the manifest's declared screen list; they require a separate route/controller parity audit.

## Use in the port

For each screen, compare the source controller and routes with the manifest's permission and portal scope. Rebuild its UI and API on the existing Happy Live admin application. Do not infer authorization from the menu entry. All reads, writes, bulk actions, exports and nested-resource operations must enforce server-side permission and object scope. Do not import TGParty admin accounts or sessions.

Financial screens (PaymentGateways, Wallet, Gifts) remain blocked pending ledger and provider-state-machine parity. VoiceRooms internal UI remains deferred. WordFilter has a partial implementation documented in `TGPARTY_WORD_FILTER_PORT.md`, but it is not enabled.
