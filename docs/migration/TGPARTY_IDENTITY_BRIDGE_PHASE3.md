# TGParty identity bridge — phase 3

## Implemented

A protected route is now present in `backend/worker/src/index.ts`:

`POST /api/v1/tgparty/bootstrap`

Request flow:
1. The route requires the existing Happy Live Bearer session.
2. It calls the existing private `authenticatedUser(request, env.DB)` verifier. That verifier hashes the bearer token and checks the current Happy Live session, revocation, expiry, and active account state.
3. It takes the canonical user ID and Happy ID only from that verified result. No user ID from the request body, query string, or headers is accepted.
4. It uses the optional `env.TGPARTY_DB` binding to create or read the TGParty identity link.
5. It returns the TGParty link identifier and whether the Wallet module has been marked enabled and ready.

## Security properties

- The raw bearer token is not forwarded to another service or stored in TGParty D1.
- The TGParty identity is keyed by Happy Live's canonical internal user ID, not by a mutable public ID.
- Existing suspended/deleted identity links are rejected; they are not silently reactivated.
- The route is POST-only and returns no-store JSON through the existing response helper.
- No changes were made to login, session issuance, the existing Happy Live D1 schema, or the room UI.

## Runtime gate

The route deliberately returns `503 tgparty_database_not_configured` until `TGPARTY_DB` is bound. It does not fall back to `DB`. The Wrangler config was not changed and no D1 database was created or migrated.

## Required verification before client integration

- Provision a dedicated TGParty D1 database and bind it as `TGPARTY_DB` in a separate, reviewed Wrangler configuration.
- Apply only `tgparty-migrations/0001_tgparty_foundation.sql` to that new database.
- Run Worker typecheck and the existing test suite.
- Exercise: no bearer (401), expired/revoked/inactive Happy Live session (401), no TGParty binding (503), first bootstrap (one link), repeated bootstrap (same link), suspended link (500 currently; improve to explicit 403 before production), and arbitrary client-supplied user ID ignored.
- Confirm with D1 queries that no rows or schema changes occurred in the existing Happy Live database.

## Known follow-up

The identity helper currently raises a generic error for a non-active link, so the route reports a generic 500. Before production, map this domain error to a 403 response and add integration tests. The route must remain unavailable to normal app UI until the dedicated database is provisioned and reviewed.
