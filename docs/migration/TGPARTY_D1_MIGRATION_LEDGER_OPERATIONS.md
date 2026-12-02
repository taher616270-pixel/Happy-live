# TGParty D1 migration ledger and operator safety

## Current observed state

The two isolated TGParty D1 databases were provisioned separately from Happy Live D1. The foundation SQL files currently in `backend/worker/tgparty-migrations/` were applied directly through the Cloudflare D1 API:

- `0001_tgparty_foundation.sql`
- `0002_tgparty_module_registry_seed.sql`

The direct D1 SQL API application does **not** prove that Wrangler's D1 migration ledger (the `d1_migrations` table) contains these migration names. Do not report the Wrangler ledger as reconciled unless it is inspected directly.

Both SQL files are intentionally idempotent: table/index creation uses `IF NOT EXISTS`, and module seeding uses `INSERT OR IGNORE`. This allows a later controlled Wrangler reconciliation to execute the files again without replacing the isolated foundation data. Idempotence is a safety property, not a substitute for checking the target database ID.

## Database identity guardrails

| Purpose | Database | ID | Config |
|---|---|---|---|
| TGParty production | `tgparty-db` | `4580284c-0fba-48a4-945f-8e6996102825` | `backend/worker/wrangler.toml` |
| TGParty preview | `tgparty-db-pnc-preview` | `492e356d-f5c5-4380-8da5-b146ae442481` | `backend/worker/wrangler.toml` preview binding and `wrangler.tgparty-preview-migrations.toml` |
| Happy Live production | `happy-live-db` | `ae09430d-71e9-420b-8362-a8e2bb947dff` | `backend/worker/wrangler.toml` |

Never run TGParty SQL using the binding `DB`, the database name `happy-live-db`, or the main Happy Live `migrations/` directory. Never use the TGParty migrations config to deploy a Worker; it is a D1 migration-only config with no Worker entrypoint.

## Controlled Wrangler ledger reconciliation

Before any future Wrangler migration command:

1. Confirm the Cloudflare account and exact D1 database ID in the command output.
2. Inspect the target's `d1_migrations` table and current `tgparty_*` tables.
3. Confirm `0001` and `0002` are the only TGParty migrations previously applied by the direct API.
4. Take and verify a recoverable backup/export of that exact isolated database.
5. For Preview, use only `wrangler.tgparty-preview-migrations.toml` and the `tgparty-db-pnc-preview` ID.
6. For production, stop for explicit user approval and backup verification; do not infer authorization from a previous request to create the database.
7. Apply the two idempotent migrations through Wrangler so its ledger can record them, then verify the ledger rows, table counts, module seed counts and `PRAGMA foreign_key_check`.
8. Do not proceed to feature migrations in the same operation.

Example Preview-only reconciliation command (operator-run after steps 1–4):

```sh
cd backend/worker
npx wrangler d1 migrations apply tgparty-db-pnc-preview --remote --config wrangler.tgparty-preview-migrations.toml
```

Do not copy this command and substitute the production database casually. Production requires its own backup, exact-ID confirmation, and explicit approval.

## CI compatibility

The Worker checks workflow uses Node.js 24, which supports the built-in `node:sqlite` module used by `tests/tgparty-foundation-contract.test.mjs`. The test suite includes SQL idempotence checks in an in-memory SQLite database; this does not verify the remote Cloudflare D1 migration ledger or remote database state.

## Verification truth table

| Check | Current evidence |
|---|---|
| Isolated production and preview IDs are distinct | Confirmed in Wrangler config and foundation contract test source |
| TGParty schema SQL applied to both isolated databases | Previously verified through Cloudflare D1 |
| Wrangler ledger records both migration names | Not yet verified |
| Test source exists | Confirmed |
| Node tests executed on current branch head | Not yet verified |
| TypeScript typecheck on current branch head | Not yet verified |
| Worker preview deployed | Not done |
| Production Worker deployed for this port | Not done |
| Happy Live D1 modified by TGParty migrations | No; prohibited and not performed |

A green local SQLite contract test cannot be described as a successful remote D1 migration test. A successful dry-run cannot be described as a deployment. Keep these states separate in status reports.
