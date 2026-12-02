# TGParty isolated D1 implementation — execution baseline

Target branch: `feat/tgparty-ui-adaptation`  
Source: `taher616270-pixel/TGParty` / `main` (read-only)

## Database boundary

The existing Happy Live D1 binding `DB` and its migrations are not modified by this phase. The TGParty database must be a separately provisioned D1 database and must be bound under a distinct Worker binding (planned name: `TGPARTY_DB`). No production database has been provisioned or migrated by this commit.

The initial isolated schema is in `backend/worker/tgparty-migrations/0001_tgparty_foundation.sql`. It creates only TGParty-owned integration foundations:
- External Happy Live identity links (stores canonical Happy Live IDs as opaque text; no credentials or bearer tokens).
- TGParty-owned feature settings.
- A separate admin principal / role / permission model.
- Admin audit records.
- Generic idempotency records for future state-changing operations.
- A module rollout registry.

## Security and compatibility rules

- Happy Live remains the only authority for end-user login and sessions.
- The future Worker bridge must call the existing Happy Live session verifier before it can derive a canonical user ID. A client-supplied user ID is never authentication.
- Do not forward or persist raw Happy Live bearer tokens in the TGParty service.
- Admin principals are not provisioned automatically. They must be mapped to a trusted existing admin identity after an explicit authorization design review.
- Never copy TGParty passwords, password hashes, Sanctum tokens, Laravel sessions, or admin credentials.
- No cross-database foreign keys are possible or assumed.
- Financial tables, balances, gifts, payment callbacks, withdrawals, chat history, and room data are intentionally absent from this foundation. Their source writers and invariants must be audited before their schemas are ported.
- The internal voice-room UI remains deferred.

## Migration application gate

Do not add this directory to the current Worker's active `migrations_dir` and do not run `wrangler d1 migrations apply` against the existing `DB` binding. Once the dedicated D1 database is provisioned, create a separate Wrangler config or dedicated Worker binding/configuration that targets only that new database, then apply this migration there and verify its tables.

## Completion status

This is the first code artifact for the isolated D1 path, not a completed TGParty port. The application API, bridge, feature modules, admin pages, and source-data migrations remain pending.
