# TGParty UI migration — execution ledger

Target repository: `taher616270-pixel/Happy-live`  
Working branch: `feat/tgparty-ui-adaptation`  
Source repository: `taher616270-pixel/TGParty` (`assembled/mobile`)  
Scope of this phase: mobile application pages, their visual components, navigation and every visible action. Admin console is a later phase.

## Non-negotiable preservation rule

The TGParty UI and interaction model are the reference. Happy Live's existing account identities, sign-in/session tokens, user records and current Cloudflare D1 database remain the identity/data foundation. UI work must not replace or reset those records. Feature actions must be connected to Happy Live endpoints/data before being considered complete; a decorative or placeholder button is not completion.

## Source-to-target page map

| Surface | TGParty reference | Happy Live target | Status |
|---|---|---|---|
| App shell, bottom navigation, tab lifecycle | `assembled/mobile/lib/src/features/layout/view/layout_page.dart`, `nav_tab_shell.dart`, `bars/classic_nav_bar.dart` | `frontend/lib/main.dart`, `widgets/custom_bottom_nav.dart`, `widgets/swipe_tab_host.dart` | Existing Happy Live shell inspected; parity audit in progress |
| Home / audio-room discovery landing | `assembled/mobile/lib/src/features/room/presentation/home/view/home_page.dart`, `room/home_looks/**` | `frontend/lib/pages/home_page.dart`, `pages/voice_rooms_page.dart` | Not yet verified for full parity |
| Feed / moments | `assembled/mobile/lib/src/features/moment/**` | `frontend/lib/feed/**`, `frontend/lib/pages/posts_page.dart` | Not yet verified for full parity |
| Own profile | `assembled/mobile/lib/src/features/profile/me_looks/me_page.dart`, `features/profile/**` | `frontend/lib/pages/profile_page.dart`, `edit_profile_page.dart` | Not yet verified for full parity |
| Public profile | `assembled/mobile/lib/src/features/profile/presentation/visitor_profile/**` | `frontend/lib/pages/public_profile_page.dart` | Not yet verified for full parity |
| Wallet / coins / transaction history | `assembled/mobile/lib/src/features/wallet/**`, `features/payment_gateways/**` | `frontend/lib/pages/wallet_page.dart` | Not yet verified for full parity |
| Chats / messages | `assembled/mobile/lib/src/features/chats/**`, `features/messages/**` | `frontend/lib/main.dart` (`_HappyMessagesTab`), `pages/private_chat_page.dart` | Not yet verified for full parity |
| Profile edit and account settings | `assembled/mobile/lib/src/features/profile/**`, `features/setting/**` | `frontend/lib/pages/edit_profile_page.dart` | Not yet verified for full parity |
| Room creation and room controls | `assembled/mobile/lib/src/features/room/presentation/**` | `frontend/lib/pages/create_room_page.dart`, `room_page.dart`, `room_settings/**`, `room_tools/**` | Not yet verified for full parity |
| Gifts, animations and overlays | `assembled/mobile/lib/src/features/gift/**`, `animated_media/**` | `frontend/lib/widgets/room_gift_sheet.dart`, `global_gift_banner.dart`, `services/global_gift_events.dart` | Not yet verified for full parity |
| Rankings, levels, search, mall and other destinations | `assembled/mobile/lib/src/features/ranking/**`, `levels/**`, `user_search/**`, `mall/**` | Existing matching pages/features to be mapped from the full target tree | Not yet verified for full parity |

## Completion gate for each page

A page is complete only after all of the following are checked:

1. Layout, spacing, colors, typography, icons, cards, sheets, dialogs and responsive behavior have been ported against the TGParty reference.
2. Every visible button, menu item, tab, swipe, pull-to-refresh and navigation action has a real destination or operation.
3. The action uses Happy Live's current authenticated session and Happy Live API/D1 data; it does not call the TGParty production backend.
4. Loading, empty, error, disabled, success and retry states are implemented.
5. No placeholder action remains and no control is presented as active if its operation is not wired.
6. Flutter analysis/build and relevant automated tests pass.

## Execution order

1. App shell and primary destinations.
2. Home/discovery page and all its nested tabs and actions.
3. Feed/moments and post creation/details/actions.
4. Own/public profile and profile editing.
5. Wallet, recharge/history and related destinations.
6. Chats/messages and their sub-pages.
7. Room creation/listing/settings and remaining room surfaces.
8. Gifts, rankings, levels, search, mall and secondary destinations.
9. Final page-by-page interaction audit and full Flutter web build.

This ledger is a tracking artifact, not a claim that the migration is complete. Rows remain unverified until implementation and testing are done.
