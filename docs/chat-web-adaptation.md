# Chat feature — verification, web rebuild design, Pusher, control panel

Package reviewed 2026-12-18: `feature-chat-1.21.52.zip` (App Go `chat`
1.21.52). Verified by SHA-256 comparison without running package or
repository code. The zip is not committed; no secrets were found in it
(environment variable names only).

## Verification: already installed in mobile + Laravel

Byte-identical to `main`: `server/*` ≡ `server/Modules/Chat` (354/354,
`feature.json` version 1.21.52, requires `base:users@1` + Pusher service,
optional mall/profile/vip) and `app/lib`+`app/packages` ≡ `mobile/`
(203/203). Zero modified files, zero Happy-live customizations at risk.
Only the package's 128 Flutter test files are absent from the repo;
importing them is a separate optional decision. **Nothing to install or
update in mobile+Laravel; all work below is rebuilding the feature's
semantics in the web track, without touching the other track.**

Web and mobile conversations are **not shared** (D1 UUID users vs Laravel
integer users). This build does not unify them; that remains a separate
product decision.

## Web chat today vs the feature

Today: migration `0044` (conversations/members/private_messages, text
1–2000 chars), four Worker endpoints (search, list/create conversations
incl. groups, list/post messages, mark read), `TGPartyChatsPage` +
`PrivateChatPage` with 1–5s polling, no realtime socket for private chat.
Admin panel has "الدردشة والجروبات" / "الدعم" menu items with no routes
behind them; reports cover rooms/profiles only; no chat settings,
statistics, or conversation view.

Missing vs the feature: media messages, reply, reactions,
delete-for-me/for-all, edit window, offline sync (`server_seq` +
`client_key`), realtime with typing/presence, chat reports, pin/clear/
mute, contact-admin and admin broadcast, chat settings and statistics.
Groups already exist on web (separate add-on in the package) and stay.
Contact discovery by phone number is not suitable for web; Happy ID
search already covers discovery.

Web-incompatible package code is not copied: drift/sqlite3 and hive
(→ `shared_preferences`/IndexedDB), `dart:io` (→ `XFile`/bytes),
voice_message_package/audio_waveforms (→ MediaRecorder via conditional
`dart:js_interop` stub/web + existing audioplayers), flutter_contacts
(dropped), Pusher Flutter fork (→ pusher-js, below), dio/get_it/bloc
(→ existing http/provider). This is a rebuild in Happy-live's structure
with the feature's shape and semantics, as requested.

## Landed in this round

- `backend/worker/migrations/0071_chat_foundation.sql`: gapless
  per-conversation `server_seq` + `conversations.next_seq`, `client_key`
  idempotency (unique per sender), message `kind`/media columns,
  `reply_to_id`, `deleted_for_all_at`, member pin/clear/read-seq state,
  `private_message_reactions`, `private_message_deletions`,
  `chat_reports` + `chat_report_messages` snapshots, and seeded
  `chat_settings` for the panel's general/media/contact tabs.
  Deployment gate: apply once, before Worker code uses the new columns;
  not re-runnable; back up production D1 first.
- `backend/worker/tests/chat-foundation-sql.test.mjs`: executes 0071 on
  in-memory SQLite (seq backfill, client_key uniqueness, media shape,
  reactions/deletions, seeded settings).

## Build design (next wiring round)

**Worker** — new `backend/worker/src/chat_api.ts` on the
`games_api`/`cannon_api` pattern, receiving the existing auth/json helpers;
`index.ts` touch is import + ~6-line delegation + Env fields, and removal
of the old ~150-line chat block so it cannot shadow the new routes.
Endpoints: list/create conversations, messages with seq/client_key/reply/
image (ImageKit, already active)/edit-within-window/delete-for-me/
delete-for-all/react/pin/clear/mute, `sync?since_seq`, `report`,
`pusher/auth`, `chat/config`, and admin `admin/chat/{stats,reports,
reports/{id}/status,settings,pusher-status}`. Admin permissions reuse
`reports.read/manage` and `dashboard.read`, settings owner/admin; every
admin action audited in `admin_audit_logs` (relational actor from 0070).

**Pusher (approved by owner)** — new `backend/worker/src/pusher.ts`:
channel auth signing (HMAC-SHA256 via WebCrypto), encrypted-channel
shared-secret derivation, NaCl secretbox payload encryption (WebCrypto
has no XSalsa20-Poly1305; small vendored implementation or tweetnacl,
verified against package test vectors), event publishing via Pusher HTTP
batch API after D1 commit (`waitUntil`; publish failure never fails the
send — clients catch up by `server_seq`). Channels mirror the original:
`private-encrypted-chat.dm.{a}_{b}` (message/deleted/reacted/seen/edited),
`presence-chat.dm.{a}_{b}` (online now, refused when presence hidden),
`private-chat.typing.{a}_{b}` (`client-typing`), `private-user.{id}`
(`chat-updated` ids/counts only). Auth endpoint verifies session, pair
membership, block/hide state, and presence hiding. Client events must be
enabled in the Pusher dashboard (documented setup step).

**Web client** — pusher-js via CDN in `frontend/web/index.html` with a
conditional `dart:js_interop` bridge (stub/web, existing pattern); new
`frontend/lib/chat/` (API client, Pusher bridge, send queue in
`shared_preferences`); evolve `TGPartyChatsPage`/`PrivateChatPage`
instead of a third copy. No new pub dependencies.

**Control panel** — activate the existing chat menu item as "الشات" with
tabs: statistics, reports (reported-message snapshots only by default;
general conversation browsing needs an explicit owner decision, separate
permission, and per-open audit), settings (general: stranger message cap,
edit window, pin limit, forward/min; media: image/video/audio/file
toggles, size caps, link preview; contact: support name/avatar), and
Pusher status (configured yes/no per variable name only, missing-key
warning, setup guidance, optional signed connection check, audited).

**Configuration — entered in the control panel, applied automatically**
(owner requirement): the panel gets a Pusher settings section where the
owner enters `app_id`, `key`, `secret`, `cluster`, and
`encryption_master_key_base64`; saving applies immediately with no
redeploy or file edits, and chat activates automatically after a
successful save/connection test. Security requirements:

- Owner-only editing, with re-confirmation/password check where the panel
  supports it; every save/change/test is audited in `admin_audit_logs`
  **without recording values**.
- Secrets are encrypted at rest (migration `0072`:
  `pusher_panel_settings` stores AES-GCM ciphertext + IV per key) using a
  single server-side deploy secret, `SETTINGS_ENCRYPTION_KEY` — the one
  documented deployment-time secret; daily operation needs no manual
  Cloudflare/Laravel secret handling. If Laravel needs the same values,
  it reads them through its own encrypted settings, never plaintext sync.
- Stored secrets are **never returned to the panel**: it shows only
  entered/not-entered state and a mask; leaving a field blank on edit
  keeps the current value.
- "Test connection" performs a real signed Pusher request and shows the
  result; missing or failing keys show a clear warning in the panel.
- Clients receive only public values (`key`, `cluster`) from the chat
  config API; `secret` and the encryption master key never leave the
  server.
- The panel documents, briefly: create a Pusher Channels app, enable
  client events, enable encrypted channels, generate the encryption
  master key, then paste the five values and test.

**Missing keys behaviour** — as in the original feature: chat endpoints
return `503 chat_needs_pusher` and the UI shows chat as unavailable,
without breaking the rest of the app. Because web chat currently works by
polling, keys must be configured before this deploys, or a documented
polling-degraded mode enabled; polling remains the reconnect catch-up
path regardless.

**Role split** — Pusher serves private chat (and groups later, same
pattern), matching mobile semantics. Durable Objects stay for ephemeral
room chat, seats, and games; moving rooms to Pusher gains nothing and
breaks their no-D1-storage model.

## Later rounds / decisions

Video/audio/file messages (MediaRecorder, storage decision: ImageKit
limits vs enabling R2), link preview (SSRF-hardening is harder in Workers
than Laravel; do not build a weakened version), cards, forwarding,
contact-admin identity + admin broadcast, last-seen privacy, Web Push,
general admin conversation browsing, importing the 128 package tests.
