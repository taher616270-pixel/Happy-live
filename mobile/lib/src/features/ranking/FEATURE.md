# Ranking (app) - version 1.6.2

Matches the server feature `ranking` 1.6.x (`Modules/Ranking`; the server's 1.6.3 is docs only). Owner: wael-ranking.

## What it does
- The rankings screen (`/rank_screen`, drawn by the look the theme chooses for `ranking.board`: `classic`, the default, `unified`, or `naddy`, the Naddy Star theme's; the data, the boards and the route are the same): wealth, charm, games, lucky, plus the boards other features register (the agencies board is the agencies feature's own tab; there is no couples board). Each board has three podium frames and a background the panel can swap (`ranking.frame.<board>.<place>`, `ranking.background.<board>`); the app draws the uploaded ones and keeps its bundled picture for the rest.
- The prize button (a cup in the top bar, an icon the panel can swap: `ranking.header.prizes`): drawn only for a board the server has prizes for; it opens a sheet of the places and what each is paid for the open period.
- On the home: the trophy in the header, the wealth/charm cards on the tab body, and the top-users stars strip in the "All" tab. It also loads and refreshes its own data (the home page knows none of it).

## Add-ons
- `ranking_rewards` (server add-on, requires `ranking`): daily/weekly/monthly prizes. The app has no screen to set the prizes; the prize button of the ranking page reads `GET ranking/prizes` (no add-on: the button hides), and the prize reaches the user through the normal notification and bag/wallet paths. Nothing to install or remove in the app.

## Depends on
Base only: `core/base/slots.dart` (`homeActions`, `homeShownHooks`, `homeRefreshHooks`), the `ranking.tab` place, the server `app-check` switch `ranking`. The server sends no scores a user may not see; the app draws what it gets.

## How it plugs into the base
- `RankingModule` (`ranking_module.dart`): DI, the `/rank_screen` route.
- `ranking_home_slots.dart`: the stars strip (`HomeActionPlacement.body`), the first-load hook (`homeShownHooks`) and the pull-to-refresh hook (`homeRefreshHooks`).
- Entry points that other screens draw read `rankingEntryVisible` (`features/games/ranking_entry.dart`), true only while the module is in and the switch is open.
- Base seams left (name only, no logic): `Routes.rankScreen`, `EndPoints.getTopUrl/getTopUserImage`, `RankingEntity/RankingModel` in `core` (the agency/family boards share them).

## Light and dark
One stage for every board: a picture that is dark in both looks (`ranking_stage.webp`), with the kit's scrim under the header. What is written over it takes the kit's fixed inks (`RankingColors.headerInk`, `underArt`: the only two places the feature reads the dark column, guarded by `ranking_no_decor_hue_test.dart`), so the page looks the same in both looks by design. The sheet, the rows and the reader's own row are `AppRole` colours; there is no colour per board (a board differs only by the unit icon after its figures). The feature holds no fixed colour (`ranking_has_no_fixed_colors_test.dart`).

The geometry is measured, not eyeballed: the podium's sizes come from the screen width and the frame art's canvas (`RankPodium`), the sheet reaches the foot of the page whatever the number of rows, and the reader's row is pinned under it with the bottom inset of the phone (`ranking_board_states_test.dart`, `ranking_sheet_geometry_test.dart`).

## Removing it
`tools/feature.sh ranking off`. The trophy, cards, stars strip, route and both hooks go; screens that pushed `Routes.rankScreen` (games tab, home) hide through `rankingEntryVisible`.

## للمطورين

Using the ranking from your feature (the heading is Arabic so the market page finds it; the text is English like the rest of this file).

- Add a board to the rankings screen: register a `PlaceEntry` in the `ranking.tab` place from your module (the agency does it): `data['titleKey']` and `data['builder']` (`Widget Function(BuildContext, Map<String, Object?> scope)`; the scope carries the screen's look). A board closed by its own switch simply disappears.
- Send the user to the screen: `Navigator.pushNamed(context, Routes.rankScreen, arguments: <legacy board index>)` and only draw the entry while `rankingEntryVisible`.
- Fetch a board from code: `import 'package:general/src/features/ranking/api.dart'` (`FetchRankingUC`, `RankingBloc`). Do not import anything else under `features/ranking/`.
- Open the screen without importing it: the place action `ranking.open` (`PlaceActions.fire('ranking.open', {...})`), with `{'context': <BuildContext>, 'tab': <legacy board index>}`.
- Events: none sent, none heard.
- Slots it declares: `ranking.tab` (boards of other features) and the theme look `ranking.board` (`classic`, `unified` or `naddy`). Slots it fills in the base: `homeActions` (`ranking` trophy, `ranking_cards`, the stars strip), `homeShownHooks` and `homeRefreshHooks`, and the icon keys of the panel above.
- Actions (calls): none besides `ranking.open`. Server calls: `POST ranking`, `GET ranking/top_user_ranking`, `GET ranking/prizes`.
- Wallet: none (the app draws no coin and pays nothing).
- Requires: the base, the kit components `board_standing` and `ranking_kit`, the feature `animated_media`, and the server switch `ranking` (`app-check`).
