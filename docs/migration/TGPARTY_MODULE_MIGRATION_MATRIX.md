# TGParty module-by-module migration matrix

Source: TGParty `main`; counts are derived from the recursive Git tree. They count PHP files by path, not enabled runtime routes or verified capabilities.

| Module | Migrations | Entities | Controllers | Route files | Initial port classification |
|---|---:|---:|---:|---|---|
| AdvancedLogin | 4 | 0 | 2 | api | Exclude TGParty social-login account linking; replace only if Happy Live explicitly requests new provider functionality |
| AnimatedMedia | 0 | 0 | 0 | — | Asset/runtime dependency audit; no migration inventory |
| Banners | 46 | 6 | 2 | api | Partial: isolated TGParty splash schema + owner/admin CRUD + screen; isolated home-carousel/display/country-assignment tables + basic admin CRUD/screen added; deletion intentionally blocked until paid-request protections ported; country booking/approval, historical paid-request decisions, dynamic placement/event integration, authenticated public feeds, user-country mapping, source parity and end-to-end app integration remain incomplete; module stays disabled |
| Chat | 62 | 8 | 12 | api, channels | Candidate feature; user IDs and broadcasting/auth must be redesigned |
| DailyPrize | 16 | 4 | 3 | api, web | Candidate rewards feature + admin screens |
| Emoji | 9 | 2 | 3 | api, web | Candidate catalog + admin screens |
| Events | 22 | 5 | 3 | api | Candidate events/rewards; audit scheduler and jobs |
| Gifts | 82 | 7 | 10 | admin, api | High risk: user balance columns, gift delivery and idempotency |
| Levels | 37 | 5 | 4 | api, web | Candidate progression feature; identity and reward references need conversion |
| Live | 16 | 0 | 7 | api | Candidate live stream/control API; audit provider/webhook/realtime assumptions |
| Mall | 60 | 0 | 8 | api | Candidate catalog/inventory; purchase/ownership semantics need audit |
| Moment | 23 | 6 | 8 | api, web | Candidate social content; user IDs, moderation and media storage need conversion |
| Music | 8 | 1 | 2 | api, web | Candidate catalog; licensing/storage/streaming provider audit |
| PaymentGateways | 111 | 25 | 19 | admin, agency_api, api, country_sale, web | Highest risk: real-money payments, callbacks, agencies, withdrawals, permissions |
| Profile | 57 | 3 | 3 | admin, api | Candidate profile/social graph; never map numeric IDs by assumption |
| Ranking | 3 | 0 | 3 | api, web | Candidate read models; verify aggregation and cache dependencies |
| Rewards | 0 | 0 | 0 | — | Dependency/config audit; no migration/controller files in scanned tree |
| SwitchAccount | 3 | 1 | 1 | api | Exclude account switching; conflicts with Happy Live account/session model |
| Themes | 4 | 3 | 0 | — | Candidate theme metadata/assets; discover consumers and admin route registration |
| VoiceRooms | 112 | 21 | 22 | admin, api | Backend later; internal room UI explicitly deferred by user |
| Wallet | 90 | 11 | 8 | admin, api, withdrawals | Highest risk: balances, ledger, transfers, earnings, withdrawals |
| WordFilter | 4 | 1 | 2 | api | Partial port committed: isolated schema + admin CRUD/UI + audit + gated public feed + server-side checks on current Happy Live registration/profile/room-create fields; source dictionary import, end-to-end route verification, mobile feed integration and production 0003/Wrangler ledger remain outstanding |

## Counts and interpretation

- 22 module directories exist in the scanned source tree.
- 20 have module migration PHP files; AnimatedMedia and Rewards currently show no migration PHP files.
- The 20 migration-bearing modules account for 769 module migration PHP files.
- Counts of controllers/entities are filesystem counts and do not prove each file is reachable from an enabled route.
- Admin routes are not limited to files named `admin.php`: some modules use `web.php`, panel registries, provider registration, or central admin route declarations. The route filename column is a locator, not a complete admin feature count.

## Recommended dependency-aware execution order

1. **Shared foundations (no user auth changes):** feature config/settings, asset storage abstractions, external Happy Live identity contract, admin authorization boundary, audit/event infrastructure.
2. **Low-risk catalogs:** banners, emoji, themes, word filters, music metadata. WordFilter is the first partial implementation; keep its registry disabled until end-to-end validation.
3. **Social/content:** profile graph, moments, chat, moderation, reports, notifications; migrate external IDs and media ownership.
4. **Progression/rewards:** levels, ranking, daily prizes, events, mall inventory; verify scheduler and cache dependencies.
5. **Gifts and room economy:** gift catalog/delivery and room revenue only after ledger design and transactional/idempotency tests. Voice-room internal UI remains paused.
6. **Wallet and PaymentGateways:** last, after complete balance writer inventory, ledger reconciliation, callback security, refund/withdrawal state-machine tests, sandbox approval and separate admin controls.
7. **Admin panel:** port alongside each module but gate access through the isolated admin identity/RBAC model; then complete cross-module dashboard, reports, exports and audit review.

## Hard stop conditions

- Any route or model that depends on TGParty `User`, `AdminUser`, Sanctum, TGParty sessions, or direct auth tables must be adapted before it is exposed.
- Any unknown financial writer, unverified provider callback, missing idempotency guard, or unexplained balance discrepancy blocks wallet/payment rollout.
- Any room feature that changes the internal voice-room UI remains paused until user authorization.
- Do not run schema or data migrations against Happy Live D1. Do not deploy or provision the isolated database without explicit provider and production approval.
