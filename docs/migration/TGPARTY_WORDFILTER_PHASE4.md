# TGParty WordFilter port — Phase 1

## Scope copied from source

Source module: `assembled/server/Modules/WordFilter`.

The source module provides language-specific sensitive-word management, admin CRUD/bulk import, a public bad-word list, and request middleware that rejects messages containing configured terms. Its legacy persistence is MySQL and its administration is Laravel-admin authenticated.

## Happy Live adaptation

This port deliberately does not execute Laravel, use the TGParty MySQL schema, or import legacy user/admin identities.

- Storage: isolated `TGPARTY_DB`, table `tgparty_sensitive_words`.
- Migration: `0003_word_filter.sql`.
- Admin UI: `frontend/web/admin/index.html`, section `فلتر الكلمات`.
- Admin API: `/api/v1/admin/tgparty/word-filter`.
- Public feed: `GET /api/v1/tgparty/bad-words`.
- Authorization: existing authenticated Happy Live admin session plus server-side `word_filter.read` / `word_filter.manage` permission checks.
- Audit: changes are written to `tgparty_admin_audit_log` through an external-admin-to-TGParty-principal mapping.
- Privacy: list results return a partially masked term; the full term is returned only for a single-record read to an authorized admin.
- Rollout: public feed returns not-ready until the `WordFilter` module registry row is explicitly enabled with `rollout_state='ready'`.

## Differences and remaining work

This is a first functional admin/storage/API port, not yet feature parity with the Laravel middleware:

1. A server-side request gate is now wired before Worker route dispatch for the matching Happy Live profile update, registration, and room-creation fields. It also carries the source module's Live/Moment/private-room-comment route declarations for when those APIs are ported; those paths are not yet implemented in the current Worker. The source deliberately does not filter room chat.
2. Source locale seed files and legacy MySQL rows have not been imported. Do not bulk-copy source terms without reviewing licensing, language normalization, and moderation policy.
3. The current UI exposes a curated language list; server-side storage accepts validated BCP-47-like language tags.
4. No module is enabled and no message is blocked by this feature in production. The Worker gate returns immediately while the registry is disabled or not ready.

Before enabling: verify every route-to-field mapping against the final Happy Live API contract, port the remaining source Live/Moment/private-comment APIs if they are in scope, add adversarial Unicode/confusable tests and localized error responses, and verify moderation behavior across each supported text surface. Do not add room chat filtering unless the product owner explicitly changes the source behavior. The feature must remain disabled until those tasks and CI pass.

## Preview database state

The additive schema `0003_word_filter.sql` was applied directly to the isolated Preview D1 database `tgparty-db-pnc-preview` (ID `492e356d-f5c5-4380-8da5-b146ae442481`). Verification confirmed the new table and two indexes, zero seeded terms, no foreign-key violations, and the WordFilter registry row remains disabled/not-started. A temporary contract row was inserted and removed; a duplicate normalized (language, term_key) insert was rejected by the unique constraint, and the table returned to zero rows.

The Wrangler migration ledger has not yet been reconciled. The direct D1 API operation does not create a Wrangler `d1_migrations` ledger row. Production TGParty D1 has not received this feature migration.
