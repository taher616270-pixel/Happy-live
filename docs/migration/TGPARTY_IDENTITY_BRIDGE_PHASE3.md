# TGParty identity bridge — phase 3

## Implemented

A protected route is now present in `backend/worker/src/index.ts`:

`POST /api/v1/tgparty/bootstrap`

Request flow:
1. The route requires the existing Happy Live Bearer session.
2. It calls the existing private `authenticatedUser(request, env.DB)` verifier. That verifier hashes the bearer token and checks the current Happy Live session, revocation, expiry, and active account state.
3. It takes the canonical user ID and Happy ID only from that verified result. No user ID from the request body, query string, or headers is accepted.
4. It uses the dedicated `env.TGPARTY_DB` binding to create or read the TGParty identity link.
5. It returns the TGParty link identifier and whether the Wallet module has been marked enabled and ready.

## Security properties

- The raw bearer token is not forwarded to another service or stored in TGParty D1.
- The TGParty identity is keyed by Happy Live's canonical internal user ID, not by a mutable public ID.
- Existing suspended/deleted identity links are rejected; they are not silently reactivated.
- The route is POST-only and returns no-store JSON through the existing response helper.
- No changes were made to login, session issuance, the existing Happy Live D1 schema, or the room UI.

## Runtime gate

The route returns `503 tgparty_database_not_configured` if `TGPARTY_DB` is missing. It never falls back to `DB`. Production and preview use separate TGParty D1 databases; the foundation migration was applied to those two databases only. The existing Happy Live D1 databases were not targeted.

## Required verification before client integration

- Production and preview TGParty D1 databases are provisioned and separately bound as `TGPARTY_DB`.
- `0001_tgparty_foundation.sql` and `0002_tgparty_module_registry_seed.sql` have been applied to both isolated TGParty databases only. Each database verifies 10 foundation tables, 22 module registry entries, zero enabled modules, and no foreign-key violations.
- A Node contract test was added at `backend/worker/tests/tgparty-foundation-contract.test.mjs`; run Worker typecheck and the complete existing test suite. Test execution has not yet been confirmed.
- Exercise: no bearer (401), expired/revoked/inactive Happy Live session (401), no TGParty binding (503), first bootstrap (one link), repeated bootstrap (same link), suspended link (403), and arbitrary client-supplied user ID ignored.
- Confirm with D1 queries that no rows or schema changes occurred in the existing Happy Live database.
- The current identity adapter is in-process inside the authenticated Happy Live Worker. A separate signed assertion is only required if this trust boundary moves to another service.

## Known follow-up

The route maps inactive identity links to HTTP 403. Automated tests and Preview runtime verification remain outstanding. The route is not yet integrated into the mobile UI or feature modules.
