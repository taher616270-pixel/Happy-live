# TGParty D1 store implementation — phase 2

Committed implementation:
- `backend/worker/src/tgparty_store.ts`
- `Env.TGPARTY_DB` type declaration in `backend/worker/src/index.ts`

## Implemented primitives

- Create/read a TGParty identity link using the canonical Happy Live user ID as an opaque external key.
- Preserve suspended/deleted link states; an existing inactive link is not silently reactivated.
- Read typed feature settings from the isolated TGParty settings table.
- Treat a module as usable only when both `enabled = 1` and `rollout_state = 'ready'`.

## Important safety boundaries

- The `/api/v1/tgparty/bootstrap` route calls these primitives only after Happy Live's existing server-side session verifier succeeds. This is an identity-link bootstrap, not the complete signed service-to-service bridge.
- The identity helper is only safe to call after the existing Happy Live server-side session verifier or a future verified signed assertion has established the canonical user ID. Never call it with an ID supplied by a mobile/web client.
- `TGPARTY_DB` is an optional Worker binding type and is configured separately for production and preview in `wrangler.toml`. It never falls back to the current Happy Live `DB`.
- Dedicated production and preview TGParty D1 resources have been created. The foundation migration has been applied and schema-verified in both; no Happy Live D1 database was targeted.
- No login/session code, existing Happy Live migrations, or room UI was changed.

## Next implementation step

Build the server-to-server signed identity bridge. The Happy Live Worker must first validate the existing bearer session using its private `authenticatedUser` verifier, then call the TGParty service with a short-lived signed assertion. The TGParty side must validate signature, issuer, audience, expiry, and one-time/replay protection before calling `getOrCreateIdentityLink`. Never expose a reusable assertion to the mobile client and never forward the raw bearer token.

The dedicated TGParty D1 databases and Worker binding now exist. The remaining bridge work must still implement signed assertion issuance and verification with issuer, audience, expiry, and replay protection.
