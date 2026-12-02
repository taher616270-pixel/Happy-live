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

- These functions are not exposed through HTTP routes yet.
- The identity helper is only safe to call after the existing Happy Live server-side session verifier or a future verified signed assertion has established the canonical user ID. Never call it with an ID supplied by a mobile/web client.
- `TGPARTY_DB` is declared as an optional Worker binding type only. It is deliberately absent from `wrangler.toml`; therefore no request can accidentally write to the current Happy Live `DB` through this code.
- No D1 resource has been created and no migration has been applied remotely.
- No login/session code, existing Happy Live migrations, or room UI was changed.

## Next implementation step

Build the server-to-server signed identity bridge. The Happy Live Worker must first validate the existing bearer session using its private `authenticatedUser` verifier, then call the TGParty service with a short-lived signed assertion. The TGParty side must validate signature, issuer, audience, expiry, and one-time/replay protection before calling `getOrCreateIdentityLink`. Never expose a reusable assertion to the mobile client and never forward the raw bearer token.

Before that bridge can be end-to-end tested, the dedicated TGParty D1 database and Worker/service endpoint must be provisioned separately. This repository-only step does not create Cloudflare resources.
