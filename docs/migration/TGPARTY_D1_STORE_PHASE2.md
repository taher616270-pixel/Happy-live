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

- The `/api/v1/tgparty/bootstrap` route calls these primitives only after Happy Live's existing server-side session verifier succeeds. Because the feature database is bound directly to the same Worker, this trusted in-process adapter does not need a separate service-to-service assertion. If TGParty is later split into another service, add a signed short-lived assertion before that boundary.
- The identity helper is only safe to call after the existing Happy Live server-side session verifier or a future verified signed assertion has established the canonical user ID. Never call it with an ID supplied by a mobile/web client.
- `TGPARTY_DB` is an optional Worker binding type and is configured separately for production and preview in `wrangler.toml`. It never falls back to the current Happy Live `DB`.
- Dedicated production and preview TGParty D1 resources have been created. Foundation and module-registry seed migrations have been applied and schema-verified in both; all 22 modules are disabled and `not_started`. No Happy Live D1 database was targeted.
- No login/session code, existing Happy Live migrations, or room UI was changed.

## Next implementation step

The direct Worker-to-D1 identity adapter is implemented. The next gate is automated tests and controlled Preview validation. If the TGParty feature API is later moved to a separate Worker/service, introduce a signed short-lived assertion with issuer, audience, expiry, nonce, and replay protection at that boundary. Never forward the raw bearer token.
