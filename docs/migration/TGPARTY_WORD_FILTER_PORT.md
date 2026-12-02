# TGParty WordFilter port — implementation status

Status: partial port, deliberately disabled for end users.

## Source behavior audited

Source module: `assembled/server/Modules/WordFilter`.

- One word per row and language, unique case-insensitively within a language.
- Admin screen has language tabs, bulk add (one word per line), masked list display, search, show/edit/delete, replacement text and active switch.
- Public `GET api/bad-words` returns the unique active words across languages and supports ETag/304.
- The Laravel middleware rejects declared text fields before writes; matching uses NFKC normalization, removes Unicode format characters, Arabic tatweel and vowel marks, and whole-word boundaries for scripts with spaces. Han/Hiragana/Katakana words are matched without spaces.
- The legacy `severity` and `action` columns are not used by the source filter's actual rejection path; they remain configuration metadata.

## Target implementation added

- Isolated D1 migration: `backend/worker/tgparty-migrations/0003_word_filter.sql`.
- New table: `tgparty_sensitive_words`; unique (language, normalized term key); constrained language, word length, replacement, severity, action and active state; query indexes.
- Admin principal bridge: Happy Live's verified admin ID is mapped into `tgparty_admin_principals` only for TGParty audit attribution. No TGParty credentials, password hashes, roles, sessions or cookies are imported.
- Admin API: `GET/POST/PATCH/DELETE /api/v1/admin/tgparty/word-filter`, with server-side Happy Live admin session authentication and permission checks. List results mask the word; detail is returned only to authenticated administrators. Writes are audited in TGParty's own audit table.
- Public feed: `GET /api/v1/tgparty/bad-words`, active words only, unique list and ETag/304.
- Happy Live admin page: a new “فلتر الكلمات” area for language lists, bulk add, search, edit, activate/deactivate and delete. Existing login page and admin session logic are untouched.
- Contract tests added for the isolated schema, auth/permission order, module readiness gate, ETag, UI wiring and admin audit principal mapping.

## Not yet complete / do not enable

1. `0003_word_filter.sql` is committed but has not been applied to either remote TGParty D1 database. The current remote foundation remains the previously applied 0001/0002 baseline.
2. The module registry still has `WordFilter.enabled=0` and `rollout_state=not_started`. The public feed intentionally returns 404 until the module is explicitly marked ready.
3. The original PHP seed lists (15 languages) have not yet been parsed, reviewed and imported. No TGParty moderation words have been copied.
4. The original Laravel middleware's route/field registry has not yet been mapped to Happy Live chat, private messaging, profile, room metadata, comments and other text-write surfaces. Therefore the current port does not yet reject banned words on all app writes.
5. The mobile client has not yet been connected to the new public feed.
6. CI for the latest branch head has not been confirmed. The earlier CI run's single failure was a stale source assertion expecting the literal comment “Fail closed”; the implementation already rejected non-real/demo mode. The comment was restored, but a fresh CI result is still required.
7. No module rollout, Worker deployment or production D1 migration has been run.

## Activation criteria

Only set `WordFilter` to `enabled=1, rollout_state='ready'` after the remote migration is safely applied to the isolated TGParty D1 databases, source dictionaries are reviewed, the text-field map is implemented, mobile feed integration is complete, and tests cover every protected write path plus Unicode normalization, ETag invalidation, bulk deduplication, authorization and audit behavior.
