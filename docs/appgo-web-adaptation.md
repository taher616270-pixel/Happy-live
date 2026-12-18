# App Go 1.1.8 base — web track adaptation

Scope: `frontend/` + `backend/worker/` only (mobile track untouched).

## App (Flutter web)
`frontend/lib/appgo/appgo_settings.dart` rebuilds the source base screens with
the same row order/icons, every control wired:
- Settings (`/settings_screen`): account settings, edit profile, notifications
  inbox (unread badge), blocked users, decoration (mall), support, feedback,
  clear cache (with size), about, privacy, terms, delete account, log out.
  Reached from the profile settings entry (`ProfileSettingsPage` delegates).
- Account settings (`/account_setting_screen`): identity from `/auth/me`
  (masked email), change password, preferences (appearance/language/
  notification settings) with current values.
- Appearance (`/appearance`): system/light/dark, persisted locally + synced
  to the account, applied immediately (`MaterialApp.themeMode` + light theme
  and light background; screens with fixed dark art keep their look).
- Language (`/language_screen`): panel-managed list from `/app/languages`
  (Arabic/English fallback), bottom save button, locale + direction applied,
  persisted + synced. Screen copy stays Arabic until translations are filled
  in the panel; keys are served from `/app/translations`.
- Notification settings (`/notification_settings`): messages/gifts/follows/
  system × App/Mail switches, persisted + synced.
- Notifications inbox (`/notification_screen`): broadcast/targeted notices,
  mark read / mark all read, empty + retry states.
- About (`/about_us_page`), privacy/terms (`/privacy_policy_screen`):
  panel-managed pages with built-in fallback text.
- Delete account (`/delete_account_screen`): warning, reason, acceptance,
  confirm → deletion request to the panel, then sign-out.
- Support/feedback tickets with previous tickets and admin replies.
- Banned notice screen (`/account_banned`) with support contact.
- Welcome-screen language/support icons now open the language screen and
  the about/support page instead of a "coming soon" toast.
- Named routes use the source `Routes` paths (see `AppGoRoutes`).

## Admin panel (AdminLTE layout)
`frontend/web/admin/appgo_admin.js` + layout additions in `index.html`:
sidebar section headers + user panel, sticky top bar with breadcrumb,
small-box stat cards, card/table sections. Existing sections (chat/Pusher,
levels, mall, admin accounts, gifts, games…) are untouched. New/working
sections: languages, translations, pages, roles & permissions, support
tickets, account-deletion requests, app settings, statistics, operation
log (audit), moderation/bans, notifications, and an App Go hub ("أخرى").

## Worker API + migration
`backend/worker/src/appgo_api.ts` (wired in `src/index.ts`) and migration
`0075_appgo_base.sql` (apply before deploy; public language/page/settings
reads fall back to defaults until then, other endpoints answer
`503 appgo_migration_pending`):
- Public: `GET /app/languages`, `/app/translations?lang=`, `/app/pages/:slug`,
  `/app/settings/public`.
- User: `GET|PUT /me/preferences`, `GET /me/notifications`,
  `POST /me/notifications/:id|all/read`, `GET|POST /me/support`,
  `POST /me/delete-account`, `POST /me/change-password`.
- Admin (`/admin/appgo/…`): stats, languages, translations, pages, settings,
  notifications, support, deletion-requests, bans, roles. Writes require
  owner/admin (roles: owner only); every write is audit-logged.
- Custom roles are a stored permissions catalog; panel sign-in enforcement
  still uses the built-in owner/admin/moderator roles.

## Remaining
- Panel sections that predate this work and still show the placeholder
  (regions, agencies, banners, VIP/CP, events, posts, emojis, room-bom,
  room-target, lucky-box, withdrawals, medals, invite-code, families,
  recharge, rewards) need their own feature APIs — not part of the App Go
  base. Agencies remain blocked on missing dependencies (see memory).
- Login by ID / Apple buttons still show "coming soon" (need auth backend).
- Push notifications (FCM) and email delivery are not wired; notification
  channel preferences are stored and the in-app inbox is live.
