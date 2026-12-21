# Troubleshooting

Real symptoms, and the actual root cause behind each — not a generic
checklist. If your symptom isn't here, check `docker compose logs <service>`
first; most of what's below was diagnosed exactly that way.

## Everything returns nothing — connection refused, or an empty reply

**This happened during a real install of this exact stack**, and cost real
diagnostic time before the actual cause was found: every API endpoint
returned nothing at all, which looked exactly like the application had
crashed. The application had not crashed — `curl` straight to the app
container's internal port answered normally the whole time. **Caddy, the
reverse proxy in front of it, was stuck in a restart loop.**

**Root cause:** `APP_DOMAIN` (or `ACME_EMAIL`) was left at the placeholder
value from `.env.example`. Caddy was trying, over and over, to obtain a real
Let's Encrypt/ZeroSSL certificate for a domain it doesn't own, backing off
and retrying, never actually binding to serve traffic.

**Rule to internalize:** before debugging the application when nothing
answers, check the proxy:

```bash
docker compose logs caddy --tail=50
docker compose ps
```

**Fix:**

```bash
# in .env: set the real domain and a real email you control
docker compose up -d --force-recreate caddy
```

## HTTPS doesn't work when I hit the server's IP address directly

This is not fixable at the Caddy/config level — it's not possible at all.
Browsers (and `curl`, by default) do not send SNI (Server Name Indication —
the hostname) when connecting to a bare numeric IP address, so the proxy has
no way to know which site's certificate to present, and the TLS handshake
fails before any request is even routed. (`openssl s_client -servername <ip>`
appears to succeed against an IP — that's misleading: it succeeds *because*
you manually forced an SNI value the RFC doesn't actually permit for an IP
literal, which real browsers never do.)

**Fix:** point a real DNS `A` record at the server and use the domain, not
the IP, everywhere — in your browser, in the mobile app's build config, and
in `APP_DOMAIN`/`APP_URL`. There is no workaround that makes bare-IP HTTPS
work for real clients.

## I changed `.env` and nothing changed

`docker compose restart <service>` restarts the process **inside** the
existing container — it does not recreate the container, so it does not
re-read `env_file`. The old values are still what the container has.

**Fix:**

```bash
docker compose up -d --force-recreate <service>
```

## I set `APP_PANEL_LANG=ar`, recreated the container, but the panel is still English

Check the line ending on that line in `.env`. If it was saved with `CRLF`
(common with some Windows editors), the value Laravel actually reads is
`ar\r` — the trailing carriage-return character breaks the locale match
silently, with no error anywhere. Re-save `.env` with `LF` line endings and
recreate the container again.

## I changed a setting/secret and the app still behaves like the old value

Octane's workers stay alive across requests and cache application state in
memory from the moment they started — `cache:clear` clears the cache
*store*, not that in-process memory.

**Fix:**

```bash
docker compose exec appgo-app php artisan octane:reload
```

## Login says "username not found" with the right password

`admin_users.type` is not `'employee'`. Every login gate across the
panels (`/admin`, `/preview/admin`, and the portal of any feature that adds
one) checks this column before accepting a username/password match at
all — the message is deliberately generic (it doesn't distinguish "wrong
type" from "no such user"), so this is the most common cause of a login that
"should" work.

This normally can't happen through the panel's own account-creation screen
(it defaults new accounts to `employee`). It happens when an account is
created outside that path — a raw SQL insert, a restored dump that predates
the `type` column, a hand-rolled seeder.

**Fix:**

```sql
SELECT id, username, type FROM admin_users WHERE username = 'admin';
UPDATE admin_users SET type = 'employee' WHERE username = 'admin';
```

## The test suite can destroy your database

`php artisan test` runs several tests under `RefreshDatabase`, which is
`migrate:fresh` — it **drops every table** in whatever database
`APP_ENV=testing` resolves to. `.env.testing` is per-server and not shipped
with your copy of the repo (same as `.env`). Without it, Laravel falls back
to your regular `.env` — on any real install, that's your live database:
users and their data.

**If this already happened:** stop running tests immediately, and restore
from your most recent database backup. There is no in-place recovery from a
dropped schema.

**Going forward, before anyone on your team ever runs a test on a server
that also holds real data:**

```bash
cp .env.testing.example .env.testing
# edit .env.testing: DB_DATABASE must point at a database that exists ONLY for tests
```

This checkout also ships `tests/bootstrap.php`, which refuses to start the
suite at all if it can't prove the test database is different from the
application database — but confirm that file is actually present in the copy
of the repo you received, and don't rely on it as your only safeguard.
Creating a real `.env.testing` yourself is the fix that doesn't depend on any
code being present.

## The mobile app can't reach the backend / hangs on the splash screen

The `API_BASE_URL` baked into the APK at build time is wrong, unreachable, or
points at a domain that doesn't resolve — a placeholder, a typo, or a domain
whose DNS hasn't propagated yet. `tools/build-client-apk.sh` (see
`BRANDING.md`) refuses to build against a placeholder or non-resolving
domain specifically to prevent this, so if you hit it, either the app wasn't
built through that script, or DNS changed after the build.

**Check:**

```bash
curl -I https://yourdomain.com/api/health
```

A non-200/timeout answer here means the problem is server-side, not the app.

## The rebranded APK still shows the old/wrong logo

The brand asset wasn't saved as exactly `logo.png` or `icon.png` — see the
PNG-only requirement in `BRANDING.md`. The apply script checks for those
exact filenames and silently does nothing if they don't match; it does not
warn you and the build does not fail. Rename the file and rebuild.

## Queued jobs and scheduled tasks just don't happen — no error anywhere

The `appgo-jobs` container (queue workers + scheduler) isn't running, or
crashed. Jobs are queued successfully by the app — the queue itself has no
opinion on whether anything is consuming it — so nothing anywhere logs an
error; work simply piles up unprocessed.

**Check:**

```bash
docker compose ps
docker compose logs appgo-jobs --tail=100
docker compose up -d appgo-jobs
```
