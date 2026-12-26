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

The ZIP of the market is called `app-go-<release>.zip` (write the name of your own file if your browser saved it under another one). It holds
two folders: `server/`, the code of this guide, and `app/`, the code of the mobile app. **Only `server/` goes on the server.** `app/` stays on the
computer where you build the app ([BRANDING.md](BRANDING.md)).

Copy the ZIP to the server and run this next to it. It puts the server's code in a new folder, `appgo/`; nothing below needs git:

```bash
(
  set -e
  is_server() {   # a folder, then more files it must hold: stops unless the folder is the root of the server's code
    d=$1; shift
    for f in server/artisan pubspec.yaml; do [ ! -e "$d/$f" ] || { echo "stop: $d/ holds $f, so it is the whole ZIP or the mobile app, not the server's code. Nothing was deleted."; exit 1; }; done
    for f in artisan composer.json public/index.php "$@"; do [ -f "$d/$f" ] || { echo "stop: $d/ is not the server's code, $f is not there. Nothing was deleted."; exit 1; }; done
  }
  take_server() {   # a ZIP, a new folder: unpacks the ZIP and leaves only the server's code in the folder
    [ ! -e "$2" ] || { echo "stop: $2/ is already there"; exit 1; }
    rm -rf "$2.unzip"; case "$1" in *.tgz|*.tar.gz) mkdir "$2.unzip" && tar -xzf "$1" -C "$2.unzip";; *) unzip -q "$1" -d "$2.unzip";; esac || { echo "stop: $1 was not unpacked"; exit 1; }
    s=$2.unzip; [ ! -f "$s/server/artisan" ] || s=$s/server
    is_server "$s"; mv "$s" "$2" || exit 1; rm -rf "$2.unzip"
  }
  take_server app-go-<release>.zip appgo
) && cd appgo
```

`artisan`, `composer.json` and `VERSION` are now directly inside `appgo/`. `VERSION` holds the release number and `BUILD_SHA` the commit the archive was cut from; keep the archive until the next update.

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
| `APP_KEY` | output of `echo "base64:$(openssl rand -base64 32)"`, run once on the server (it needs no PHP there). Never change the key of a running server | **Empty means every request 500s.** There is no fallback. |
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
Secret and Cluster in the panel once the stack is up (Settings → Third Party Settings → Pusher tab), or as `PUSHER_APP_*` in `.env` (used while those rows
are blank).

## 4. Build and start

**Installing a feature of the market at the same time?** Put its code in place now, before the build: the code is inside the image. The ZIP of a feature
holds `server/` and `app/`; only `server/` goes here, as `Modules/<Module>`, where `<Module>` is the `name` in its `module.json` (`Banners`
for the feature `banners_splash`). Run this inside `appgo/`, with the name of your own ZIP, and do not edit a file of the feature: its signature no longer matches then, and the server refuses it.

```bash
rm -rf ../feature.unzip && mkdir -p Modules && unzip -q ../<feature>.zip 'server/*' -d ../feature.unzip
grep '"name"' ../feature.unzip/server/module.json     # the name to write in the next lines
mv ../feature.unzip/server Modules/<Module>
ls Modules/<Module>/feature.json Modules/<Module>/signature.json
```

The image installs the composer packages of `composer.lock`, and the archive's lock does not list the packages of a feature (Wallet needs
`maatwebsite/excel`, for one): without the next commands the build stops with `is not in composer.lock`. They add the packages of the
features in `Modules/` to the lock, and change nothing else. They run inside `appgo/` on the PHP of the image (the `base` stage of
`Dockerfile-octana`, with composer added), so the server needs no PHP of its own, and they read no setting of `.env`.

```bash
docker build --target base -t appgo-base -f Dockerfile-octana .
printf 'FROM appgo-base\nRUN apt-get update && apt-get install -y --no-install-recommends git unzip && rm -rf /var/lib/apt/lists/*\nCOPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer\n' | docker build -t appgo-composer -
docker run --rm -v "$PWD:/app" -w /app appgo-composer php tools/feature-packages.php --update /app
```

Step 5 has the commands that install it. A feature without a `server/` folder has nothing to do on the server.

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

### Install the features you put in `Modules/`

For each one, with its slug (the value of `slug` in its `feature.json`). Take the database backup first: with `APP_ENV=production`, `feature:install --apply`
refuses to run without `--backup-done`, which says that a backup you have checked exists.

```bash
docker compose exec appgo-app php artisan feature:validate <slug>
docker compose exec -T mysql sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines "$MYSQL_DATABASE"' \
  | gzip > ../backup-before-<slug>.sql.gz
gunzip -c ../backup-before-<slug>.sql.gz | tail -n 1     # must say: Dump completed
docker compose exec appgo-app php artisan feature:install <slug> --apply --backup-done --force --no-interaction
docker compose exec appgo-app php artisan feature:open <slug>     # the install leaves it closed
docker compose restart appgo-app appgo-jobs
```

On a server that is already running, put the code in `Modules/<Module>` and run the three commands of step 4 that add its packages, then `docker compose up -d --build appgo-app appgo-jobs`, then the same commands.
The app has its own part of a feature: [BRANDING.md](BRANDING.md), "The features of the app".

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
Enter the keys under Settings → Third Party Settings → Pusher tab; `/api/config/settings` then returns `realtime_enabled: true` with the key and cluster.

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
   read against the switch file the app reads: `MODULES_STATUSES_FILE` when the container sets it, as the example compose does for the storage
   volume, else `/app/modules_statuses.json`) **every time it starts**, not when the image is built.
   After `feature:install`, `feature:upgrade`, `feature:remove`, `feature:open` or `feature:close`, run
   `docker compose restart appgo-jobs` so the workers of that feature start (or stop). `docker compose logs --since 3m appgo-jobs | grep "entered RUNNING"`,
   a minute later, lists what runs. Keep `QUEUE_CONNECTION=redis` on a live server: under `sync` the work runs inside the request (the panel
   password-reset mail then takes as long as the mail server does, and that time reaches the caller).

   `appgo-app` does the same for the public files of the features that are on (`Modules/<Module>/Resources/public`, served from
   `public/`): **each time it starts** it runs `php artisan feature:assets` before Octane (`docker/app-entrypoint.sh`), so a recreated
   container gets them back with no step by hand. It reads the switch file the app reads (`MODULES_STATUSES_FILE` when the container
   sets it, else `/app/modules_statuses.json`) and sets no variable of its own. A start that cannot publish writes one `app-entrypoint: ERROR feature:assets ...`
   line with the reason (`docker compose logs appgo-app`) and starts anyway: the feature that could not publish its files, a
   `modules_statuses.json` that is not valid JSON (no feature is named then), or a publish cut after 120 seconds. Code copied into the running container by a
   deploy is published by running `feature:assets` again (or `docker compose restart appgo-app`).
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
     | gzip > "../backup-$(date +%F-%H%M).sql.gz"
   ls -l ../backup-*.sql.gz     # next to appgo/, not inside it (the update removes what it does not know). Not empty: open it, or restore it somewhere, before you rely on it
   ```

   This one is a spare: people still use the server while step 2 and the build run. Step 3 takes a second backup with the services stopped, and that is the
   one step 6 goes back to.

2. **Put the new code in place.** Follow the copy of this guide that is inside the NEW ZIP (`server/docs/INSTALL.md`), not the one on your server: before
   1.1.6 this step unpacked the whole ZIP as if it were the server's code. The first block takes only `server/` out of the new ZIP, into a fresh
   folder next to `appgo/`, and the second syncs it over, so a file the release deleted is deleted on the server too (unpacking on top of the old tree leaves the removed files behind, and a leftover
   class can still be autoloaded). **Run every command of this step from the folder that CONTAINS `appgo/`** (`cd ..` if step 1 left you
   inside it); the commands of steps 3 to 5 run from inside `appgo/`. It needs `rsync` (version 3 or newer) and `unzip`: the first block
   checks for them, and for the form of the rsync output it reads. `app-go-<new release>.zip` and `app-go-<old release>.zip` are the two ZIPs of
   the market: write the names of your own files. An older archive that holds the server's code directly, with no `server/` folder, works too, and so does a
   `.tgz`.
   The mobile app's code, `app/` in the same ZIP, never goes on the server.

   Before anything is deleted, both blocks check that `appgo-new/` and `appgo/` are the root of the server's code (`artisan`, `composer.json`, ...), and
   stop if one of them is not. If it stops because `appgo/` holds `server/artisan`, the whole ZIP was unpacked into `appgo/` one day. When your `.env` and
   `docker-compose.yml` are in `appgo/server/` too, that is the folder your server runs from: make it `appgo/`, then start this step again. Look first that
   `docker-compose.yml` has the line `name: appgo`: the volumes of the database are found by that name. Without the line they are found by the name of
   the folder, so add `name: server` (the name of the folder you leave) before the first command.

   ```bash
   mv appgo appgo-zip && mv appgo-zip/server appgo
   (cd appgo && docker compose up -d --no-deps caddy)      # caddy reads its Caddyfile from the folder it was started in: start it again from the new one
   ```

   Keep `.env`, `docker-compose.yml`, `docker-compose.override.yml` and `Caddyfile*`: they are per-server and are not in the archive. Keep
   the installed features (`Modules/`, `modules_statuses*.json`) too: the archive has no `Modules/` folder. Each of these is written with
   a leading `/`, so it names the file at the top of the tree only: without the `/`, `Caddyfile` also protects a copy deep inside a folder
   that `--delete` is removing, and rsync then ends with `cannot delete non-empty directory` and a non-zero exit code, which stops any
   script that runs with `set -e`. A file or folder of your own that is not in the archive is removed by `--delete`: the first block lists
   them, and you keep one by adding a line `/<path>` to the file `update-excludes.txt` (next to `appgo/`, created empty by the first block).
   The dry run, the real sync and the rollback of step 6 all read that file, so a path you keep here is kept there too.

   `public/` is synced a second time, WITHOUT `--delete`: the image bakes `public/` in, and files there that the archive does not ship
   (`firebase-messaging-sw.js`, `images/`, `build/`, panel assets under `vendor/`, ...) exist only on your server, so a `--delete` would
   remove them. A file of the old release that the new one dropped stays in `public/`, on purpose. The same sync writes the archive's copy
   over a file of the same name, so a `favicon.ico` or a logo you replaced would be lost, now or in the rollback of step 6: the first block copies those files into
   `public-mine/` (listed in `customised.txt`), and the second block puts YOUR version back after the sync. The release's own version of
   such a file is then in `appgo-new/public/`. `resources/views/vendor/` and `public/vendor/` that the archive ships are part of the release
   and are updated like the rest. Never exclude a folder just called `vendor`: only the composer one, `/vendor`, in the root. That one IS excluded, in every sync command, and so is `/bootstrap/cache/`: the composer step below writes `vendor/` and the generated files of `bootstrap/cache/` into `appgo/` on the server (the image build ignores them), and the check and the rollback must not stop on them. The rest of `bootstrap/` is part of the release and is updated.

   The sync replaces `composer.json` and `composer.lock` with the release's, which do not list the packages of the features you installed
   (the image build stops with `The composer package ... is not in composer.lock`). `tools/feature-packages.php --update` adds them back
   to the new lock, for the features that are in `Modules/`, and changes nothing else. It must run on the PHP of the image (8.3, with its
   extensions), not in the plain `composer` image, whose newer PHP makes composer lock packages that the image cannot install: so the
   commands below build the `base` stage of `Dockerfile-octana`, add composer to it, and run the tool inside.

   The commands name the service `appgo-app`. Your `docker-compose.yml` may call it differently: use your own
   name in every `docker compose` command of this guide.

   **First block: check.** It lists what `--delete` would remove and stops (a non-zero exit) on every path that the OLD release never
   shipped: that is a file or folder of yours, not one the release dropped. It changes nothing on the server (it only copies your changed
   public files into `public-mine/`). No old archive: write `mkdir appgo-old` instead of the second `take_server` line: every path is then listed and the block always stops. Read the list; when you accept it as it is, `: > yours.txt` lets the second block run.
   If it stops, the last lines print the top-level names, one per line: add the ones that run your server (a compose override, a
   Caddyfile, a `.env` copy) as `/<path>` lines to `update-excludes.txt`; a leftover of an older install is copied away or left to `--delete`.
   Run the block again until it ends without a stop (it starts clean each time). If the second block stopped after its `public/` sync, look
   into `public-mine/` before you run the first one again: it removes `public-mine/`, and it holds your only copy of those files.

   The block reads your `.env` first, with the parser of Laravel, inside the image you run now (`tools/env-check.php` of the new release,
   both files mounted read-only). docker compose takes a value such as `RES_OPTIONS=ndots:1 timeout:2` as it is, so your server runs with it,
   but the composer step of the second block hands the FILE to Laravel, which stops there with `The environment file is invalid!`. When a
   line is refused, the block stops and names the key and its line (never its value): write that value between single quotes, as it is
   (`RES_OPTIONS='ndots:1 timeout:2'`; between double quotes when it holds a `'` or a `$`, as the message says). docker compose reads the
   same value from it, and the block changes nothing in your `.env` itself. The check prints the same in Arabic.

   ```bash
   (
     set -e
     for c in rsync unzip; do command -v "$c" >/dev/null || { echo "install $c first (rsync 3 or newer)"; exit 1; }; done
     touch update-excludes.txt
     rm -rf appgo-new appgo-old public-mine
     rm -f itemize.txt deleting.txt yours.txt customised.txt
     is_server() {   # a folder, then more files it must hold: stops unless the folder is the root of the server's code
       d=$1; shift
       for f in server/artisan pubspec.yaml; do [ ! -e "$d/$f" ] || { echo "stop: $d/ holds $f, so it is the whole ZIP or the mobile app, not the server's code. Nothing was deleted."; exit 1; }; done
       for f in artisan composer.json public/index.php "$@"; do [ -f "$d/$f" ] || { echo "stop: $d/ is not the server's code, $f is not there. Nothing was deleted."; exit 1; }; done
     }
     take_server() {   # a ZIP, a new folder: unpacks the ZIP and leaves only the server's code in the folder
       [ ! -e "$2" ] || { echo "stop: $2/ is already there"; exit 1; }
       rm -rf "$2.unzip"; case "$1" in *.tgz|*.tar.gz) mkdir "$2.unzip" && tar -xzf "$1" -C "$2.unzip";; *) unzip -q "$1" -d "$2.unzip";; esac || { echo "stop: $1 was not unpacked"; exit 1; }
       s=$2.unzip; [ ! -f "$s/server/artisan" ] || s=$s/server
       is_server "$s"; mv "$s" "$2" || exit 1; rm -rf "$2.unzip"
     }
     is_server appgo
     take_server app-go-<new release>.zip appgo-new
     take_server app-go-<old release>.zip appgo-old        # the ZIP you kept in step 1
     is_server appgo-new VERSION Dockerfile-octana tools/env-check.php
     [ ! -f appgo/.env ] || (cd appgo && docker compose run --rm --no-deps -T --entrypoint php -v "$PWD/../appgo-new/tools/env-check.php:/tmp/env-check.php:ro" -v "$PWD/.env:/tmp/env-check.env:ro" appgo-app /tmp/env-check.php /tmp/env-check.env) \
       || { echo "stop: appgo/.env did not pass the check above. Nothing was changed"; exit 1; }
     rsync -a --delete --dry-run --itemize-changes --exclude=/.env --exclude=/docker-compose.yml --exclude='/Caddyfile*' --exclude=/docker-compose.override.yml --exclude=/storage/ --exclude=/Modules/ --exclude='/modules_statuses*.json' --exclude=/public/ --exclude=/vendor/ --exclude=/bootstrap/cache/ --exclude-from=update-excludes.txt appgo-new/ appgo/ > itemize.txt || { echo "the dry run failed: do not go on"; exit 1; }
     sed -n 's/^\*deleting   //p' itemize.txt > deleting.txt
     [ "$(grep -Ec '^\*?deleting ' itemize.txt)" -eq "$(wc -l < deleting.txt)" ] || { echo "unexpected rsync output (is rsync older than 3?): do not go on"; exit 1; }
     echo "$(wc -l < deleting.txt) paths would be deleted"
     for d in appgo-new appgo-old; do [ ! -d $d/public ] || (cd $d/public && find . -type f | sed 's#^\./##'); done | sort -u | while IFS= read -r f; do [ -e "appgo/public/$f" ] && { [ ! -e "appgo-old/public/$f" ] || ! cmp -s "appgo/public/$f" "appgo-old/public/$f"; } && ! cmp -s "appgo/public/$f" "appgo-new/public/$f" && echo "$f"; done > customised.txt || true
     while IFS= read -r f; do mkdir -p "public-mine/$(dirname "$f")"; cp -p "appgo/public/$f" "public-mine/$f"; done < customised.txt
     [ ! -s customised.txt ] || { echo "the new release, or the old one in step 6, writes over these files of public/ that you changed: copied to public-mine/, put back after the sync:"; cat customised.txt; }
     while IFS= read -r p; do [ -e "appgo-old/$p" ] || echo "$p"; done < deleting.txt > yours.txt
     if [ -s yours.txt ]; then echo "YOURS, would be deleted, by top-level name (the full list is in yours.txt):"; cut -d/ -f1 yours.txt | sort -u; echo "stop: add the ones to keep as /<path> lines to update-excludes.txt, then run this block again"; exit 1; fi
   )
   ```

   **Second block: sync.** It refuses to start unless the first block finished and left `yours.txt` empty, and it stops at the first command
   that fails, so pasting both blocks one after the other is safe: a stop of the first block leaves `yours.txt` non-empty (or missing),
   and the second does nothing.

   ```bash
   (
     set -e
     [ -f yours.txt ] || { echo "run the check above first"; exit 1; }
     [ ! -s yours.txt ] || { echo "yours.txt is not empty: do not go on"; exit 1; }
     is_server() {   # a folder, then more files it must hold: stops unless the folder is the root of the server's code
       d=$1; shift
       for f in server/artisan pubspec.yaml; do [ ! -e "$d/$f" ] || { echo "stop: $d/ holds $f, so it is the whole ZIP or the mobile app, not the server's code. Nothing was deleted."; exit 1; }; done
       for f in artisan composer.json public/index.php "$@"; do [ -f "$d/$f" ] || { echo "stop: $d/ is not the server's code, $f is not there. Nothing was deleted."; exit 1; }; done
     }
     is_server appgo-new VERSION Dockerfile-octana; is_server appgo
     rsync -a --delete --exclude=/.env --exclude=/docker-compose.yml --exclude='/Caddyfile*' --exclude=/docker-compose.override.yml --exclude=/storage/ --exclude=/Modules/ --exclude='/modules_statuses*.json' --exclude=/public/ --exclude=/vendor/ --exclude=/bootstrap/cache/ --exclude-from=update-excludes.txt appgo-new/ appgo/
     rsync -a appgo-new/public/ appgo/public/
     [ ! -d public-mine ] || cp -pR public-mine/. appgo/public/
     docker build --target base -t appgo-base -f appgo/Dockerfile-octana appgo
     printf 'FROM appgo-base\nRUN apt-get update && apt-get install -y --no-install-recommends git unzip && rm -rf /var/lib/apt/lists/*\nCOPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer\n' | docker build -t appgo-composer -
     docker run --rm -v "$PWD/appgo:/app" -w /app appgo-composer php tools/feature-packages.php --update /app
     (cd appgo && docker compose run --rm --no-deps -e CACHE_DRIVER=file -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync -v "$PWD/public:/app/public" appgo-app \
       php artisan vendor:publish --tag=laravel-admin-assets --tag=laravel-admin-grid-sortable --force)
     cat appgo/VERSION appgo/BUILD_SHA      # the release and the commit you meant
   )
   ```

   The `vendor:publish` puts the panel's own assets (`public/vendor/laravel-admin` and the sortable grid) back into `public/` before the
   image is built; without them the panel breaks right after sign-in. It runs from the image of the release you are on NOW (the new one is not
   built yet): if the release changes the version of `encore/laravel-admin` (`grep -A1 '"name": "encore/laravel-admin"' appgo-old/composer.lock appgo-new/composer.lock`),
   run the same `vendor:publish` command again after step 3, from inside `appgo/`, then `docker compose build appgo-app appgo-jobs` and `docker compose up -d --no-deps appgo-app appgo-jobs` once more. The language menu of the
   sign-in page is not one of these assets: its view, `resources/views/vendor/multi-language/`, ships in the archive, and the `multi-language`
   tag publishes nothing (the package has no assets).

   If the release changed `.env.example` or `docker-compose.example.yml`, diff them against your own copies and carry the new lines over.

3. **Build, stop, back up, migrate, start.** The build takes minutes, and the old code answers while it runs: the server is away only from `stop` to
   `up -d` (requests get a 502 from the proxy for that minute or two). The order matters:

   - The new code must not answer a request before the migrate has changed the tables it reads and writes. The code is inside the image, so the migrate
     runs in a one-off container of the NEW image while the two services are stopped. Do not rely on `php artisan down` for this: it writes
     `storage/framework/down`, which is inside the container and not on a volume, so the `up -d` that follows deletes it.
   - The backup is taken after `stop`, so every purchase and gift up to that moment is in it. The block reads its last line, which `mysqldump` writes
     only when it finished: when it is not there, the old release starts again and nothing is migrated.

   ```bash
   cd appgo                       # from here on, steps 3 to 5 run inside appgo/
   (
     set -e
     BACKUP="../backup-stopped-$(date +%F-%H%M).sql.gz"
     docker compose build appgo-app appgo-jobs
     docker compose stop appgo-app appgo-jobs
     docker compose exec -T mysql sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines "$MYSQL_DATABASE"' | gzip > "$BACKUP" || true
     gunzip -c "$BACKUP" | tail -n 1 | grep -q "Dump completed" || { docker compose start appgo-app appgo-jobs; echo "stop: the backup is not complete. The old release is running again and the database was not changed"; exit 1; }
     echo "step 6 goes back to this file: $BACKUP"
     docker compose run --rm appgo-app php artisan migrate --force || { echo "stop: the migrate failed and the services are stopped. Read the error above, then the text under this block"; exit 1; }
     docker compose up -d --no-deps appgo-app appgo-jobs
     docker compose ps          # both Up
   )
   ```

   If the build fails, the old release is still running and nothing was changed. If the migrate fails, the services stay stopped: go back with step 6, or fix
   the cause and run only the `migrate` line and the `up -d` line again. Do not run the whole block again after a failed migrate: its backup would hold a
   half-migrated database.

4. **Read what the migrate printed.** The sync comes with the migrate, by itself.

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

6. **If something went wrong, go back.** Migrations are forward-only: restoring the code alone does not undo the schema. So the code and
   the database go back together, in one block that stops at the first command that fails (a database restored under the new code, or the
   new database under the old code, is the worst state to be in). Run it from inside `appgo/` (where step 5 left you): the block checks that, then goes up one
   folder, which still has `appgo-new/`
   (the release you are leaving) and `update-excludes.txt` from step 2. Before it deletes anything it does the same check as step 2, against
   `appgo-new/`: a path that the release you are leaving never shipped is yours, and the block stops on it; keep it with a `/<path>` line in
   `update-excludes.txt`, as in step 2, and run the block again. All the checks and the build of the old image run while the server
   still answers: a block that stops on one of them has not stopped the services or touched the database.

   ```bash
   (
     set -e
     [ -f docker-compose.yml ] || { echo "run this block from inside appgo/ (where docker-compose.yml is): nothing was changed"; exit 1; }
     cd ..
     [ -d appgo-new ] || { echo "appgo-new is gone: unpack the ZIP of the release you are leaving and put its server/ folder here as appgo-new first"; exit 1; }
     is_server() {   # a folder, then more files it must hold: stops unless the folder is the root of the server's code
       d=$1; shift
       for f in server/artisan pubspec.yaml; do [ ! -e "$d/$f" ] || { echo "stop: $d/ holds $f, so it is the whole ZIP or the mobile app, not the server's code. Nothing was deleted."; exit 1; }; done
       for f in artisan composer.json public/index.php "$@"; do [ -f "$d/$f" ] || { echo "stop: $d/ is not the server's code, $f is not there. Nothing was deleted."; exit 1; }; done
     }
     take_server() {   # a ZIP, a new folder: unpacks the ZIP and leaves only the server's code in the folder
       [ ! -e "$2" ] || { echo "stop: $2/ is already there"; exit 1; }
       rm -rf "$2.unzip"; case "$1" in *.tgz|*.tar.gz) mkdir "$2.unzip" && tar -xzf "$1" -C "$2.unzip";; *) unzip -q "$1" -d "$2.unzip";; esac || { echo "stop: $1 was not unpacked"; exit 1; }
       s=$2.unzip; [ ! -f "$s/server/artisan" ] || s=$s/server
       is_server "$s"; mv "$s" "$2" || exit 1; rm -rf "$2.unzip"
     }
     touch update-excludes.txt
     rm -rf appgo-back
     rm -f itemize.txt deleting.txt yours.txt
     take_server app-go-<old release>.zip appgo-back      # the release from step 1
     is_server appgo-back VERSION Dockerfile-octana; is_server appgo-new; is_server appgo
     rsync -a --delete --dry-run --itemize-changes --exclude=/.env --exclude=/docker-compose.yml --exclude='/Caddyfile*' --exclude=/docker-compose.override.yml --exclude=/storage/ --exclude=/Modules/ --exclude='/modules_statuses*.json' --exclude=/public/ --exclude=/vendor/ --exclude=/bootstrap/cache/ --exclude-from=update-excludes.txt appgo-back/ appgo/ > itemize.txt || { echo "the dry run failed: do not go on"; exit 1; }
     sed -n 's/^\*deleting   //p' itemize.txt > deleting.txt
     [ "$(grep -Ec '^\*?deleting ' itemize.txt)" -eq "$(wc -l < deleting.txt)" ] || { echo "unexpected rsync output (is rsync older than 3?): do not go on"; exit 1; }
     while IFS= read -r p; do [ -e "appgo-new/$p" ] || echo "$p"; done < deleting.txt > yours.txt
     if [ -s yours.txt ]; then echo "YOURS, would be deleted, by top-level name (the full list is in yours.txt):"; cut -d/ -f1 yours.txt | sort -u; echo "stop: add the ones to keep as /<path> lines to update-excludes.txt, then run this block again"; exit 1; fi
     gzip -t "backup-stopped-<the time of step 3>.sql.gz"
     is_server appgo-back VERSION Dockerfile-octana; is_server appgo
     rsync -a --delete --exclude=/.env --exclude=/docker-compose.yml --exclude='/Caddyfile*' --exclude=/docker-compose.override.yml --exclude=/storage/ --exclude=/Modules/ --exclude='/modules_statuses*.json' --exclude=/public/ --exclude=/vendor/ --exclude=/bootstrap/cache/ --exclude-from=update-excludes.txt appgo-back/ appgo/
     rsync -a appgo-back/public/ appgo/public/
     [ ! -d public-mine ] || cp -pR public-mine/. appgo/public/
     docker build --target base -t appgo-base -f appgo/Dockerfile-octana appgo
     printf 'FROM appgo-base\nRUN apt-get update && apt-get install -y --no-install-recommends git unzip && rm -rf /var/lib/apt/lists/*\nCOPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer\n' | docker build -t appgo-composer -
     docker run --rm -v "$PWD/appgo:/app" -w /app appgo-composer php tools/feature-packages.php --update /app
     cd appgo
     docker compose build appgo-app appgo-jobs
     docker compose stop appgo-app appgo-jobs      # the checks and the build are behind us: the server goes away only from here
     gunzip -c "../backup-stopped-<the time of step 3>.sql.gz" | docker compose exec -T mysql sh -c 'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
     docker compose up -d --no-deps appgo-app appgo-jobs
   )
   ```

   The old archive's `composer.lock` does not list the packages of your installed features either, so the same `feature-packages.php --update`
   runs here: without it the build stops at the same message. The block goes back to the backup that step 3 took
   with the services stopped, `backup-stopped-...` next to `appgo/`, and not to the one of step 1: `gzip -t` checks that it is there and readable before the services stop.

   Everything people did after step 3 started the new release (purchases, gifts, registrations) is lost with the restore, so decide quickly and tell the users
   when you stop.
