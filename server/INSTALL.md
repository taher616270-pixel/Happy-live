# Installation

Two paths. Pick one:

- **[Local](#local-install)** — PHP + MySQL on your machine, `php artisan serve`.
  For reading and changing the code. No Octane, no realtime.
- **[Docker Compose](docs/INSTALL.md)** — the whole stack. This is what a
  real deployment runs.

> **About this document.** The local path below was run start to finish on a clean
> checkout of this repository against an empty database. Two steps do not work
> straight out of `.env.example`; each one is called out where it happens, with
> what it prints and what makes it pass.

---

## Local install

### Requirements

- PHP 8.3 or newer with `curl`, `openssl`, `mbstring`, `pdo_mysql`, `gd`, `zip`, `intl`,
  `bcmath`, `exif`, `fileinfo`
- Composer 2.x
- MySQL 8.0 (MariaDB 10.4 also works: the queries avoid a `GROUP BY` that selects ungrouped columns, which MariaDB 10.4 rejects under strict SQL mode)
- Redis — optional locally; the steps below run without it
- Node.js + npm — only if you want to rebuild the panel's front-end assets. The
  compiled assets are already committed under `public/`

Swoole and `pcntl` are not needed for this path and are not available on Windows
anyway. Octane is Docker-only.

### 1. Dependencies

```bash
composer install
```

Exits 0 and prints no warnings.

**A feature copied into the checkout** (`Modules/<X>/`) can need composer packages the base's `composer.lock` does not list (its
`Modules/<X>/composer.json`). Before `composer install`, run `php tools/feature-packages.php --update`: it runs
`composer update <the missing packages> --no-scripts` and nothing else is upgraded. `composer install` itself refuses a merged package
that the lock lacks. Without `--update` the same tool only reports the file, the line and the command, and `feature:install` stops the same way.
On Windows the tool starts `composer.bat`; set `COMPOSER_BIN` to the composer launcher (a full path) when composer is not on the `PATH` under that name.

**On Windows this takes around fifteen minutes**, and it will look frozen for
several of them right after the `Removing ... google services` line. That is
`google/apiclient-services` deleting the API clients this project does not use,
one directory at a time. It is not stuck — leave it alone.

### 2. Environment file

```bash
cp .env.example .env
```

Do **not** run `php artisan key:generate` yet: with the shipped defaults (`REDIS_CLIENT=phpredis`) it stops at
`Please make sure the PHP Redis extension is installed` on a machine without that extension. Edit `.env` first (step 3), then
generate the key.

The images, animations and scripts a feature ships (`Modules/<X>/Resources/public`) reach `public/` when the feature is installed
(`feature:install`). `modules_statuses.json` (the on/off switches of this install) is not in the repository: it does not exist on a fresh
checkout, which is a base alone, and `feature:install` writes it. A checkout whose features are switched on in it publishes them once with
`php artisan feature:assets`. The Docker app container runs it each time it starts (`docker/app-entrypoint.sh`).

### 3. Point `.env` at your machine — do not skip this

`.env.example` describes a **Docker deployment**, so several of its defaults are
wrong for a local install. Change these eight:

| Key | Ships as | Set to | Why |
|---|---|---|---|
| `APP_ENV` | `production` | `local` | see below |
| `APP_URL` | `https://your-domain.com` | `http://127.0.0.1:8000` | matches `artisan serve` |
| `DB_HOST` | `mysql` | `127.0.0.1` | `mysql` is the Docker service name |
| `DB_DATABASE` | `app_go` | your database name | must exist before `migrate` |
| `CACHE_DRIVER` | `redis` | `file` | only if you are not running Redis |
| `QUEUE_CONNECTION` | `redis` | `sync` | only if you are not running Redis |
| `REDIS_CLIENT` | `phpredis` | `predis` | only if the `redis` PHP extension is missing; `predis` is pure PHP and already installed |
| `SESSION_SECURE_COOKIE` | _not set_ (`config/session.php` defaults it to true) | `false` | only for plain `http://` — see "If the login page just reloads" below |

Create the database first:

```sql
CREATE DATABASE your_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Now generate the application key and link the public storage:

```bash
php artisan key:generate
php artisan storage:link
```

Both succeed. `key:generate` prints `Application key set successfully.`, and
`storage:link` reports the link from `public/storage` to `storage/app/public`.

**Why `APP_ENV`.** Leave it at `production` and the very next command stops:

```
                        APPLICATION IN PRODUCTION.
 WARN  Command cancelled.
```

Laravel guards destructive commands in production. Interactively it asks for
confirmation; with `--no-interaction` it simply cancels and exits 1. Either set
`APP_ENV=local` or pass `--force` to every `migrate` and `db:seed` from here on.
The Docker path in this repository always passes `--force`, which is why the
default was never a problem there.

### 4. Schema

```bash
php artisan migrate
```

Exits 0. A new database is built from the baseline `database/schema/mysql-schema.sql` (the base's tables) followed by the migrations of the
features that are installed. It takes a minute or two. Create the platform admin and the base's seed data with `php artisan db:seed` (step 5).

### 5. Panel scaffolding and seed data

```bash
php artisan db:seed
```

`db:seed` creates the first panel account (step 6). `php artisan admin:install` is the same thing on its own (it runs only
`database/seeders/PlatformAdminSeeder.php`): it never plants a fixed `admin`/`admin` account, creates nothing when a panel account already
exists, and is safe to re-run. The panel scaffolding (`app/Admin`) ships with this repo, so there is nothing else to install.

`db:seed` also exits 0 and is **required**. It runs
`database/seeders/DatabaseSeeder.php`: languages, notification templates, white-label
and brand defaults, legal documents, feature flags, the RBAC permission types, the
real admin sidebar, the first admin account, the portal roles, the texts of the Translations screen (the base's and the installed features'), and the default data of every feature that is
installed. It took about a minute on the machine this document was
written on; a cold PHP opcache and Windows' slower filesystem I/O can push that
past two minutes, so treat the number as an order of magnitude, not a promise.

### 6. The admin account

`db:seed` (step 5) creates the platform admin when the database has no panel account. It signs in with the e-mail in `ADMIN_EMAIL` (required, no default). There is no default password: it is
`ADMIN_INITIAL_PASSWORD` from `.env` (at least 12 characters), or, when that is empty, a random one printed once on the console by `db:seed`
(copy it then). An existing account is never touched.

`app/Admin/Controllers/AuthController::postLogin()` resolves the account through
`AuthenticatesPanelStaff::findPanelStaffByType()` with `['employee']`, which is:

```php
DB::table('admin_users')->where('username', $username)->where('type', 'employee')->first();
```

`type` is how the codebase separates panel staff from the role portals a feature can add,
each of which signs in through its own gate.
`PlatformAdminSeeder` creates the account with `type = 'employee'` explicitly (the column itself defaults to NULL, which the gate reads as
"username not found"):

```sql
SELECT id, username, type FROM admin_users WHERE username = 'admin';
-- 1  admin  employee
```

(Accounts created later *from inside* the panel were never affected by this —
`EncorUsersController` has always defaulted the field to `employee`.)

### 7. Serve, and log in

```bash
php artisan serve
```

Then open `http://127.0.0.1:8000/admin` and sign in with `admin` and the password from step 6.

**If the login page just reloads with no error, your session cookie is being
dropped.** `config/session.php` defaults `secure` to true, so the browser refuses
to store the session over plain HTTP and the CSRF check fails on the POST. Add to
`.env`:

```
SESSION_SECURE_COOKIE=false
```

This is a local-development-only setting. Never set it on a real deployment —
there, everything is behind TLS and the default is what you want. With `APP_URL=http://...`
the app no longer forces `https://` into generated links (`APP_FORCE_HTTPS` and
`ADMIN_HTTPS` default to off in that case), so the login form and the assets stay on
http. A deployed instance has an `https://` `APP_URL` and is unchanged.

With those two things done the login succeeds, `/admin` renders, and the panel is
usable — `/admin/settings`, `/admin/auth/users` and `/admin/users` all answer 200.

**Change the password immediately**: Users & Permissions → Admin Users.

### Local install, condensed

Everything above, with nothing to read:

```bash
composer install                      # ~15 min on Windows, exit 0
cp .env.example .env
# edit .env: APP_ENV=local, APP_URL, DB_HOST=127.0.0.1, DB_DATABASE,
#            CACHE_DRIVER=file, QUEUE_CONNECTION=sync, REDIS_CLIENT=predis,
#            SESSION_SECURE_COOKIE=false
php artisan key:generate              # after the .env edit: needs a working cache/redis setting
php artisan storage:link
php artisan migrate                   # the baseline schema, then the installed features' migrations
php artisan db:seed                   # required; creates the platform admin (e-mail from ADMIN_EMAIL, password from ADMIN_INITIAL_PASSWORD, or printed once)
php artisan serve
```

---

## Docker Compose install

The full stack (Caddy, Octane app, jobs container, MySQL, Redis) is documented once, in [`docs/INSTALL.md`](docs/INSTALL.md).

## Realtime

Realtime is the hosted Pusher Channels service: there is nothing to run. Without it the app runs and the realtime events (account
events, the public ticker) do not arrive. Create a Pusher Channels app, then enter its App ID, Key, Secret and Cluster in the panel
under Settings → General Settings → Realtime tab (or as `PUSHER_APP_*` in `.env`, used while those rows are blank). The app is given the key and the cluster
only; the secret stays on the server.

---

## After either install

1. **Change the admin password.** The first one was printed once during `db:seed` (or came from `ADMIN_INITIAL_PASSWORD`); treat it as temporary.
2. **Rebrand.** `db:seed` leaves `app_title_en` as `"App Go"`. In the panel:
   Settings → General Settings → the **Brand Settings** tab holds the app name (English and Arabic).
3. **Set the app's Firebase config** in the panel, before you build the mobile app
   against this backend: Settings → **Third Party Settings** → the
   **Firebase App (Crashlytics)** tab. The keys of the other services
   are on their own tabs of the same page.
4. **Set the credentials of every feature you install** (for example a payment
   gateway or a streaming service) in the panel: Settings → **Third Party Settings**.
   A feature that needs a key tells you which tab holds it in its `FEATURE.md`.
5. **Confirm the queue and scheduler are running.** In Docker they are the
   `appgo-jobs` container. Without them queued jobs and every scheduled task
   stop happening — quietly.
   A feature with background workers (its programs are in `Modules/<Module>/deploy/supervisor/jobs/*.conf`) gets them from the
   `appgo-jobs` container, which gathers the programs of the features that are on **each time it starts**. After `feature:install`,
   `feature:upgrade`, `feature:remove`, `feature:open` or `feature:close`, run `docker compose restart appgo-jobs`; the command
   reminds you. Keep `QUEUE_CONNECTION=redis` on a live server: with `sync` the queue runs inside the request, so the password-reset
   mail and every push make the request wait for the mail or push server.
6. **Keep `TELESCOPE_ENABLED=false`.** Its watchers write every request, query and
   job into `telescope_entries`, which grows without bound on a live database.

## API tokens never expire by default

`config/sanctum.php` ships `'expiration' => null`: a personal access token (what the mobile app signs in with) does not expire. You can set a
lifetime in minutes by editing `expiration` in that file. Changing it from `null` signs out every
installed app build whose token is older than the new lifetime, so a buyer with a live user base should announce it before the change.
This does not affect the panel's own sessions.

## Verifying an install

```bash
php artisan migrate:status              # base alone: "No migrations found" (its tables come from the baseline schema); every installed feature's migrations: all Ran
php artisan about                      # environment, drivers, cache state
curl -i https://your-domain.com/api/health
```

`GET /api/config/settings` requires authentication and answers 401 without a
token — a 401 there means routing and the app are healthy, and is the quickest
way to prove the API is up.
