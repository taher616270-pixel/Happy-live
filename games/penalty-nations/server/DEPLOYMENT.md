# Penalty Nations production server

This service is the authoritative game engine. Happy Live's D1 wallet remains the only wallet ledger; this service stores round state in PostgreSQL, uses Redis for per-player locks and short-lived sessions, and calls the Happy Live game API for every debit, payout, and refund.

## Required production values

Create an untracked `.env` from `.env.example`. Never commit it.

- `JWT_SECRET`: generate a unique 64+ character random secret (for example, `openssl rand -base64 48`).
- `HAPPY_LIVE_GAME_API=https://happy-live-api.taher616270.workers.dev/api/v1/game`
- `HAPPY_LIVE_GAME_ID=d29d70c8-5a8f-4e61-9a32-6c0b4f7d8e21`
- `HAPPY_LIVE_GAME_SERVER_KEY`: one-time key generated from the Happy Live admin game-server-key action. Keep it only in this server's secret environment.
- `GAME_ORIGIN=https://happy-live.pages.dev`
- `ALLOWED_APP_ORIGIN=https://happy-live.pages.dev`
- `DATABASE_URL` and `REDIS_URL`: use private service addresses; the supplied Compose file overrides these with the private Compose network.

Do not put the server key or JWT secret in Flutter, browser JavaScript, the game registry, or a committed file.

## Host prerequisites

Use a persistent Linux host or container platform that supports a continuously running Node.js process and persistent PostgreSQL/Redis volumes. The existing Dockerfile and Compose file are the supported deployment unit. Do not deploy this process as a short-lived serverless function: it runs round cleanup continuously and relies on Redis locks and PostgreSQL transactions.

1. Provision a host with Docker Engine and the Docker Compose plugin.
2. Configure HTTPS on a reverse proxy in front of port 8787. Do not expose PostgreSQL or Redis publicly.
3. Create the untracked `.env` and set the required values above, including strong PostgreSQL and Redis passwords.
4. Start only after secrets and the Happy Live server key are provisioned. Verify `GET /health` returns HTTP 200.
5. Configure the Happy Live Worker variable `PENALTY_NATIONS_API_ORIGIN` to the server's HTTPS origin only (scheme + hostname, no path). The Worker proxy exposes only the game's known API routes.
6. Confirm session exchange, wallet read, bet debit, settlement credit, and cancellation refund against a test account before enabling the game.

## Activation gate

The registry entry is intentionally left with `enabled=0` and lifecycle `development`. Keep it that way until all of the following are verified:

- the production host is reachable over HTTPS and `/health` returns 200;
- the Worker proxy is configured and passes a real session exchange;
- the server key is active and present only in the server's secret store;
- the game's config runs in `real` mode and refuses to boot without a valid session/JWT;
- an end-to-end debit, settlement, and refund test reconciles with Happy Live's canonical wallet ledger;
- the configured economy multiplier limit is at least 137,749,500,000 basis points (13,774,950x).

No application or server deployment is performed by this repository change.
