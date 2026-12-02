# TGParty isolated D1 implementation — execution baseline

Target branch: `feat/tgparty-ui-adaptation`  
Source: `taher616270-pixel/TGParty` / `main` (read-only)

## Database boundary

The existing Happy Live D1 binding `DB` and its migrations are not modified. Two dedicated TGParty D1 databases now exist: production `tgparty-db` (`4580284c-0fba-48a4-945f-8e6996102825`) and preview `tgparty-db-pnc-preview` (`492e356d-f5c5-4380-8da5-b146ae442481`). They are bound separately as `TGPARTY_DB` in the corresponding Wrangler environments.

The initial isolated schema is in `backend/worker/tgparty-migrations/0001_tgparty_foundation.sql`. It creates only TGParty-owned integration foundations:
- External Happy Live identity links (stores canonical Happy Live IDs as opaque text; no credentials or bearer tokens).
- TGParty-owned feature settings.
- A separate admin principal / role / permission model.
- Admin audit records.
- Generic idempotency records for future state-changing operations.
- A module rollout registry seeded with all 22 source modules disabled and marked `not_started`.

## Security and compatibility rules

- Happy Live remains the only authority for end-user login and sessions.
- The existing `/api/v1/tgparty/bootstrap` Worker route calls the Happy Live session verifier before it can derive a canonical user ID. A client-supplied user ID is never authentication. A client-supplied user ID is never authentication.
- Do not forward or persist raw Happy Live bearer tokens in the TGParty service.
- Admin principals are not provisioned automatically. They must be mapped to a trusted existing admin identity after an explicit authorization design review.
- Never copy TGParty passwords, password hashes, Sanctum tokens, Laravel sessions, or admin credentials.
- No cross-database foreign keys are possible or assumed.
- Financial tables, balances, gifts, payment callbacks, withdrawals, chat history, and room data are intentionally absent from this foundation. Their source writers and invariants must be audited before their schemas are ported.
- The internal voice-room UI remains deferred.

## Migration application gate

Do not point this directory at the existing Happy Live `DB` binding. Foundation and module-seed SQL were applied directly through Cloudflare's D1 query API to the two dedicated TGParty databases only. Both were verified to contain 10 foundation tables, 4 indexes, and 22 disabled module registry entries; foreign-key checks returned no violations. The API application did not create Wrangler's migration-history entries; when Wrangler migrations are next used, reconcile the migration ledger carefully before applying, noting both SQL files are idempotent (`IF NOT EXISTS` / `INSERT OR IGNORE`). The existing Happy Live databases were not targeted.

## Completion status

This is still only the foundation of the isolated D1 path, not a completed TGParty port. The current Happy Live bootstrap route creates an identity link in TGParty D1 inside the same trusted Worker. Automated test execution, full application API, feature modules, admin pages, and feature-data migrations remain pending. A signed assertion is only needed if this boundary moves to another service.
