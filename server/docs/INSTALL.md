# Production install (Docker Compose)

This is the path from a fresh server to a live, HTTPS platform. It follows the
stack this repository actually ships: Caddy (TLS + routing), the app on
Octane, a jobs container, MySQL, and Redis.

For reading/changing code on your own machine without Docker, use
[`../INSTALL.md`](../INSTALL.md) instead.

## Before you start

- A server reachable on the internet, with **ports 80 and 443 open**. Fresh
  cloud VMs often ship with these closed by default — check your provider's
  firewall/security-group settings, not just the OS firewall.
- Docker and Docker Compose installed on that server.
- **A domain name, with its DNS `A` record already pointed at the server's
  IP.** This is not optional and not something you can defer: HTTPS on a bare
  IP address is impossible — browsers do not send SNI (the hostname) when
  connecting to a numeric address, so the proxy has nothing to route the
  connection to and the TLS handshake fails outright. Buy and point the
  domain before you bring the stack up, not after.

## 1. Get the code and the per-server files

Copy the source archive you downloaded to the server and unpack it into `appgo/`; nothing below needs git:

```bash
mkdir appgo && unzip appgo-server-<release>.zip -d appgo      # or: tar -xzf <the archive> -C appgo
cd appgo
```

`VERSION` holds the release number and `BUILD_SHA` the commit the archive was cut from; keep the archive until the next update.

Three files are per-server and therefore **not tracked in git** — every
install starts by creating its own copy of each from the example checked in:

```bash
cp .env.example .env
cp docker-compose.example.yml docker-compose.yml
cp docker/Caddyfile.app.example Caddyfile
```

Service names inside these files are not arbitrary — `.env`,
`docker-compose.yml` address each
other by the exact names `mysql`, `redis`, `appgo-app`. Don't
rename a service without updating every file that references it (the comment
block at the top of `docker-compose.example.yml` lists every place).

## 2. Fill in `.env`

Open `.env` and set at minimum:

| Key | Set to | Why |
|---|---|---|
| `APP_KEY` | output of `php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"` (`php artisan key:generate` also works once PHP and a reachable Redis or `CACHE_DRIVER=file` are set up locally; with the shipped `REDIS_CLIENT=phpredis` it fails on a machine without the Redis extension) | **Empty means every request 500s.** There is no fallback. |
| `APP_URL` | `https://yourdomain.com` | Same host as `APP_DOMAIN` below |
| `APP_DOMAIN` | `yourdomain.com` — **your real domain, not the placeholder** | See the trap immediately below |
| `ACME_EMAIL` | a real email you control | See the trap immediately below |
| `DB_DATABASE`, `DB_PASSWORD` | your own values | The MySQL image refuses to initialise with an empty root password |
| `APP_PANEL_LANG` | `en`, `ar`, or whichever language the panel should start in | Ships as `ar`; each person can switch from the panel afterwards |
| `ADMIN_EMAIL` | the e-mail the first panel account signs in with, **before step 5** | Required: `db:seed` refuses to create the platform admin without it. There is no default e-mail |
| `ADMIN_INITIAL_PASSWORD` | a password of 12+ characters, **before step 5** | `db:seed` creates the first account (signing in with `ADMIN_EMAIL`) with it. Left empty, a random one is printed once in the seed output, and a `| tail` on that command loses it |

Leave `REDIS_HOST=127.0.0.1` as the example ships it: `docker-compose.yml` sets `REDIS_HOST: redis` and `DB_HOST: mysql` for the
containers by itself, and the value in `.env` only matters outside Docker.

### Trap: leaving `APP_DOMAIN`/`ACME_EMAIL` at their placeholder values

`.env.example` ships `APP_DOMAIN=your-domain.com` and
`ACME_EMAIL=admin@your-domain.com`. If you bring the stack up without
changing them, Caddy does not fail loudly — it does something worse: it
**tries to obtain a real TLS certificate for `your-domain.com`** from Let's
Encrypt and ZeroSSL, fails (you don't own that domain), retries with
exponential backoff, and registers ACME accounts under
`admin@your-domain.com` along the way. None of this shows up as an error in
`docker compose ps`; the container looks "up." The visible symptom is that
**every request to your server times out or is refused** — this looks
exactly like the application is down, but the application never even started
receiving traffic. If you hit this, see
[`TROUBLESHOOTING.md`](TROUBLESHOOTING.md#everything-returns-nothing--connection-refused-or-an-empty-reply).

### Trap: an empty `ACME_EMAIL`

Don't "fix" the above by blanking `ACME_EMAIL` instead of setting a real one.
Caddy's config expects a value there; an empty `email` directive is a parse
error and **Caddy refuses to start at all** — again with no message that
points at the cause. Set it to any real email address you can receive mail
at.

### `APP_PANEL_LANG` sets the panel's starting language

`.env.example` ships `APP_PANEL_LANG=ar`. This is the language a brand-new visitor sees
before anyone has chosen one; each person can switch from the button in the
panel's navbar afterwards, which takes effect immediately with no `.env` edit.

Set it now if your team starts in another language — changing it later needs a
`docker compose up -d --force-recreate`, because `restart` does not re-read
`.env`. And keep the line ending as `LF`: saved as `CRLF` the value picks up a
trailing carriage return, which fails the language match **silently** and leaves the panel on
the fallback. See [`CONFIGURATION.md`](CONFIGURATION.md#app_panel_lang).

`.env` must exist **before** `docker compose up` in step 4. It is not copied into the images (`.dockerignore` excludes it, so no secret
lands in an image layer); the compose file hands it to the containers with `env_file: .env`. Without the file compose stops with
`env file ... .env not found`.

## 3. Realtime (Pusher)

Realtime is the hosted Pusher Channels service, so there is nothing to run. Create a Pusher Channels app and enter its App ID, Key,
Secret and Cluster in the panel once the stack is up (Settings → General Settings → Realtime tab), or as `PUSHER_APP_*` in `.env` (used while those rows
are blank).

## 4. Build and start

```bash
docker compose up -d --build
docker compose ps
```

The first build takes about 5 minutes (it compiles the Swoole and Redis PHP extensions); later builds reuse the cache.

You should see five services: `caddy`, `appgo-app`, `appgo-jobs`, `mysql`,
`redis` — all `Up` (mysql/redis show
`(healthy)` once their healthchecks pass, which can take up to a minute on
first boot).

**If any container is stuck restarting, do not start debugging the
application.** Check the proxy first:

```bash
docker compose logs caddy --tail=50
```

Certificate-retry noise here almost always means step 2's `APP_DOMAIN`/
`ACME_EMAIL` trap. This exact failure mode — every endpoint answering nothing
while the app itself is healthy — is a real, measured incident; see
[`TROUBLESHOOTING.md`](TROUBLESHOOTING.md#everything-returns-nothing--connection-refused-or-an-empty-reply)
for the full shape of it.

## Server with its own nginx, or a second install (no Caddy)

When the host already runs nginx (or another install holds ports 80/443), skip Caddy and let the host's nginx be the gateway.
Between step 1 and step 4 change the compose copy and the vhost:

1. In `docker-compose.yml` delete the `caddy` service and the `caddy-data` / `caddy-config` volumes, change `name: appgo` to a name no
   other install on the host uses (`name: appgo2`; it prefixes the containers and volumes), and publish the app on loopback only,
   with a free port per install:

   ```yaml
   appgo-app:
     ports:
       - "127.0.0.1:8202:8000"
   ```

   Never publish it on `0.0.0.0`: a request that skips nginx skips the `X-Forwarded-*` headers the app trusts.
2. In `.env` set `APP_URL=https://yourdomain.com`. `APP_DOMAIN` and `ACME_EMAIL` are only read by Caddy and can stay as they are.
   `TRUSTED_PROXIES` can stay empty: nginx reaches the container from a private address, which is trusted by default.
3. The nginx vhost (TLS as you already do it) proxies everything to that port, passes the scheme (the session cookie is `secure`; without
   `X-Forwarded-Proto` the panel login answers 419), compresses text, and caches the content-hashed panel bundle (Octane sends no
   `Cache-Control` of its own, so without the second `location` every admin page re-downloads all of it):

   ```nginx
   gzip on;
   gzip_types text/css application/javascript application/json image/svg+xml;

   server {
       server_name yourdomain.com;
       client_max_body_size 64m;

       location /build/panel/ {
           proxy_pass http://127.0.0.1:8202;
           proxy_set_header Host $host;
           proxy_set_header X-Forwarded-Proto $scheme;
           add_header Cache-Control "public, max-age=31536000, immutable";
       }

       location / {
           proxy_pass http://127.0.0.1:8202;
           proxy_set_header Host $host;
           proxy_set_header X-Real-IP $remote_addr;
           proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
           proxy_set_header X-Forwarded-Proto $scheme;
       }
   }
   ```

   Then `nginx -t && systemctl reload nginx`. Steps 4 to 6 are unchanged; `docker compose ps` shows four services instead of five.

## 5. Schema, admin panel, and seed data

```bash
docker compose exec appgo-app php artisan migrate --force
docker compose exec appgo-app php artisan db:seed --force
```

`--force` is required because `APP_ENV=production` — Laravel otherwise
refuses destructive commands non-interactively. `db:seed` is required: it creates
the first panel account (e-mail from `ADMIN_EMAIL`, password from `ADMIN_INITIAL_PASSWORD`, or generated and
printed once) and populates languages, notification templates, brand defaults,
legal documents, and the RBAC permission tree.

A successful seed ends with the portal-role integrity check passing. If it
throws instead, stop — that exception means a role or menu row the panel
depends on is missing, and continuing leaves you with an admin panel whose
sidebar or permissions are silently incomplete.

## 6. Log in and change the password immediately

Open `https://yourdomain.com/admin` and sign in with the credentials your
install created. Change the password now, from Users & Permissions → Admin Users,
before doing anything else.

**If the login page just reloads with no visible error**, this is a
plain-HTTP install without a certificate yet (see the domain/DNS requirement
at the top of this document) — the session cookie is marked `secure` and the
browser silently drops it over HTTP. Fix the underlying TLS problem rather
than disabling the cookie's `secure` flag.

### Note on the `type` column, for later

The account created above has `admin_users.type = 'employee'`. Every login
gate across the panels (`/admin`, `/preview/admin`, and the portal of any
feature that adds one) checks this column, not just the
username/password — an account with any other `type` value (or none) is
rejected with a generic "username not found," even with the right password.
This matters if you ever create an admin account by hand (a raw SQL insert,
restoring a partial dump) instead of through the panel's own user screen —
see
[`TROUBLESHOOTING.md`](TROUBLESHOOTING.md#login-says-username-not-found-with-the-right-password)
if you hit it.

## 7. Realtime

The API and admin panel work without the Pusher keys; the realtime events (account events, the public ticker) do not arrive.
Enter the keys under Settings → General Settings → Realtime tab; `/api/config/settings` then returns `realtime_enabled: true` with the key and cluster.

Push notifications are the same: until the Firebase service-account JSON is uploaded in the panel (Settings → Third Party Settings → the Notification Settings tab), the
server sends none. The client-side Firebase keys are on another tab of the same page.

## After the platform is live

1. **Change the admin password** if you haven't already (step 6).
2. **Rebrand the panel and the app** — name, logo, colors, and (separately)
   the mobile app's package identity and launcher icon. See
   [`BRANDING.md`](BRANDING.md).
3. **Set the app's Firebase configuration** in the panel (Settings → Third
   Party Settings for the client-side keys; the Notification Settings tab of the same page
   for the server-side service-account JSON) before you build the
   mobile app against this backend. See
   [`CONFIGURATION.md`](CONFIGURATION.md#firebase).
4. **Set the credentials of every feature you install** (an API key, a
   streaming service) in Third Party Settings; the feature's `FEATURE.md` names the tab.
5. **Set up email.** `.env.example` ships `MAIL_MAILER=log`, which writes every mail (sign-up codes, password resets) to the log
   and sends nothing. Enter your SMTP server under Settings → Third Party Settings → Email Settings (or `MAIL_*` in `.env`) and send a test
   mail before you open registration by email.
6. **Confirm `appgo-jobs` is actually running and staying up**
   (`docker compose ps`). Without it, queued jobs and every scheduled
   task silently stop happening — nothing anywhere
   reports an error, because the jobs are queued successfully and simply
   never picked up.

   The container gathers the supervisor programs of the features that are on (`Modules/<Module>/deploy/supervisor/jobs/*.conf`,
   read against `/app/storage/app/modules_statuses.json` on the storage volume) **every time it starts**, not when the image is built.
   After `feature:install`, `feature:upgrade`, `feature:remove`, `feature:open` or `feature:close`, run
   `docker compose restart appgo-jobs` so the workers of that feature start (or stop). `docker compose exec appgo-jobs supervisorctl status`
   lists what runs. Keep `QUEUE_CONNECTION=redis` on a live server: under `sync` the work runs inside the request (the panel
   password-reset mail then takes as long as the mail server does, and that time reaches the caller).
7. **After any change to `.env` from here on, remember:**
   `docker compose restart <service>` does **not** re-read `.env` — the
   values were already baked into the container's environment when it was
   created. You need `docker compose up -d --force-recreate <service>`. And
   after any change to a setting the app reads at boot, run
   `docker compose exec appgo-app php artisan octane:reload` — Octane's
   workers stay alive across requests and hold old state in memory until
   told to reload; `cache:clear` alone does not touch that in-memory state.
8. **Code lives in the container, not the image — so any `up -d` of a code
   container (`appgo-app` or `appgo-jobs`) must be followed by a full deploy.**
   Deploys inject the code into the running containers with `docker cp`. If
   `docker compose up -d` recreates one of them (a `--no-deps appgo-jobs`, a
   changed `.env`, a pulled image), that container comes back with the code
   baked into the image, which may be weeks old, while the other one keeps the
   current code. Nothing errors: the queue just runs older code than the app
   serves (seen once: `appgo-jobs` lost
   `FcmResponseLog.php`). So after any `up -d` of a code container, rebuild both
   code containers from the same source, then compare `VERSION`, `BUILD_SHA` and a file
   fingerprint between `appgo-app` and `appgo-jobs`: any difference names the
   container that is behind.

## Before you run anything else: the test suite

This repository ships tests. Several of them use Laravel's `RefreshDatabase`,
which runs `migrate:fresh` — **it drops every table in whatever database
`APP_ENV=testing` resolves to.** On a fresh clone, no `.env.testing` file
exists yet (it's per-server and not tracked in git, same as `.env`). If you
or anyone on your team ever runs `php artisan test` in this directory without
first creating a safe `.env.testing`, and Laravel falls back to your real
`.env`, **that command deletes your live platform's data — with no prompt.**

`.env.testing.example` is checked into this repo for exactly this reason.
Before anyone runs a test, on any server that also holds real data:

```bash
cp .env.testing.example .env.testing
# edit .env.testing: set DB_DATABASE to a database that exists only for tests
```

`tests/bootstrap.php` refuses to start the suite if it can't confirm the test
database is different from the application database — but treat that as a
second line of defense, not a reason to skip creating `.env.testing`
properly. Full explanation and recovery steps if this has already happened:
[`TROUBLESHOOTING.md`](TROUBLESHOOTING.md#the-test-suite-can-destroy-your-database).

## Verifying the install

```bash
docker compose exec appgo-app php artisan migrate:status | tail -5   # base alone: "No migrations found"; every installed feature migration: Ran
curl -i https://yourdomain.com/admin/login                           # 200, the login page
curl -i https://yourdomain.com/api/my-data                           # 401 without a token
```

A `401` on the last command is the expected, correct result without an auth
token — it means the request reached the app and was rejected by
authentication, not that anything is broken.

## Updating an installed server

An update is new code plus a `migrate`. The rows and texts that live in code (the sidebar, the permission tree, the app switches, the
settings defaults, the installed features' panel rows, the translation keys) are brought up to date **by the migrate itself**: on a
database that already ran migrations, `php artisan migrate` ends with `appgo:sync`. `db:seed` is for the first install only; do not
use it to update. The sync is idempotent and keeps what an admin changed (the sidebar order, edited translations, closed app switches).

1. **Back up the database first, and keep the previous code reachable.** Note the release you are on (`cat VERSION BUILD_SHA`) and keep the
   old archive so you can go back.

   ```bash
   docker compose exec -T mysql sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines "$MYSQL_DATABASE"' \
     | gzip > "backup-$(date +%F-%H%M).sql.gz"
   ls -l backup-*.sql.gz        # not empty: open it, or restore it somewhere, before you rely on it
   ```

2. **Put the new code in place.** Unpack the new source archive into a fresh directory next to the old one and sync it over, so a file the
   release deleted is deleted on the server too (unpacking on top of the old tree leaves the removed files behind, and a leftover
   class can still be autoloaded). Keep `.env`, `docker-compose.yml` and `Caddyfile`: they are per-server and are not in the archive.

   ```bash
   unzip appgo-server-<new release>.zip -d appgo-new
   rsync -a --delete --exclude=.env --exclude=docker-compose.yml --exclude=Caddyfile --exclude=storage/ appgo-new/ appgo/
   cat appgo/VERSION appgo/BUILD_SHA      # the release and the commit you meant
   ```

   If the release changed `.env.example` or `docker-compose.example.yml`, diff them against your own copies and carry the new lines over.

3. **Stop the app, build the new image, migrate from it, then start it.** The new code must not answer a request before the migrate has
   changed the tables it reads and writes. Do not rely on `php artisan down` for this: it writes `storage/framework/down`, which is inside the
   container and not on a volume, so the rebuild and `up -d` that follow delete it. Order the steps instead. The code is inside the image, so
   `appgo-app` and `appgo-jobs` are rebuilt together, from the same source, and the migrate runs in a one-off container of the NEW image
   while the two services are stopped (requests get a 502 from the proxy for that minute):

   ```bash
   docker compose stop appgo-app appgo-jobs
   docker compose build appgo-app appgo-jobs
   ```

4. **Migrate.** The sync comes with it, by itself. `run` makes sure mysql and redis are up, and removes its container after:

   ```bash
   docker compose run --rm appgo-app php artisan migrate --force
   ```

   Only when it finished without an error, start the new code:

   ```bash
   docker compose up -d --no-deps appgo-app appgo-jobs
   docker compose ps          # both Up
   ```

   If the migrate fails, the services stay stopped: read the error, fix the cause (or restore the backup of step 1 and the old code) before `up -d`.

   The output ends with `sync: ...` lines, one per step (seeders, panel rows of the installed features, translation keys,
   feature registry). A `sync: FAILED ...` line, or a `refused to retire` warning (the translations kept a key the new release no longer ships because an admin edited it), is not hidden: read it, fix the
   cause and run `docker compose exec appgo-app php artisan appgo:sync` again (safe to repeat). To skip the automatic sync on one
   server, set `APPGO_SYNC_AFTER_MIGRATE=false` in `.env`; then run `appgo:sync` yourself after every migrate.

   Run `appgo:sync` by hand after restoring a database dump or when the migrate ran on another machine.

   The app's own texts need no step of their own: they ship in this repository (`database/i18n/app/<code>.json`, and each installed
   feature's `Resources/i18n/app`), and the same sync loads them. It rewrites the texts that still hold the file's value, keeps the
   ones an admin edited in the panel, and publishes a new bundle version, so installed apps download only the difference (the number
   rides on `/api/config/settings` as `i18n_versions`). To see what the server lacks against the keys an app version uses:
   `php artisan i18n:check-app-keys <keys.json> --lang=ar`.

5. **Restart the workers and check.**

   ```bash
   docker compose exec appgo-app php artisan octane:reload
   docker compose restart appgo-jobs
   docker compose exec appgo-app php artisan migrate:status | tail -5     # nothing Pending
   curl -i https://yourdomain.com/admin/login                              # 200
   ```

   Then open the panel: the sidebar shows the new pages, the Translations screen lists the keys, and the pages you changed keep their order.
   An installed feature that gained pages or permissions in this release shows them too (`appgo:sync` plants what is missing and grants no role:
   the role editor is where you give a new permission to a role).

6. **If something went wrong, go back.** Migrations are forward-only: restoring the code alone does not undo the schema. So:

   ```bash
   docker compose stop appgo-app appgo-jobs
   unzip the old archive over a fresh directory and rsync it as in step 2   # the release from step 1
   gunzip -c backup-<the file from step 1>.sql.gz | docker compose exec -T mysql sh -c 'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
   docker compose build appgo-app appgo-jobs && docker compose up -d --no-deps appgo-app appgo-jobs
   ```

   Anything written after the backup is lost with the restore (orders, registrations), so decide quickly and tell the users when you stop.
